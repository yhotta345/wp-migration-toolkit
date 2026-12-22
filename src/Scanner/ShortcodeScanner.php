<?php
/**
 * Shortcode detection.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Scanner;

use Closure;
use RuntimeException;

/**
 * Counts shortcodes in post_content without executing them.
 *
 * WordPress' get_shortcode_regex() only matches the tags it is given, and by
 * default it is given the registered tags, which would hide exactly the leftovers a
 * migration audit is looking for. So the scan runs in two steps:
 *
 * 1. Collect candidate tag names with a loose pattern.
 * 2. Match the content with get_shortcode_regex( $candidates ), i.e. with the
 *    same grammar WordPress uses, so attributes (including quoted "]"),
 *    enclosing vs self-closing forms and escaped [[tag]] are handled the way
 *    do_shortcode() would handle them. An enclosing shortcode is one match,
 *    so its closing tag is never counted separately.
 *
 * Contents of enclosing shortcodes are scanned recursively, which finds
 * nesting of different tags. Nesting the same tag inside itself is not
 * supported by WordPress either ([a][a][/a][/a] pairs the inner closer with
 * the outer opener); this scanner reports what WordPress would see.
 *
 * Unregistered matches are only "candidates": plain text in square brackets
 * can look exactly like a shortcode. Two heuristics drop obvious non-shortcodes
 * when the tag is not registered: Markdown links ("[text](url)") and text
 * where the tag name is not followed by whitespace, "/" or "]" ("[Note: x]").
 */
final class ShortcodeScanner {

	/**
	 * Loose candidate pattern: "[" or "[[", then a name made of letters,
	 * digits, "_" and "-", starting with a letter. Names starting with a digit
	 * are skipped on purpose: "[1]" is far more often a footnote.
	 */
	private const CANDIDATE_PATTERN = '/\[\[?([A-Za-z][A-Za-z0-9_-]*)(?![A-Za-z0-9_-])/';

	/**
	 * Regions where shortcodes are not executed or are shown as literal text:
	 * HTML comments (which also hides block delimiter JSON), and pre, code,
	 * script, style, textarea elements. Gutenberg code and preformatted blocks
	 * save their text inside pre/code, so they are covered too. Unclosed
	 * elements are left in place (best effort).
	 */
	private const IGNORED_REGION_PATTERNS = array(
		'/<!--.*?-->/s',
		'#<(pre|code|script|style|textarea)(?=[\s/>])[^>]*>.*?</\1\s*>#is',
	);

	/**
	 * Protects against pathological nesting.
	 */
	private const MAX_DEPTH = 20;

	/**
	 * Registration check, injectable for tests.
	 *
	 * @var Closure(string): bool
	 */
	private Closure $registration_check;

	/**
	 * Registration results per tag.
	 *
	 * @var array<string, bool>
	 */
	private array $registered = array();

	/**
	 * Constructor.
	 *
	 * @param (callable(string): bool)|null $registration_check Defaults to shortcode_exists().
	 */
	public function __construct( ?callable $registration_check = null ) {
		$this->registration_check = Closure::fromCallable( $registration_check ?? 'shortcode_exists' );
	}

	/**
	 * Counts shortcode occurrences by tag.
	 *
	 * @param string $content Raw post_content.
	 * @return array<string, int> Occurrences per tag, sorted by tag.
	 * @throws RuntimeException When PCRE fails (e.g. backtrack limit on huge content).
	 */
	public function scan( string $content ): array {
		if ( ! str_contains( $content, '[' ) ) {
			return array();
		}

		$counts = array();
		$this->collect( self::strip_ignored_regions( $content ), $counts, 0 );
		ksort( $counts, SORT_STRING );

		return $counts;
	}

	/**
	 * Whether the shortcode tag is registered in the current WordPress request.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public function is_registered( string $tag ): bool {
		if ( ! isset( $this->registered[ $tag ] ) ) {
			$this->registered[ $tag ] = (bool) ( $this->registration_check )( $tag );
		}

		return $this->registered[ $tag ];
	}

	/**
	 * Whether a string can be a shortcode tag as matched by this scanner.
	 *
	 * @param string $tag Tag name.
	 */
	public static function is_valid_tag( string $tag ): bool {
		return 1 === preg_match( '/^[A-Za-z][A-Za-z0-9_-]*$/', $tag );
	}

	/**
	 * Blanks out regions whose shortcodes are not executed.
	 *
	 * Regions are replaced with a space rather than removed so text on either
	 * side does not merge into a new match.
	 *
	 * @param string $content Content.
	 * @throws RuntimeException When PCRE fails.
	 */
	private static function strip_ignored_regions( string $content ): string {
		$result = preg_replace( self::IGNORED_REGION_PATTERNS, ' ', $content );
		if ( null === $result ) {
			throw new RuntimeException( 'Shortcode scan failed while skipping code regions: ' . preg_last_error_msg() );
		}

		return $result;
	}

	/**
	 * Counts shortcodes in $text and, recursively, in enclosed content.
	 *
	 * @param string             $text   Text to scan.
	 * @param array<string, int> $counts Counts, updated in place.
	 * @param int                $depth  Recursion depth.
	 * @throws RuntimeException When PCRE fails.
	 */
	private function collect( string $text, array &$counts, int $depth ): void {
		if ( $depth > self::MAX_DEPTH || ! str_contains( $text, '[' ) ) {
			return;
		}

		if ( ! preg_match_all( self::CANDIDATE_PATTERN, $text, $candidates ) ) {
			return;
		}

		$pattern = '/' . get_shortcode_regex( array_values( array_unique( $candidates[1] ) ) ) . '/';
		$found   = preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $found ) {
			throw new RuntimeException( 'Shortcode scan failed: ' . preg_last_error_msg() );
		}

		foreach ( $matches as $match ) {
			// Groups (see get_shortcode_regex()): 1 extra "[", 2 tag, 3 attributes, 5 enclosed content, 6 extra "]".
			$opening = $match[1][0];
			$tag     = $match[2][0];
			$atts    = $match[3][0];
			$inner   = $match[5][0] ?? '';
			$closing = $match[6][0] ?? '';

			// [[tag]] is the documented way to print a shortcode literally.
			if ( '[' === $opening && ']' === $closing ) {
				continue;
			}

			if ( ! $this->is_registered( $tag ) && self::looks_like_plain_text( $text, $match[0], $atts ) ) {
				continue;
			}

			$counts[ $tag ] = ( $counts[ $tag ] ?? 0 ) + 1;

			if ( '' !== $inner ) {
				$this->collect( $inner, $counts, $depth + 1 );
			}
		}
	}

	/**
	 * Heuristics for bracketed text that is not a shortcode.
	 *
	 * @param string                   $text  Scanned text.
	 * @param array{0: string, 1: int} $whole Full match and its byte offset.
	 * @param string                   $atts  Attribute part of the match.
	 */
	private static function looks_like_plain_text( string $text, array $whole, string $atts ): bool {
		// Shortcode attributes are separated from the tag by whitespace: "[Note: see below]" is prose.
		if ( '' !== $atts && ! ctype_space( $atts[0] ) ) {
			return true;
		}

		// Markdown link or image: "[label](https://...)".
		$after = $whole[1] + strlen( $whole[0] );

		return isset( $text[ $after ] ) && '(' === $text[ $after ];
	}
}
