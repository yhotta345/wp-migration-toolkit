<?php
/**
 * Shared command plumbing.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use InvalidArgumentException;
use MigrationToolkit\MigrationToolkit;
use MigrationToolkit\Repository\PostRepository;
use MigrationToolkit\Support\ScanOptions;
use MigrationToolkit\Support\ScanRunner;
use RuntimeException;
use WP_CLI;

/**
 * Turns domain exceptions into WP-CLI errors (message on STDERR, exit code 1)
 * and reports requested post IDs that were not scanned.
 *
 * Findings, including unregistered blocks or shortcode candidates, are never
 * errors: a successful scan always exits with 0.
 */
final class CommandRunner {

	/**
	 * Runs a command body.
	 *
	 * @param callable(): void $body Command body.
	 */
	public static function run( callable $body ): void {
		MigrationToolkit::assert_wordpress_version();

		try {
			$body();
		} catch ( InvalidArgumentException | RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
	}

	/**
	 * Creates the scan runner for the current site.
	 *
	 * @param ScanOptions $options Validated options.
	 */
	public static function scan_runner( ScanOptions $options ): ScanRunner {
		global $wpdb;

		return new ScanRunner( new PostRepository( $wpdb ), $options );
	}

	/**
	 * Warns on STDERR about --post_id values that matched nothing.
	 *
	 * @param ScanRunner $runner Runner whose posts() has been consumed.
	 */
	public static function warn_unmatched_post_ids( ScanRunner $runner ): void {
		$unmatched = $runner->unmatched_post_ids();
		if ( array() !== $unmatched ) {
			WP_CLI::warning(
				sprintf(
					'Post ID(s) %s were not scanned: they do not exist or do not match --post_type/--post_status.',
					implode( ', ', $unmatched )
				)
			);
		}
	}

	/**
	 * Reads an optional single-value option.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI associative arguments.
	 * @param string               $option     Option name.
	 * @throws InvalidArgumentException When given without a value.
	 */
	public static function optional_value( array $assoc_args, string $option ): ?string {
		if ( ! array_key_exists( $option, $assoc_args ) ) {
			return null;
		}

		$value = $assoc_args[ $option ];
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw new InvalidArgumentException( sprintf( '--%s requires a value.', $option ) );
		}

		return trim( $value );
	}
}
