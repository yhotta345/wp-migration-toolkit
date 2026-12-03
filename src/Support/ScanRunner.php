<?php
/**
 * Drives a scan over the selected posts.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Support;

use Generator;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Repository\PostRepository;
use RuntimeException;

/**
 * Feeds every selected post to a per-post "finder" and shapes the findings
 * into summary or per-post rows.
 *
 * A finder receives a PostRecord and returns its findings keyed by a grouping
 * key; each finding holds its output fields plus "occurrences" (the count in
 * that post). The same finder output drives both the summary (Tally) and the
 * --details rows, so the two views can never disagree.
 */
final class ScanRunner {

	public const POST_FIELDS = array( 'post_id', 'post_type', 'post_title', 'post_status' );

	/**
	 * IDs seen during the scan, tracked only when --post_id was given.
	 *
	 * @var array<int, true>
	 */
	private array $seen_ids = array();

	/**
	 * Constructor.
	 *
	 * @param PostRepository $repository Post source.
	 * @param ScanOptions    $options    Selection options.
	 */
	public function __construct(
		private readonly PostRepository $repository,
		private readonly ScanOptions $options,
	) {
	}

	/**
	 * Yields the selected posts in ascending ID order.
	 *
	 * @return Generator<int, PostRecord>
	 */
	public function posts(): Generator {
		$track = array() !== $this->options->post_ids;

		foreach ( $this->repository->each_post( $this->options ) as $post ) {
			if ( $track ) {
				$this->seen_ids[ $post->id ] = true;
			}
			yield $post;
		}
	}

	/**
	 * Aggregates findings across all posts.
	 *
	 * @param callable $finder Per-post finder: fn( PostRecord ): array<string, array<string, mixed>>.
	 */
	public function summarize( callable $finder ): Tally {
		$tally = new Tally();
		foreach ( $this->posts() as $post ) {
			foreach ( self::inspect( $post, $finder ) as $key => $fields ) {
				$tally->add( (string) $key, $fields );
			}
		}

		return $tally;
	}

	/**
	 * Yields one row per post and finding, ordered by post ID, then key.
	 *
	 * Rows are produced lazily; ResultFormatter collects them before printing so
	 * a failed scan prints no partial report. Post content is never kept beyond
	 * the current post.
	 *
	 * @param callable $finder Per-post finder: fn( PostRecord ): array<string, array<string, mixed>>.
	 * @return Generator<int, array<string, mixed>>
	 */
	public function detail_rows( callable $finder ): Generator {
		foreach ( $this->posts() as $post ) {
			$findings = self::inspect( $post, $finder );
			ksort( $findings, SORT_STRING );

			foreach ( $findings as $fields ) {
				yield self::post_fields( $post ) + $fields;
			}
		}
	}

	/**
	 * Requested IDs that did not match the other filters or do not exist.
	 *
	 * Only meaningful after posts() has been fully consumed.
	 *
	 * @return array<int, int>
	 */
	public function unmatched_post_ids(): array {
		return array_values(
			array_filter(
				$this->options->post_ids,
				fn( int $id ): bool => ! isset( $this->seen_ids[ $id ] )
			)
		);
	}

	/**
	 * Runs a scan callback on one post, adding the post ID to failures.
	 *
	 * A parsing failure (for example the PCRE backtrack limit on a very large
	 * post) aborts the command rather than silently producing wrong totals;
	 * the post ID tells the user which content to look at.
	 *
	 * @param PostRecord $post Post.
	 * @param callable   $scan Callback receiving the post.
	 * @return mixed Callback result.
	 * @throws RuntimeException With the post ID when the callback fails.
	 */
	public static function inspect( PostRecord $post, callable $scan ): mixed {
		try {
			return $scan( $post );
		} catch ( RuntimeException $e ) {
			throw new RuntimeException( sprintf( 'Post %d could not be scanned: %s', $post->id, $e->getMessage() ), 0, $e );
		}
	}

	/**
	 * Identifying columns shared by every per-post row.
	 *
	 * @param PostRecord $post Post.
	 * @return array<string, mixed>
	 */
	public static function post_fields( PostRecord $post ): array {
		return array(
			'post_id'     => $post->id,
			'post_type'   => $post->type,
			'post_title'  => $post->title,
			'post_status' => $post->status,
		);
	}
}
