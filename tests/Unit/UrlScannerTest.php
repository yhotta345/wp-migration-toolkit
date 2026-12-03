<?php
/**
 * Tests for UrlScanner.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Unit;

use MigrationToolkit\Scanner\UrlReference;
use MigrationToolkit\Scanner\UrlScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * URL extraction, classification and redaction.
 */
final class UrlScannerTest extends TestCase {

	private const SITE_HOST = 'site.example.com';

	/**
	 * Scans content and returns plain arrays for easy comparison.
	 *
	 * @param string $content HTML.
	 * @return array<int, array<string, mixed>>
	 */
	private function scan( string $content ): array {
		return array_map(
			static fn( UrlReference $reference ): array => array(
				'url'       => $reference->display_url,
				'host'      => $reference->host,
				'internal'  => $reference->internal,
				'type'      => $reference->type,
				'attribute' => $reference->attribute,
			),
			( new UrlScanner( self::SITE_HOST ) )->scan( $content )
		);
	}

	public function test_extracts_all_supported_attributes(): void {
		$content = '<a href="https://a.example.org/1">x</a>'
			. '<img src="https://a.example.org/2.jpg" srcset="https://a.example.org/3.jpg 2x">'
			. '<iframe src="https://a.example.org/4"></iframe>'
			. '<video src="https://a.example.org/5.mp4" poster="https://a.example.org/6.jpg"><source src="https://a.example.org/7.webm" srcset="https://a.example.org/8.webm"></video>'
			. '<audio src="https://a.example.org/9.mp3"></audio>'
			// phpcs:ignore WordPress.WP.EnqueuedResources -- HTML fixture, not output.
			. '<link href="https://a.example.org/ignored.css"><script src="https://a.example.org/ignored.js"></script>';

		$pairs = array_map( static fn( array $r ): string => $r['type'] . ':' . $r['attribute'], $this->scan( $content ) );

		$this->assertSame(
			array( 'link:href', 'image:src', 'image:srcset', 'embed:src', 'media:src', 'image:poster', 'media:src', 'media:srcset', 'media:src' ),
			$pairs
		);
	}

	public function test_internal_and_external_hosts(): void {
		$references = $this->scan(
			'<a href="https://SITE.Example.com/a">1</a>'
			. '<a href="http://site.example.com:8080/b">2</a>'
			. '<a href="https://sub.site.example.com/c">3</a>'
			. '<a href="https://www.example.org/d">4</a>'
		);

		$this->assertSame(
			array(
				array( 'site.example.com', true ),
				array( 'site.example.com', true ),
				array( 'sub.site.example.com', false ),
				array( 'www.example.org', false ),
			),
			array_map( static fn( array $r ): array => array( $r['host'], $r['internal'] ), $references )
		);
	}

	public function test_relative_urls_are_internal_and_not_resolved(): void {
		$references = $this->scan( '<a href="/about/?x=1">1</a><a href="images/a.jpg">2</a><a href="../up/">3</a><a href="?page=2">4</a>' );

		$this->assertSame( array( '/about/', 'images/a.jpg', '../up/', '?' ), array_column( $references, 'url' ) );
		$this->assertSame( array( self::SITE_HOST ), array_values( array_unique( array_column( $references, 'host' ) ) ) );
		$this->assertSame( array( true ), array_values( array_unique( array_column( $references, 'internal' ) ) ) );
	}

	public function test_protocol_relative_url(): void {
		$this->assertSame(
			array(
				array(
					'url'       => '//cdn.example.net/lib/a.js',
					'host'      => 'cdn.example.net',
					'internal'  => false,
					'type'      => 'link',
					'attribute' => 'href',
				),
			),
			$this->scan( '<a href="//CDN.example.net/lib/a.js">x</a>' )
		);
	}

	public function test_srcset_with_multiple_candidates(): void {
		$content = '<img srcset="https://a.example.org/1.jpg 300w, https://a.example.org/2.jpg 600w,https://b.example.org/w_100,h_50/3.jpg 2x">';

		$this->assertSame(
			array( 'https://a.example.org/1.jpg', 'https://a.example.org/2.jpg', 'https://b.example.org/w_100,h_50/3.jpg' ),
			array_column( $this->scan( $content ), 'url' )
		);
	}

	/**
	 * Srcset parsing cases.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function srcsets(): array {
		return array(
			'single without descriptor' => array( 'a.jpg', array( 'a.jpg' ) ),
			'descriptors'               => array( 'a.jpg 1x, b.jpg 2x', array( 'a.jpg', 'b.jpg' ) ),
			'no spaces after comma'     => array( 'a.jpg 1x,b.jpg 2x', array( 'a.jpg', 'b.jpg' ) ),
			'trailing comma on url'     => array( 'a.jpg, b.jpg 2x', array( 'a.jpg', 'b.jpg' ) ),
			// Per the HTML standard a URL runs until whitespace, so this is one URL.
			'comma without whitespace'  => array( 'a.jpg,b.jpg 2x', array( 'a.jpg,b.jpg' ) ),
			'comma inside url'          => array( '/w_1,h_2/a.jpg 1x', array( '/w_1,h_2/a.jpg' ) ),
			'whitespace and newlines'   => array( "  a.jpg 1x ,\n b.jpg 2x  ", array( 'a.jpg', 'b.jpg' ) ),
			'empty'                     => array( '', array() ),
			'only commas'               => array( ' , , ', array() ),
		);
	}

	/**
	 * Splits srcset candidates per the HTML standard.
	 *
	 * @param string             $srcset   Attribute value.
	 * @param array<int, string> $expected URLs.
	 */
	#[DataProvider( 'srcsets' )]
	public function test_parse_srcset( string $srcset, array $expected ): void {
		$this->assertSame( $expected, UrlScanner::parse_srcset( $srcset ) );
	}

	public function test_excluded_schemes_and_empty_values(): void {
		$content = '<a href="mailto:a@example.com">1</a><a href="tel:+15550100">2</a><a href="javascript:void(0)">3</a>'
			. '<a href=" JavaScript:alert(1)">4</a><img src="data:image/png;base64,AAAA"><img src="blob:https://site.example.com/x">'
			. '<a href="#top">5</a><a href="">6</a><a href="   ">7</a><a href>8</a><a>9</a><a href="ftp://files.example.com/a">10</a>';

		$this->assertSame( array(), $this->scan( $content ) );
	}

	public function test_malformed_urls_are_ignored(): void {
		$this->assertSame( array(), $this->scan( '<a href="http://">1</a><a href="https:///path">2</a><a href="http://exa mple.com/">3</a>' ) );
	}

	public function test_malformed_html(): void {
		$references = $this->scan( '<p><a href="https://ok.example.org/">ok</a> <img src="https://ok.example.org/i.jpg" <a href="https://broken.example.com/x"' );

		$this->assertSame( array( 'ok.example.org' ), array_values( array_unique( array_column( $references, 'host' ) ) ) );
	}

	public function test_comments_and_block_json_are_not_scanned(): void {
		$content = '<!-- <a href="https://comment.example.com/">x</a> --><!-- wp:legacy/box {"url":"https://json.example.com/"} /-->';

		$this->assertSame( array(), $this->scan( $content ) );
	}

	public function test_html_entities_are_decoded(): void {
		$references = $this->scan( '<a href="https://exam&#112;le.org/a?x=1&amp;y=2">x</a><a href="https&#58;//entity.example.org/">y</a>' );

		$this->assertSame( array( 'example.org', 'entity.example.org' ), array_column( $references, 'host' ) );
		$this->assertSame( 'https://example.org/a', $references[0]['url'] );
	}

	public function test_credentials_query_and_fragment_are_removed_from_display(): void {
		$references = $this->scan(
			'<a href="https://user:p%40ss@private.example.net:8443/path/?token=abc123&sig=xyz#frag">x</a>'
			. '<a href="//admin:secret@cdn.example.net/a.js?key=1">y</a>'
			. '<a href="/internal/?session=abc#top">z</a>'
		);

		$this->assertSame(
			array( 'https://private.example.net:8443/path/', '//cdn.example.net/a.js', '/internal/' ),
			array_column( $references, 'url' )
		);

		$serialized = wp_json_encode( $references );
		foreach ( array( 'user', 'p%40ss', 'token', 'abc123', 'sig', 'frag', 'admin', 'secret', 'key=', 'session' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, (string) $serialized );
		}
	}

	public function test_backslash_prefixed_urls_are_protocol_relative(): void {
		$references = $this->scan( '<a href="\\\\user:secret@evil.example.com/p?t=1">x</a><a href="/\\admin:pw@other.example.com/">y</a>' );

		$this->assertSame( array( '//evil.example.com/p', '//other.example.com/' ), array_column( $references, 'url' ) );
		$this->assertSame( array( false, false ), array_column( $references, 'internal' ) );
		$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $references ) );
		$this->assertStringNotContainsString( 'pw@', (string) wp_json_encode( $references ) );
	}

	public function test_host_is_kept_when_display_is_redacted(): void {
		// Classification uses the full URL; only the display value is shortened.
		$references = $this->scan( '<a href="https://user:pw@old.example.com/?a=1">x</a>' );

		$this->assertSame( 'old.example.com', $references[0]['host'] );
		$this->assertFalse( $references[0]['internal'] );
	}

	public function test_empty_and_tagless_content(): void {
		$this->assertSame( array(), $this->scan( '' ) );
		$this->assertSame( array(), $this->scan( 'https://plain-text.example.com/ is not an attribute' ) );
	}

	public function test_normalize_host(): void {
		$this->assertSame( 'old.example.com', UrlScanner::normalize_host( 'OLD.Example.COM.' ) );
	}
}
