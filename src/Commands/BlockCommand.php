<?php
/**
 * The "wp migration blocks" command.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use InvalidArgumentException;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Scanner\BlockScanner;
use MigrationToolkit\Support\ResultFormatter;
use MigrationToolkit\Support\ScanOptions;

/**
 * Audits Gutenberg block usage in post content.
 */
final class BlockCommand {

	private const SUMMARY_FIELDS = array( 'block', 'namespace', 'posts', 'occurrences', 'registered' );

	private const DETAIL_FIELDS = array( 'post_id', 'post_type', 'post_title', 'post_status', 'block', 'occurrences', 'registered' );

	/**
	 * Lists blocks used in post content and whether they are registered.
	 *
	 * Blocks are read with parse_blocks(), including blocks nested inside
	 * groups, columns and other containers. Classic (freeform) content is not
	 * counted as a block. core/block references to synced patterns are counted,
	 * but the referenced patterns are not expanded.
	 *
	 * "registered" means registered on the server (WP_Block_Type_Registry) in
	 * the current environment. Blocks registered only in JavaScript are
	 * reported as unregistered. Registration does not guarantee that a block
	 * is valid or renders correctly in the editor.
	 *
	 * ## OPTIONS
	 *
	 * [--unregistered]
	 * : Only show blocks that are not registered on the server.
	 *
	 * [--namespace=<namespace>]
	 * : Only show blocks in this namespace, e.g. "core" or "legacy-theme".
	 *
	 * [--block=<block-name>]
	 * : Only show this block, e.g. "legacy-theme/box".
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
	 * : Output one row per post and block instead of a summary.
	 *
	 * ## EXAMPLES
	 *
	 *     # Summary of all blocks in published content
	 *     $ wp migration blocks scan
	 *
	 *     # Blocks from a theme that is being replaced
	 *     $ wp migration blocks scan --namespace=legacy-theme
	 *
	 *     # Posts that use a specific block
	 *     $ wp migration blocks scan --block=legacy-theme/box --details
	 *
	 *     # Unregistered blocks, per post, as JSON
	 *     $ wp migration blocks scan --unregistered --details --format=json
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function scan( array $args, array $assoc_args ): void {
		CommandRunner::run(
			function () use ( $assoc_args ): void {
				$options           = ScanOptions::from_assoc_args( $assoc_args );
				$unregistered_only = ScanOptions::parse_flag( 'unregistered', $assoc_args['unregistered'] ?? null );
				$namespace_filter  = CommandRunner::optional_value( $assoc_args, 'namespace' );
				$block_filter      = CommandRunner::optional_value( $assoc_args, 'block' );

				// Same character rules as register_block_type().
				if ( null !== $namespace_filter && 1 !== preg_match( '/^[a-z0-9-]+$/', $namespace_filter ) ) {
					throw new InvalidArgumentException(
						sprintf( 'Invalid block namespace "%s". Use lower-case letters, digits and "-", e.g. "legacy-theme".', $namespace_filter )
					);
				}
				if ( null !== $block_filter && 1 !== preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $block_filter ) ) {
					throw new InvalidArgumentException(
						sprintf( 'Invalid block name "%s". Use the "namespace/name" form, e.g. "legacy-theme/box".', $block_filter )
					);
				}

				$scanner = new BlockScanner();
				$finder  = static function ( PostRecord $post ) use ( $scanner, $unregistered_only, $namespace_filter, $block_filter ): array {
					$findings = array();
					foreach ( $scanner->scan( $post->content ) as $block => $occurrences ) {
						$block      = (string) $block;
						$namespace  = BlockScanner::namespace_of( $block );
						$registered = $scanner->is_registered( $block );
						if ( ( $unregistered_only && $registered )
							|| ( null !== $namespace_filter && $namespace !== $namespace_filter )
							|| ( null !== $block_filter && $block !== $block_filter ) ) {
							continue;
						}
						$findings[ $block ] = array(
							'block'       => $block,
							'namespace'   => $namespace,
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
