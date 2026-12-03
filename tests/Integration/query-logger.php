<?php
/**
 * Test helper loaded with "wp --require=...": records database queries.
 *
 * Every query passing through $wpdb is classified as read or write, and
 * attributed to the toolkit when a MigrationToolkit\ class is on the call
 * stack. This separates writes made by WordPress or plugins while booting
 * from writes made by the toolkit itself.
 *
 * @package MigrationToolkit
 */

$wmt_query_log = getenv( 'WMT_QUERY_LOG' );
if ( ! $wmt_query_log ) {
	return;
}

WP_CLI::add_wp_hook(
	'query',
	static function ( $query ) use ( $wmt_query_log ) {
		$from_tool = false;
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Test instrumentation.
			if ( isset( $frame['class'] ) && str_starts_with( $frame['class'], 'MigrationToolkit\\' ) ) {
				$from_tool = true;
				break;
			}
		}

		$entry = array(
			'write'     => 1 !== preg_match( '/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i', (string) $query ),
			'from_tool' => $from_tool,
			'query'     => substr( (string) $query, 0, 200 ),
		);
		file_put_contents( $wmt_query_log, wp_json_encode( $entry ) . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test instrumentation.

		return $query;
	}
);
