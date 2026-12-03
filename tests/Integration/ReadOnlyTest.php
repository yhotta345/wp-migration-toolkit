<?php
/**
 * Read-only verification.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

/**
 * Runs every command and verifies that nothing was written by the toolkit.
 */
final class ReadOnlyTest extends WpCliTestCase {

	/**
	 * Invocations covering every command, filter and format.
	 */
	private const INVOCATIONS = array(
		array( 'migration', 'audit' ),
		array( 'migration', 'audit', '--details', '--format=csv', '--post_status=publish,draft,private' ),
		array( 'migration', 'shortcodes', 'scan', '--details', '--format=json' ),
		array( 'migration', 'blocks', 'scan', '--unregistered', '--format=csv' ),
		array( 'migration', 'urls', 'scan', '--details', '--batch-size=1' ),
	);

	public function test_posts_and_metadata_are_unchanged(): void {
		$before = $this->snapshot();

		foreach ( self::INVOCATIONS as $args ) {
			self::wp_ok( $args );
		}

		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_toolkit_issues_no_write_queries(): void {
		$log = tempnam( sys_get_temp_dir(), 'wmt-queries-' );
		$this->assertIsString( $log );

		try {
			foreach ( self::INVOCATIONS as $args ) {
				$result = self::wp(
					array_merge( array( '--require=' . __DIR__ . '/query-logger.php' ), $args ),
					array( 'WMT_QUERY_LOG' => $log )
				);
				$this->assertSame( 0, $result['exit'], $result['stderr'] );
			}

			$entries = array_map(
				static fn( string $line ): array => json_decode( $line, true ),
				file( $log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES )
			);
		} finally {
			wp_delete_file( $log );
		}

		$tool_reads  = array_filter( $entries, static fn( array $e ): bool => $e['from_tool'] && ! $e['write'] );
		$tool_writes = array_filter( $entries, static fn( array $e ): bool => $e['from_tool'] && $e['write'] );

		$this->assertNotEmpty( $tool_reads, 'The query logger did not observe the toolkit; the check would be vacuous.' );
		$this->assertSame( array(), array_column( $tool_writes, 'query' ) );
	}

	public function test_database_error_mid_scan_fails_without_partial_output(): void {
		foreach ( array( 'table', 'csv', 'json' ) as $format ) {
			foreach ( array( array( 'migration', 'audit', '--details' ), array( 'migration', 'urls', 'scan' ) ) as $command ) {
				// Batch size 1 and failing the third query: two batches have already been scanned.
				$result = self::wp(
					array_merge(
						array( '--require=' . __DIR__ . '/db-failure.php' ),
						$command,
						array( '--batch-size=1', '--format=' . $format )
					),
					array( 'WMT_FAIL_BATCH' => '3' )
				);
				$label  = implode( ' ', $command ) . " --format={$format}";

				$this->assertSame( 1, $result['exit'], $label );
				$this->assertSame( '', $result['stdout'], "{$label}: no partial report on STDOUT" );
				$this->assertStringContainsString( 'Database error while reading posts', $result['stderr'], $label );
			}
		}
	}

	/**
	 * Checksum of every post row and all post metadata.
	 *
	 * @return array<string, string>
	 */
	private function snapshot(): array {
		$code = <<<'PHP'
global $wpdb;
$posts = $wpdb->get_results( "SELECT ID, post_type, post_status, post_title, post_content, post_modified_gmt FROM {$wpdb->posts} ORDER BY ID", ARRAY_N );
$meta  = $wpdb->get_results( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} ORDER BY meta_id", ARRAY_N );
echo wp_json_encode( array( 'posts' => count( $posts ) . ':' . sha1( serialize( $posts ) ), 'postmeta' => count( $meta ) . ':' . sha1( serialize( $meta ) ) ) );
PHP;

		return json_decode( self::wp_ok( array( 'eval', $code ) ), true );
	}
}
