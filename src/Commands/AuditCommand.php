<?php
/**
 * The "wp migration audit" command.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use Generator;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Scanner\BlockScanner;
use MigrationToolkit\Scanner\ContentClassifier;
use MigrationToolkit\Scanner\ShortcodeScanner;
use MigrationToolkit\Scanner\UrlScanner;
use MigrationToolkit\Support\ResultFormatter;
use MigrationToolkit\Support\ScanOptions;
use MigrationToolkit\Support\ScanRunner;

/**
 * Produces a content overview by running every scanner in a single pass.
 */
final class AuditCommand {

	/**
	 * Summary metrics, in output order. Every metric counts posts, not occurrences.
	 */
	private const METRICS = array(
		'total_posts',
		'empty_content_posts',
		'classic_only_posts',
		'block_content_posts',
		'posts_with_shortcodes',
		'posts_with_unregistered_shortcode_candidates',
		'posts_with_unregistered_blocks',
		'posts_with_external_urls',
	);

	private const DETAIL_FIELDS = array(
		'post_id',
		'post_type',
		'post_title',
		'post_status',
		'content_format',
		'shortcode_occurrences',
		'unregistered_shortcode_occurrences',
		'block_occurrences',
		'unregistered_block_occurrences',
		'url_occurrences',
		'external_url_occurrences',
	);

	/**
	 * Scanners shared by every post of the run.
	 *
	 * @var ShortcodeScanner
	 */
	private ShortcodeScanner $shortcodes;

	/**
	 * Block scanner.
	 *
	 * @var BlockScanner
	 */
	private BlockScanner $blocks;

	/**
	 * URL scanner.
	 *
	 * @var UrlScanner
	 */
	private UrlScanner $urls;

	/**
	 * Summarises content formats, shortcodes, blocks and external URLs.
	 *
	 * Each post is read once and passed to the same scanners used by the
	 * "shortcodes scan", "blocks scan" and "urls scan" commands. All summary
	 * values are numbers of posts:
	 *
	 * - total_posts: posts scanned.
	 * - empty_content_posts: post_content is empty or whitespace only.
	 * - classic_only_posts: non-empty content without any block delimiter.
	 * - block_content_posts: content with at least one block delimiter
	 *   (content mixing classic HTML and blocks counts here).
	 * - posts_with_shortcodes: at least one shortcode, registered or not.
	 * - posts_with_unregistered_shortcode_candidates: at least one unregistered shortcode candidate.
	 * - posts_with_unregistered_blocks: at least one block not registered on the server.
	 * - posts_with_external_urls: at least one URL whose host differs from the site host.
	 *
	 * With --details, one row per post is printed instead, with occurrence
	 * counts per post.
	 *
	 * ## OPTIONS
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
	 * : Output one row per post instead of the summary.
	 *
	 * ## EXAMPLES
	 *
	 *     # Overview of published posts, pages and public custom post types
	 *     $ wp migration audit
	 *
	 *     # Include drafts
	 *     $ wp migration audit --post_status=publish,draft
	 *
	 *     # Per-post report as CSV
	 *     $ wp migration audit --details --format=csv > audit.csv
	 *
	 *     # Machine-readable summary
	 *     $ wp migration audit --format=json
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		CommandRunner::run(
			function () use ( $assoc_args ): void {
				$options          = ScanOptions::from_assoc_args( $assoc_args );
				$this->shortcodes = new ShortcodeScanner();
				$this->blocks     = new BlockScanner();
				$this->urls       = UrlScanner::for_current_site();

				$runner = CommandRunner::scan_runner( $options );
				if ( $options->details ) {
					ResultFormatter::render( $this->detail_rows( $runner ), self::DETAIL_FIELDS, $options->format );
				} else {
					ResultFormatter::render( $this->summary_rows( $runner ), array( 'metric', 'value' ), $options->format );
				}
				CommandRunner::warn_unmatched_post_ids( $runner );
			}
		);
	}

	/**
	 * Counts posts per metric in a single pass.
	 *
	 * @param ScanRunner $runner Post source.
	 * @return array<int, array{metric: string, value: int}>
	 */
	private function summary_rows( ScanRunner $runner ): array {
		$totals = array_fill_keys( self::METRICS, 0 );

		foreach ( $runner->posts() as $post ) {
			$audit = ScanRunner::inspect( $post, fn( PostRecord $record ): array => $this->audit_post( $record ) );

			$format_metric = match ( $audit['content_format'] ) {
				ContentClassifier::EMPTY   => 'empty_content_posts',
				ContentClassifier::CLASSIC => 'classic_only_posts',
				ContentClassifier::BLOCK   => 'block_content_posts',
			};

			++$totals['total_posts'];
			++$totals[ $format_metric ];

			$totals['posts_with_shortcodes']                        += (int) ( $audit['shortcode_occurrences'] > 0 );
			$totals['posts_with_unregistered_shortcode_candidates'] += (int) ( $audit['unregistered_shortcode_occurrences'] > 0 );
			$totals['posts_with_unregistered_blocks']               += (int) ( $audit['unregistered_block_occurrences'] > 0 );
			$totals['posts_with_external_urls']                     += (int) ( $audit['external_url_occurrences'] > 0 );
		}

		$rows = array();
		foreach ( $totals as $metric => $value ) {
			$rows[] = array(
				'metric' => $metric,
				'value'  => $value,
			);
		}

		return $rows;
	}

	/**
	 * Yields one row per post, in ID order.
	 *
	 * @param ScanRunner $runner Post source.
	 * @return Generator<int, array<string, mixed>>
	 */
	private function detail_rows( ScanRunner $runner ): Generator {
		foreach ( $runner->posts() as $post ) {
			yield ScanRunner::post_fields( $post ) + ScanRunner::inspect( $post, fn( PostRecord $record ): array => $this->audit_post( $record ) );
		}
	}

	/**
	 * Runs all scanners on one post.
	 *
	 * @param PostRecord $post Post.
	 * @return array{content_format: string, shortcode_occurrences: int, unregistered_shortcode_occurrences: int, block_occurrences: int, unregistered_block_occurrences: int, url_occurrences: int, external_url_occurrences: int}
	 */
	private function audit_post( PostRecord $post ): array {
		$result = array(
			'content_format'                     => ContentClassifier::classify( $post->content ),
			'shortcode_occurrences'              => 0,
			'unregistered_shortcode_occurrences' => 0,
			'block_occurrences'                  => 0,
			'unregistered_block_occurrences'     => 0,
			'url_occurrences'                    => 0,
			'external_url_occurrences'           => 0,
		);

		if ( ContentClassifier::EMPTY === $result['content_format'] ) {
			return $result;
		}

		foreach ( $this->shortcodes->scan( $post->content ) as $tag => $occurrences ) {
			$result['shortcode_occurrences'] += $occurrences;
			if ( ! $this->shortcodes->is_registered( (string) $tag ) ) {
				$result['unregistered_shortcode_occurrences'] += $occurrences;
			}
		}

		foreach ( $this->blocks->scan( $post->content ) as $block => $occurrences ) {
			$result['block_occurrences'] += $occurrences;
			if ( ! $this->blocks->is_registered( (string) $block ) ) {
				$result['unregistered_block_occurrences'] += $occurrences;
			}
		}

		foreach ( $this->urls->scan( $post->content ) as $reference ) {
			++$result['url_occurrences'];
			if ( ! $reference->internal ) {
				++$result['external_url_occurrences'];
			}
		}

		return $result;
	}
}
