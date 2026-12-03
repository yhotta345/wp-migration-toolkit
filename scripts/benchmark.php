<?php
/**
 * Development benchmark. NOT part of the WP-CLI package.
 *
 * Usage: wp eval-file /workspace/scripts/benchmark.php [runs]
 *
 * The script runs the commands in-process with --format=json and reports wall time and
 * the peak memory reached during each run (memory_reset_peak_usage(),
 * PHP 8.2+), relative to the memory already used by WordPress and WP-CLI.
 * Results are medians of [runs] runs (default 3). Seed data first with
 * scripts/seed.php perf.
 *
 * @package MigrationToolkit
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

if ( ! function_exists( 'memory_reset_peak_usage' ) ) {
	WP_CLI::error( 'The benchmark needs PHP 8.2 or later (memory_reset_peak_usage()).' );
}

$wmt_runs = max( 1, (int) ( $args[0] ?? 3 ) );

$wmt_scenarios = array(
	'audit --batch-size=50'   => 'migration audit --post_status=publish,draft --batch-size=50',
	'audit --batch-size=200'  => 'migration audit --post_status=publish,draft --batch-size=200',
	'audit --batch-size=1000' => 'migration audit --post_status=publish,draft --batch-size=1000',
	'audit --details'         => 'migration audit --post_status=publish,draft --details',
	'shortcodes scan'         => 'migration shortcodes scan --post_status=publish,draft',
	'blocks scan'             => 'migration blocks scan --post_status=publish,draft',
	'urls scan'               => 'migration urls scan --post_status=publish,draft',
	'urls scan --details'     => 'migration urls scan --post_status=publish,draft --details',
);

/**
 * Median of a list of numbers.
 *
 * @param array<int, float|int> $values Values.
 */
function wmt_median( array $values ): float {
	sort( $values );
	$middle = intdiv( count( $values ), 2 );

	return count( $values ) % 2 ? (float) $values[ $middle ] : ( $values[ $middle - 1 ] + $values[ $middle ] ) / 2;
}

global $wpdb;
$wmt_rows = array();
foreach ( $wmt_scenarios as $wmt_label => $wmt_command ) {
	$wmt_times = array();
	$wmt_peaks = array();
	$wmt_count = 0;

	for ( $wmt_i = 0; $wmt_i < $wmt_runs; $wmt_i++ ) {
		gc_collect_cycles();
		$wpdb->flush();
		memory_reset_peak_usage();
		$wmt_baseline = memory_get_usage();
		$wmt_start    = hrtime( true );

		$wmt_output = WP_CLI::runcommand(
			$wmt_command . ' --format=json',
			array(
				'launch' => false,
				'return' => true,
			)
		);

		$wmt_times[] = ( hrtime( true ) - $wmt_start ) / 1e9;
		$wmt_peaks[] = memory_get_peak_usage() - $wmt_baseline;
		$wmt_decoded = json_decode( $wmt_output, true );
		$wmt_count   = is_array( $wmt_decoded ) ? count( $wmt_decoded ) : -1;
		unset( $wmt_output, $wmt_decoded );
	}

	$wmt_rows[] = array(
		'scenario'        => $wmt_label,
		'output_rows'     => $wmt_count,
		'median_seconds'  => round( wmt_median( $wmt_times ), 2 ),
		'peak_memory_mib' => round( wmt_median( $wmt_peaks ) / 1048576, 1 ),
	);
}

$wmt_total = WP_CLI::runcommand(
	'migration audit --post_status=publish,draft --format=json',
	array(
		'launch' => false,
		'return' => true,
	)
);

WP_CLI::log( sprintf( 'PHP %s, WordPress %s, WP-CLI %s, %d run(s) per scenario', PHP_VERSION, get_bloginfo( 'version' ), WP_CLI_VERSION, $wmt_runs ) );
WP_CLI::log( 'Audit summary: ' . $wmt_total );
WP_CLI\Utils\format_items( 'table', $wmt_rows, array_keys( $wmt_rows[0] ) );
