<?php
/**
 * The "wp migration urls" command.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use InvalidArgumentException;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Scanner\UrlReference;
use MigrationToolkit\Scanner\UrlScanner;
use MigrationToolkit\Support\ResultFormatter;
use MigrationToolkit\Support\ScanOptions;

/**
 * Audits URL references in post content.
 */
final class UrlCommand {

	private const SUMMARY_FIELDS = array( 'host', 'posts', 'occurrences', 'internal' );

	private const DETAIL_FIELDS = array( 'post_id', 'post_type', 'post_title', 'post_status', 'url', 'host', 'type', 'attribute', 'occurrences', 'internal' );

	/**
	 * Lists hosts referenced from HTML attributes in post content.
	 *
	 * Scanned attributes: a[href] (link), img[src], img[srcset], video[poster]
	 * (image), iframe[src] (embed), video[src], audio[src], source[src],
	 * source[srcset] (media). URLs in CSS, JavaScript, shortcode attributes or
	 * block JSON attributes are not scanned. No URL is requested.
	 *
	 * A reference is internal when its host equals the host of home_url()
	 * (case-insensitive, port ignored; subdomains are different hosts).
	 * Relative URLs are internal. mailto:, tel:, javascript:, data:, blob: and
	 * other non-HTTP schemes, fragment-only and empty values are ignored.
	 *
	 * In --details output, user info, query strings and fragments are removed
	 * from the url column because they may contain credentials or tokens.
	 * Counts are computed before removal, so they are not affected.
	 *
	 * ## OPTIONS
	 *
	 * [--domain=<host>]
	 * : Only show references to this host (exact, case-insensitive match; subdomains are not included).
	 *
	 * [--external]
	 * : Only show references to hosts other than the site host.
	 *
	 * [--type=<type>]
	 * : Only show references of this type.
	 * ---
	 * options:
	 *   - link
	 *   - image
	 *   - embed
	 *   - media
	 * ---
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
	 * : Output one row per post and URL instead of a summary by host.
	 *
	 * ## EXAMPLES
	 *
	 *     # Hosts referenced from published content
	 *     $ wp migration urls scan
	 *
	 *     # Only external hosts
	 *     $ wp migration urls scan --external
	 *
	 *     # Every reference to the old domain, per post
	 *     $ wp migration urls scan --domain=old.example.com --details
	 *
	 *     # Image references only
	 *     $ wp migration urls scan --type=image
	 *
	 * @param array<int, string>   $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function scan( array $args, array $assoc_args ): void {
		CommandRunner::run(
			function () use ( $assoc_args ): void {
				$options       = ScanOptions::from_assoc_args( $assoc_args );
				$external_only = ScanOptions::parse_flag( 'external', $assoc_args['external'] ?? null );
				$domain        = CommandRunner::optional_value( $assoc_args, 'domain' );
				$type          = CommandRunner::optional_value( $assoc_args, 'type' );

				if ( null !== $domain ) {
					if ( 1 !== preg_match( '/^[^\s\/:?#@]+$/', $domain ) ) {
						throw new InvalidArgumentException(
							sprintf( 'Invalid domain "%s". Pass a host name only, e.g. "old.example.com" (no scheme, port or path).', $domain )
						);
					}
					$domain = UrlScanner::normalize_host( $domain );
				}
				if ( null !== $type && ! in_array( $type, UrlScanner::TYPES, true ) ) {
					throw new InvalidArgumentException(
						sprintf( 'Invalid type "%s". Supported types: %s.', $type, implode( ', ', UrlScanner::TYPES ) )
					);
				}

				$scanner = UrlScanner::for_current_site();
				$filter  = static fn( UrlReference $reference ): bool =>
					( ! $external_only || ! $reference->internal )
					&& ( null === $domain || $reference->host === $domain )
					&& ( null === $type || $reference->type === $type );

				$runner = CommandRunner::scan_runner( $options );
				if ( $options->details ) {
					ResultFormatter::render(
						$runner->detail_rows( static fn( PostRecord $post ): array => self::group_by_url( $scanner->scan( $post->content ), $filter ) ),
						self::DETAIL_FIELDS,
						$options->format
					);
				} else {
					ResultFormatter::render(
						$runner->summarize( static fn( PostRecord $post ): array => self::group_by_host( $scanner->scan( $post->content ), $filter ) )->rows(),
						self::SUMMARY_FIELDS,
						$options->format
					);
				}
				CommandRunner::warn_unmatched_post_ids( $runner );
			}
		);
	}

	/**
	 * Groups a post's references by host for the summary.
	 *
	 * @param array<int, UrlReference>     $references References in one post.
	 * @param callable(UrlReference): bool $filter     Reference filter.
	 * @return array<string, array<string, mixed>>
	 */
	private static function group_by_host( array $references, callable $filter ): array {
		$findings = array();
		foreach ( array_filter( $references, $filter ) as $reference ) {
			$key = $reference->host;
			if ( ! isset( $findings[ $key ] ) ) {
				$findings[ $key ] = array(
					'host'        => $reference->host,
					'occurrences' => 0,
					'internal'    => $reference->internal,
				);
			}
			++$findings[ $key ]['occurrences'];
		}

		return $findings;
	}

	/**
	 * Groups a post's references by displayed URL, type and attribute.
	 *
	 * Grouping happens on the redacted URL, so two URLs that differ only in
	 * their query string share a row; the occurrence total is unchanged.
	 *
	 * @param array<int, UrlReference>     $references References in one post.
	 * @param callable(UrlReference): bool $filter     Reference filter.
	 * @return array<string, array<string, mixed>>
	 */
	private static function group_by_url( array $references, callable $filter ): array {
		$findings = array();
		foreach ( array_filter( $references, $filter ) as $reference ) {
			$key = $reference->display_url . "\0" . $reference->type . "\0" . $reference->attribute;
			if ( ! isset( $findings[ $key ] ) ) {
				$findings[ $key ] = array(
					'url'         => $reference->display_url,
					'host'        => $reference->host,
					'type'        => $reference->type,
					'attribute'   => $reference->attribute,
					'occurrences' => 0,
					'internal'    => $reference->internal,
				);
			}
			++$findings[ $key ]['occurrences'];
		}

		return $findings;
	}
}
