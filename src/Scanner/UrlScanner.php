<?php
/**
 * URL reference detection.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Scanner;

use WP_HTML_Tag_Processor;

/**
 * Extracts URL references from HTML attributes in post_content.
 *
 * HTML is read with WP_HTML_Tag_Processor, which follows the HTML parsing
 * rules for attributes (quoting, character references, case) and skips
 * comments, so block delimiter JSON is not scanned. Attribute values arrive
 * already entity-decoded ("&amp;" becomes "&").
 *
 * Classification:
 * - http(s) and protocol-relative URLs: host from the URL, lower-cased.
 * - root-relative ("/path") and path-relative ("img/a.jpg", "../a") URLs:
 *   internal, attributed to the site host. They are not resolved to absolute
 *   URLs, so no URL is ever invented from a guessed base.
 * - Other schemes (mailto:, tel:, javascript:, data:, blob:, ...),
 *   fragment-only references, empty values and http(s) URLs without a
 *   parsable host are ignored.
 *
 * Internal means "same host name as home_url()", compared case-insensitively;
 * ports are ignored and subdomains (including www.) are different hosts.
 *
 * No URL is ever requested.
 */
final class UrlScanner {

	public const TYPES = array( 'link', 'image', 'embed', 'media' );

	/**
	 * Scanned attributes and the reference type they represent.
	 */
	private const ATTRIBUTES = array(
		'A'      => array( 'href' => 'link' ),
		'IMG'    => array(
			'src'    => 'image',
			'srcset' => 'image',
		),
		'IFRAME' => array( 'src' => 'embed' ),
		'VIDEO'  => array(
			'src'    => 'media',
			'poster' => 'image',
		),
		'AUDIO'  => array( 'src' => 'media' ),
		'SOURCE' => array(
			'src'    => 'media',
			'srcset' => 'media',
		),
	);

	/**
	 * ASCII whitespace as defined by the HTML standard.
	 */
	private const HTML_WHITESPACE = " \t\n\r\f";

	/**
	 * Lower-case site host.
	 *
	 * @var string
	 */
	private string $site_host;

	/**
	 * Constructor.
	 *
	 * @param string $site_host Host of home_url().
	 */
	public function __construct( string $site_host ) {
		$this->site_host = self::normalize_host( $site_host );
	}

	/**
	 * Builds a scanner for the current site (or the --url site on multisite).
	 */
	public static function for_current_site(): self {
		return new self( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * The normalised site host used for internal references.
	 */
	public function site_host(): string {
		return $this->site_host;
	}

	/**
	 * Returns URL references in document order.
	 *
	 * Malformed HTML is handled the way WP_HTML_Tag_Processor handles it: tags
	 * are read up to the point where the markup becomes unparsable (for
	 * example an unclosed tag at the end), and the rest is skipped.
	 *
	 * @param string $content Raw post_content.
	 * @return array<int, UrlReference>
	 */
	public function scan( string $content ): array {
		if ( ! str_contains( $content, '<' ) ) {
			return array();
		}

		$references = array();
		$processor  = new WP_HTML_Tag_Processor( $content );

		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			if ( null === $tag || ! isset( self::ATTRIBUTES[ $tag ] ) ) {
				continue;
			}

			foreach ( self::ATTRIBUTES[ $tag ] as $attribute => $type ) {
				$value = $processor->get_attribute( $attribute );
				if ( ! is_string( $value ) ) {
					continue; // Absent, or present without a value.
				}

				$urls = 'srcset' === $attribute ? self::parse_srcset( $value ) : array( $value );
				foreach ( $urls as $url ) {
					$reference = $this->classify( $url, $type, $attribute );
					if ( null !== $reference ) {
						$references[] = $reference;
					}
				}
			}
		}

		return $references;
	}

	/**
	 * Extracts the URLs of a srcset attribute.
	 *
	 * Follows the candidate splitting of the HTML standard's srcset parsing
	 * algorithm: a URL runs until whitespace, so URLs containing commas
	 * (common with image CDNs, e.g. "/w_100,h_50/a.jpg") are kept intact;
	 * descriptors run until a comma outside parentheses. Descriptors
	 * themselves are not validated.
	 *
	 * @param string $srcset Attribute value.
	 * @return array<int, string>
	 */
	public static function parse_srcset( string $srcset ): array {
		$urls     = array();
		$length   = strlen( $srcset );
		$position = 0;

		while ( true ) {
			$position += strspn( $srcset, self::HTML_WHITESPACE . ',', $position );
			if ( $position >= $length ) {
				break;
			}

			$url_length = strcspn( $srcset, self::HTML_WHITESPACE, $position );
			$url        = substr( $srcset, $position, $url_length );
			$position  += $url_length;

			if ( str_ends_with( $url, ',' ) ) {
				// "a.jpg,b.jpg 2x": trailing commas end the candidate, no descriptors.
				$url = rtrim( $url, ',' );
			} else {
				$in_parentheses = false;
				for ( ; $position < $length; $position++ ) {
					$char = $srcset[ $position ];
					if ( '(' === $char ) {
						$in_parentheses = true;
					} elseif ( ')' === $char ) {
						$in_parentheses = false;
					} elseif ( ',' === $char && ! $in_parentheses ) {
						++$position;
						break;
					}
				}
			}

			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	/**
	 * Lower-cases a host name and drops a trailing root dot.
	 *
	 * @param string $host Host name.
	 */
	public static function normalize_host( string $host ): string {
		return rtrim( strtolower( $host ), '.' );
	}

	/**
	 * Turns an attribute value into a reference, or null when out of scope.
	 *
	 * @param string $raw       Attribute value (entity-decoded).
	 * @param string $type      Reference type.
	 * @param string $attribute Attribute name.
	 */
	private function classify( string $raw, string $type, string $attribute ): ?UrlReference {
		$url = trim( $raw, self::HTML_WHITESPACE );
		if ( '' === $url || str_starts_with( $url, '#' ) ) {
			return null;
		}

		// Browsers treat "\" like "/" in web URLs, so "\\host/" and "/\host/" are
		// protocol-relative. Normalise the prefix so the host is classified (and
		// user info removed) instead of passing it through as a relative path.
		if ( 1 === preg_match( '#^[/\\\\]{2}#', $url ) ) {
			$url = '//' . substr( $url, 2 );
		}

		$has_scheme = 1 === preg_match( '/^([A-Za-z][A-Za-z0-9+.\-]*):/', $url, $scheme_match );
		if ( $has_scheme && ! in_array( strtolower( $scheme_match[1] ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		if ( ! $has_scheme && ! str_starts_with( $url, '//' ) ) {
			return new UrlReference( self::strip_query_and_fragment( $url ), $this->site_host, true, $type, $attribute );
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['host'] ) ) {
			return null;
		}

		$host = self::normalize_host( $parts['host'] );
		if ( '' === $host || 1 === preg_match( '/[\s<>"\'`{}|\\\\^]/', $host ) ) {
			return null;
		}

		return new UrlReference(
			self::display_url( $parts, $host ),
			$host,
			$host === $this->site_host,
			$type,
			$attribute
		);
	}

	/**
	 * Rebuilds an absolute URL from scheme, host, port and path only.
	 *
	 * Rebuilding (rather than cutting the string) guarantees that user info
	 * never reaches the output, even when a password contains "?" or "#".
	 *
	 * @param array<string, mixed> $parts Result of wp_parse_url().
	 * @param string               $host  Normalised host.
	 */
	private static function display_url( array $parts, string $host ): string {
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) . ':' : '';
		$port   = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? (string) $parts['path'] : '';

		return $scheme . '//' . $host . $port . $path;
	}

	/**
	 * Removes "?query" and "#fragment" from a relative URL.
	 *
	 * A query-only reference ("?page=2") becomes "?" so the row is not blank.
	 *
	 * @param string $url Relative URL.
	 */
	private static function strip_query_and_fragment( string $url ): string {
		$path = substr( $url, 0, strcspn( $url, '?#' ) );

		return '' === $path ? '?' : $path;
	}
}
