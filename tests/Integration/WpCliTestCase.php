<?php
/**
 * Base class for end-to-end WP-CLI tests.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Runs the real "wp" binary, with the package installed through
 * "wp package install", against a site seeded with scripts/seed.php small.
 *
 * Environment:
 * - WP_CLI_BIN: WP-CLI executable (default "wp").
 * - WP_ROOT:    WordPress path (default /var/www/html).
 */
abstract class WpCliTestCase extends TestCase {

	/**
	 * Fixture key => post ID.
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $fixture_ids = null;

	/**
	 * Runs WP-CLI without a shell.
	 *
	 * @param array<int, string>    $args WP-CLI arguments.
	 * @param array<string, string> $env  Extra environment variables.
	 * @return array{exit: int, stdout: string, stderr: string}
	 */
	protected static function wp( array $args, array $env = array() ): array {
		$command = array_merge(
			array( getenv( 'WP_CLI_BIN' ) ? getenv( 'WP_CLI_BIN' ) : 'wp', '--path=' . self::wp_root() ),
			$args
		);

		// An argument array (no shell) avoids quoting issues; this is test tooling, not shipped code.
		$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
			$command,
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes,
			null,
			array_merge( getenv(), $env )
		);
		self::assertIsResource( $process, 'Could not start WP-CLI.' );

		$stdout = (string) stream_get_contents( $pipes[1] );
		$stderr = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Process pipe.
		fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Process pipe.

		return array(
			'exit'   => proc_close( $process ),
			'stdout' => $stdout,
			'stderr' => $stderr,
		);
	}

	/**
	 * Runs a command that must succeed and returns STDOUT.
	 *
	 * @param array<int, string> $args WP-CLI arguments.
	 */
	protected static function wp_ok( array $args ): string {
		$result = self::wp( $args );
		self::assertSame( 0, $result['exit'], 'wp ' . implode( ' ', $args ) . " failed:\n" . $result['stderr'] );

		return $result['stdout'];
	}

	/**
	 * Runs a command with --format=json and decodes the output.
	 *
	 * @param array<int, string> $args WP-CLI arguments (without --format).
	 * @return array<int, array<string, mixed>>
	 */
	protected static function wp_json( array $args ): array {
		$stdout  = self::wp_ok( array_merge( $args, array( '--format=json' ) ) );
		$decoded = json_decode( $stdout, true );
		self::assertIsArray( $decoded, "STDOUT is not a JSON array:\n" . $stdout );

		return $decoded;
	}

	/**
	 * Post ID of a small fixture.
	 *
	 * @param string $key Fixture key from tests/Fixtures/small-posts.php.
	 */
	protected static function fixture_id( string $key ): int {
		if ( null === self::$fixture_ids ) {
			$code   = 'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = \'_wmt_fixture_key\' AND post_id IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = \'_wmt_fixture\' AND meta_value = \'small\' )", ARRAY_A ) );';
			$rows   = json_decode( self::wp_ok( array( 'eval', $code ) ), true );
			$mapped = array();
			foreach ( (array) $rows as $row ) {
				$mapped[ $row['meta_value'] ] = (int) $row['post_id'];
			}
			self::$fixture_ids = $mapped;
		}

		if ( ! isset( self::$fixture_ids[ $key ] ) ) {
			self::fail( "Fixture \"{$key}\" is missing. Run: wp eval-file scripts/seed.php small" );
		}

		return self::$fixture_ids[ $key ];
	}

	/**
	 * Comma-separated --post_id value for fixtures.
	 *
	 * @param string ...$keys Fixture keys.
	 */
	protected static function ids( string ...$keys ): string {
		return '--post_id=' . implode( ',', array_map( array( self::class, 'fixture_id' ), $keys ) );
	}

	/**
	 * Site host as seen by the scanner.
	 */
	protected static function site_host(): string {
		return strtolower( trim( self::wp_ok( array( 'eval', 'echo wp_parse_url( home_url(), PHP_URL_HOST );' ) ) ) );
	}

	/**
	 * WordPress path.
	 */
	private static function wp_root(): string {
		return getenv( 'WP_ROOT' ) ? getenv( 'WP_ROOT' ) : '/var/www/html';
	}
}
