<?php
/**
 * PHPUnit bootstrap.
 *
 * Both suites need WordPress core: the scanners call parse_blocks(),
 * get_shortcode_regex() and WP_HTML_Tag_Processor, which is the point of the
 * design (WordPress' own parsers, not re-implementations). WordPress is
 * loaded from WP_ROOT (default /var/www/html, the Docker setup). Unit tests
 * inject registration checks and never touch the database; integration tests
 * run the installed "wp" binary against the seeded fixture set.
 *
 * @package MigrationToolkit
 */

// PHPUnit includes this file from inside a method; wp-config.php expects to run in global scope.
global $table_prefix;

require dirname( __DIR__ ) . '/vendor/autoload.php';

$wmt_wp_root = getenv( 'WP_ROOT' ) ? getenv( 'WP_ROOT' ) : '/var/www/html';
if ( ! is_file( $wmt_wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "WordPress not found at {$wmt_wp_root}. Set WP_ROOT to a WordPress installation (see README).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI message.
	exit( 1 );
}

define( 'WP_USE_THEMES', false );
require $wmt_wp_root . '/wp-load.php';
