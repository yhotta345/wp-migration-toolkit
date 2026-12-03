<?php
/**
 * Batched, read-only access to posts.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Repository;

use Generator;
use MigrationToolkit\Support\ScanOptions;
use RuntimeException;
use wpdb;

/**
 * Streams the posts selected by ScanOptions in ascending ID order.
 *
 * Why $wpdb instead of WP_Query / get_posts():
 * - WP_Query fires pre_get_posts and other query filters, so plugins such as
 *   multilingual or membership plugins can silently change which posts are
 *   returned. An audit must see exactly what is stored.
 * - WP_Query has no keyset pagination; OFFSET paging gets slower with every
 *   page and can skip or repeat rows if posts change during the scan.
 * - WP_Query builds WP_Post objects and primes caches we never use.
 *
 * Only SELECT statements are issued, always through $wpdb->prepare(), and the
 * table name comes from $wpdb->posts so custom table prefixes and multisite
 * blogs (selected with WP-CLI's --url) work.
 */
final class PostRepository {

	/**
	 * Constructor.
	 *
	 * @param wpdb $wpdb WordPress database access object.
	 */
	public function __construct( private readonly wpdb $wpdb ) {
	}

	/**
	 * Yields matching posts one at a time; only one batch is held in memory.
	 *
	 * @param ScanOptions $options Selection and batch size.
	 * @return Generator<int, PostRecord>
	 * @throws RuntimeException When the database reports an error.
	 */
	public function each_post( ScanOptions $options ): Generator {
		$last_id = 0;

		do {
			$rows       = $this->fetch_batch( $options, $last_id );
			$batch_size = count( $rows );

			foreach ( $rows as $row ) {
				$last_id = (int) $row['ID'];
				yield new PostRecord(
					$last_id,
					(string) $row['post_type'],
					(string) $row['post_status'],
					(string) $row['post_title'],
					(string) $row['post_content']
				);
			}

			unset( $rows );
		} while ( $batch_size === $options->batch_size );
	}

	/**
	 * Fetches the next batch after $last_id (keyset pagination on the primary key).
	 *
	 * @param ScanOptions $options Selection and batch size.
	 * @param int         $last_id Highest ID already returned.
	 * @return array<int, array<string, string>>
	 * @throws RuntimeException When the database reports an error.
	 */
	private function fetch_batch( ScanOptions $options, int $last_id ): array {
		$conditions = array( 'ID > %d' );
		$values     = array( $last_id );

		$conditions[] = 'post_type IN (' . self::placeholders( count( $options->post_types ), '%s' ) . ')';
		$values       = array_merge( $values, $options->post_types );

		$conditions[] = 'post_status IN (' . self::placeholders( count( $options->post_statuses ), '%s' ) . ')';
		$values       = array_merge( $values, $options->post_statuses );

		if ( array() !== $options->post_ids ) {
			$conditions[] = 'ID IN (' . self::placeholders( count( $options->post_ids ), '%d' ) . ')';
			$values       = array_merge( $values, $options->post_ids );
		}

		$values[] = $options->batch_size;

		$sql = "SELECT ID, post_type, post_status, post_title, post_content FROM {$this->wpdb->posts} WHERE "
			. implode( ' AND ', $conditions )
			. ' ORDER BY ID ASC LIMIT %d';

		// The query is assembled only from fixed fragments and placeholders; every value is bound by prepare().
		// Caching is pointless for a one-off sequential scan and would only grow memory use.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$query = $this->wpdb->prepare( $sql, $values );
		if ( ! is_string( $query ) || '' === $query ) {
			throw new RuntimeException( 'Could not prepare the query for reading posts.' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $this->wpdb->get_results( $query, ARRAY_A );

		// A failed query must never look like "no more posts": that would end the
		// scan early and report incomplete totals as if they were complete.
		if ( '' !== $this->wpdb->last_error ) {
			throw new RuntimeException( 'Database error while reading posts: ' . $this->wpdb->last_error );
		}
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'Database error while reading posts: no result was returned.' );
		}

		return $rows;
	}

	/**
	 * Builds "%s, %s, %s" for an IN () list.
	 *
	 * @param int    $count       Number of placeholders (always >= 1, ScanOptions guarantees it).
	 * @param string $placeholder Placeholder token.
	 */
	private static function placeholders( int $count, string $placeholder ): string {
		return implode( ', ', array_fill( 0, $count, $placeholder ) );
	}
}
