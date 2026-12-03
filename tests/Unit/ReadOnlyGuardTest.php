<?php
/**
 * Static guard against write operations in the package source.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Fails when shipped code calls APIs that write data, execute content or
 * perform network requests. Complements the runtime query log check in the
 * integration suite.
 */
final class ReadOnlyGuardTest extends TestCase {

	/**
	 * Forbidden patterns and why.
	 */
	private const FORBIDDEN = array(
		'/\bwp_(insert|update|delete|trash|untrash)_post\b/' => 'post writes',
		'/\b(add|update|delete)_(option|post_meta|metadata|site_option|transient|site_transient)\b/' => 'option / meta writes',
		'/->\s*(query|insert|update|delete|replace)\s*\(/' => 'raw $wpdb writes',
		'/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|TRUNCATE|CREATE)\s+(INTO|TABLE|FROM|\{|`|wp_)/i' => 'write SQL',
		'/\bwp_(remote|safe_remote)_\w+\s*\(/'             => 'HTTP requests',
		'/\b(curl_init|file_get_contents|fopen|file_put_contents|fsockopen|unlink|rename)\s*\(/' => 'file system / network access',
		'/\b(do_shortcode|do_blocks|render_block|apply_shortcodes)\s*\(/' => 'executing content',
		'/apply_filters\s*\(\s*[\'"]the_(content|title)[\'"]/' => 'content filters',
		'/\b(switch_theme|activate_plugin|deactivate_plugins|delete_plugins)\s*\(/' => 'theme / plugin changes',
	);

	public function test_package_source_contains_no_write_operations(): void {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/bootstrap.php' );

		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src' ) );
		foreach ( $iterator as $file ) {
			if ( $file->isFile() && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}

		$this->assertGreaterThan( 10, count( $files ), 'Source files were not found.' );

		$violations = array();
		foreach ( $files as $path ) {
			$code = $this->code_without_comments( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			foreach ( self::FORBIDDEN as $pattern => $reason ) {
				if ( preg_match( $pattern, $code, $match ) ) {
					$violations[] = sprintf( '%s: "%s" (%s)', substr( $path, strlen( $root ) + 1 ), $match[0], $reason );
				}
			}
		}

		$this->assertSame( array(), $violations );
	}

	/**
	 * Strips comments so documentation that mentions forbidden APIs is not flagged.
	 *
	 * @param string $code PHP source.
	 */
	private function code_without_comments( string $code ): string {
		$output = '';
		foreach ( token_get_all( $code ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$output .= is_array( $token ) ? $token[1] : $token;
		}

		return $output;
	}
}
