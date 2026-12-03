<?php
/**
 * Test helper loaded with "wp --require=...": makes a post batch query fail.
 *
 * WMT_FAIL_BATCH=N replaces the N-th post SELECT issued by the toolkit with a
 * query referencing a column that does not exist, simulating a database error
 * in the middle of a batched scan. Nothing is written.
 *
 * @package MigrationToolkit
 */

$wmt_fail_batch = (int) getenv( 'WMT_FAIL_BATCH' );
if ( $wmt_fail_batch < 1 ) {
	return;
}

WP_CLI::add_wp_hook(
	'query',
	static function ( $query ) use ( $wmt_fail_batch ) {
		static $batches = 0;

		if ( str_starts_with( (string) $query, 'SELECT ID, post_type, post_status, post_title, post_content FROM ' ) ) {
			++$batches;
			if ( $batches === $wmt_fail_batch ) {
				return str_replace( 'SELECT ID,', 'SELECT wmt_missing_column, ID,', (string) $query );
			}
		}

		return $query;
	}
);
