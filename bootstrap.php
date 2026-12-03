<?php
/**
 * WP-CLI package entry point.
 *
 * Composer loads this file for every WP-CLI invocation once the package is
 * installed, so it must stay cheap and must not use syntax newer than what an
 * outdated PHP runtime can parse: on an unsupported runtime the package bows
 * out instead of breaking unrelated WP-CLI commands.
 *
 * @package MigrationToolkit
 */

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
	WP_CLI::warning( 'WP Migration Toolkit requires PHP 8.1 or later. The "wp migration" commands are not available.' );
	return;
}

// When loaded with "wp --require=bootstrap.php" instead of as an installed
// package, Composer's autoloader is not registered yet: map the PSR-4
// namespace to src/ directly.
if ( ! class_exists( 'MigrationToolkit\\MigrationToolkit' ) ) {
	spl_autoload_register(
		static function ( $class_name ) {
			$prefix = 'MigrationToolkit\\';
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				return;
			}
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_file( $file ) ) {
				require $file;
			}
		}
	);
}

MigrationToolkit\MigrationToolkit::register();
