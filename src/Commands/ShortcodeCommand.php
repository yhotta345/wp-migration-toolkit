<?php
/**
 * The "wp migration shortcodes" command.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use InvalidArgumentException;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Scanner\ShortcodeScanner;
use MigrationToolkit\Support\ResultFormatter;
use MigrationToolkit\Support\ScanOptions;
use MigrationToolkit\Support\ScanRunner;

/**
 * Audits shortcode usage in post content.
 */
final class ShortcodeCommand {

	private const SUMMARY_FIELDS = array( 'tag', 'posts', 'occurrences', 'registered' );

	private const DETAIL_FIELDS = array( 'post_id', 'post_type', 'post_title', 'post_status', 'tag', 'occurrences', 'registered' );

	/**
	 * Lists shortcodes used in post content and whether they are registered.
	 *
	 * Shortcodes are parsed with WordPress' shortcode grammar but never executed.
	 * Unregistered results are candidates: bracketed text such as "[Note]" can
	 * look exactly like a shortcode. "registered" reflects the shortcodes
	 * registered by the active theme and plugins in the current WordPress
	 * environment. Shortcodes inside HTML comments and pre, code, script,
	 * style and textarea elements, and escaped shortcodes ([[tag]]), are not
	 * counted.
	 *
	 * ## OPTIONS
	 *
	 * [--unregistered]
	 * : Only show shortcode tags that are not registered.
	 *
	 * [--tag=<tag>]
	 * : Only show this shortcode tag (exact, case-sensitive).
	 *
	 * [--post_type=<post-types>]
	 * : Comma-separated post types. Default: public post types except WordPress internal types.
	 *
	 * [--post_status=<post-statuses>]
	 * : Comma-separated post statuses. trash, auto-draft and inherit are not supported.
	 * ---
	 * default: publish
	 * ---
	 *
	 * [--post_id=<post-ids>]
	 * : Comma-separated post IDs. Combined with --post_type and --post_status.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 * ---
	 *
	 * [--batch-size=<number>]
	 * : Posts read per database query (1-1000).
	 * ---
	 * default: 200
	 * ---
	 *
	 * [--details]
	 * : Output one row per post and tag instead of a summary.
	 *
	 * ## EXAMPLES
	 *
	 *     # Summary of all shortcodes in published content
	 *     $ wp migration shortcodes scan
	 *
	 *     # Only unregistered shortcode candidates
	 *     $ wp migration shortcodes scan --unregistered
	 *
	 *     # Posts that use [old_button]
	 *     $ wp migration shortcodes scan --tag=old_button --details
	 *
	 *     # Export for a spreadsheet
	 *     $ wp migration shortcodes scan --format=csv > shortcodes.csv
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function scan( array $args, array $assoc_args ): void {
		CommandRunner::run(
			function () use ( $assoc_args ): void {
				$options           = ScanOptions::from_assoc_args( $assoc_args );
				$unregistered_only = ScanOptions::parse_flag( 'unregistered', $assoc_args['unregistered'] ?? null );
				$tag_filter        = CommandRunner::optional_value( $assoc_args, 'tag' );

				if ( null !== $tag_filter && ! ShortcodeScanner::is_valid_tag( $tag_filter ) ) {
					throw new InvalidArgumentException(
						sprintf( 'Invalid shortcode tag "%s". Use letters, digits, "_" and "-", starting with a letter.', $tag_filter )
					);
				}

				$scanner = new ShortcodeScanner();
				$finder  = static function ( PostRecord $post ) use ( $scanner, $unregistered_only, $tag_filter ): array {
					$findings = array();
					foreach ( $scanner->scan( $post->content ) as $tag => $occurrences ) {
						$tag        = (string) $tag;
						$registered = $scanner->is_registered( $tag );
						if ( ( $unregistered_only && $registered ) || ( null !== $tag_filter && $tag !== $tag_filter ) ) {
							continue;
						}
						$findings[ $tag ] = array(
							'tag'         => $tag,
							'occurrences' => $occurrences,
							'registered'  => $registered,
						);
					}
					return $findings;
				};

				$runner = CommandRunner::scan_runner( $options );
				if ( $options->details ) {
					ResultFormatter::render( $runner->detail_rows( $finder ), self::DETAIL_FIELDS, $options->format );
				} else {
					ResultFormatter::render( $runner->summarize( $finder )->rows(), self::SUMMARY_FIELDS, $options->format );
				}
				CommandRunner::warn_unmatched_post_ids( $runner );
			}
		);
	}
}
