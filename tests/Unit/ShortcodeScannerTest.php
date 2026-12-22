<?php
/**
 * Tests for ShortcodeScanner.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Unit;

use MigrationToolkit\Scanner\ShortcodeScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Shortcode grammar handling, independent of what the site registers.
 */
final class ShortcodeScannerTest extends TestCase {

	/**
	 * Scanner where only "button" and "note" are registered.
	 */
	private function scanner(): ShortcodeScanner {
		return new ShortcodeScanner( static fn( string $tag ): bool => in_array( $tag, array( 'button', 'note' ), true ) );
	}

	public function test_counts_registered_and_unregistered_tags(): void {
		$scanner = $this->scanner();

		$this->assertSame(
			array(
				'button'     => 1,
				'old_slider' => 1,
			),
			$scanner->scan( '<p>[button] and [old_slider]</p>' )
		);
		$this->assertTrue( $scanner->is_registered( 'button' ) );
		$this->assertFalse( $scanner->is_registered( 'old_slider' ) );
	}

	public function test_attributes_with_quotes(): void {
		$content = '[old_button url="https://www.example.org/a" label=\'Buy "now"\' size=large]';

		$this->assertSame( array( 'old_button' => 1 ), $this->scanner()->scan( $content ) );
	}

	public function test_enclosing_shortcode_is_counted_once(): void {
		$this->assertSame( array( 'old_box' => 1 ), $this->scanner()->scan( '[old_box title="x"]Inner text[/old_box]' ) );
	}

	public function test_self_closing_forms(): void {
		$this->assertSame( array( 'old_icon' => 3 ), $this->scanner()->scan( '[old_icon/] [old_icon /] [old_icon name="a" /]' ) );
	}

	public function test_stray_closing_tag_is_not_counted(): void {
		$this->assertSame( array( 'old_box' => 1 ), $this->scanner()->scan( '[old_box]a[/old_box] [/old_box]' ) );
	}

	public function test_nested_shortcodes_with_different_tags(): void {
		$content = '[old_tabs][old_tab title="One"]First [button][/old_tab][old_tab title="Two"]Second[/old_tab][/old_tabs]';

		$this->assertSame(
			array(
				'button'   => 1,
				'old_tab'  => 2,
				'old_tabs' => 1,
			),
			$this->scanner()->scan( $content )
		);
	}

	public function test_same_tag_nesting_follows_wordpress_pairing(): void {
		// WordPress pairs the first [/box] with the outer [box]; the inner opener is found in the enclosed content.
		$this->assertSame( array( 'box' => 2 ), $this->scanner()->scan( '[box][box]x[/box][/box]' ) );
	}

	public function test_escaped_shortcodes_are_ignored(): void {
		$this->assertSame( array(), $this->scanner()->scan( '[[button]] and [[old_box]x[/old_box]]' ) );
	}

	/**
	 * Content where shortcodes are shown literally or not executed.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function ignored_regions(): array {
		return array(
			'pre element'       => array( '<pre>[old_box]x[/old_box]</pre>' ),
			'code element'      => array( '<p><code class="x">[button]</code></p>' ),
			'html comment'      => array( '<!-- [old_box] -->' ),
			'gutenberg code'    => array( "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>[old_box]</code></pre>\n<!-- /wp:code -->" ),
			'script element'    => array( '<script>var a = "[old_box]";</script>' ),
			'block json attrs'  => array( '<!-- wp:legacy/box {"text":"[old_box]"} /-->' ),
			'upper-case tags'   => array( '<PRE>[old_box]</PRE>' ),
			'markdown link'     => array( 'See [the docs](https://www.example.com/docs).' ),
			'markdown image'    => array( '![alt text](https://www.example.com/a.png)' ),
			'prose in brackets' => array( '[Note: this is not a shortcode]' ),
			'footnote number'   => array( 'Footnote [1] and [2].' ),
			'empty brackets'    => array( '[] [ ] [/]' ),
		);
	}

	/**
	 * Ignored regions and plain bracketed text yield nothing.
	 *
	 * @param string $content Content.
	 */
	#[DataProvider( 'ignored_regions' )]
	public function test_ignored_regions_and_plain_text( string $content ): void {
		$this->assertSame( array(), $this->scanner()->scan( $content ) );
	}

	public function test_registered_tag_followed_by_parenthesis_is_still_counted(): void {
		// WordPress would execute it, so it is not dismissed as a Markdown link.
		$this->assertSame( array( 'button' => 1 ), $this->scanner()->scan( '[button](note)' ) );
	}

	public function test_custom_element_does_not_hide_content_before_a_code_element(): void {
		$content = '<code-block></code-block>[old_box]<code class="example">[button]</code>';

		$this->assertSame( array( 'old_box' => 1 ), $this->scanner()->scan( $content ) );
	}

	public function test_text_outside_ignored_regions_is_still_scanned(): void {
		$this->assertSame( array( 'old_box' => 1 ), $this->scanner()->scan( '<code>[button]</code>[old_box]' ) );
	}

	public function test_empty_and_bracket_free_content(): void {
		$this->assertSame( array(), $this->scanner()->scan( '' ) );
		$this->assertSame( array(), $this->scanner()->scan( '<p>No shortcodes here.</p>' ) );
	}

	public function test_results_are_sorted_by_tag(): void {
		$this->assertSame( array( 'alpha', 'beta', 'gamma' ), array_keys( $this->scanner()->scan( '[gamma] [alpha] [beta]' ) ) );
	}

	public function test_registration_check_is_cached(): void {
		$calls   = 0;
		$scanner = new ShortcodeScanner(
			static function () use ( &$calls ): bool {
				++$calls;
				return false;
			}
		);

		$scanner->scan( '[old_a] [old_a] [old_a]' );
		$scanner->scan( '[old_a]' );

		$this->assertSame( 1, $calls );
	}

	public function test_uses_shortcode_exists_by_default(): void {
		// "caption" is registered by WordPress core.
		$this->assertTrue( ( new ShortcodeScanner() )->is_registered( 'caption' ) );
		$this->assertFalse( ( new ShortcodeScanner() )->is_registered( 'wmt_never_registered' ) );
	}

	public function test_tag_validation(): void {
		$this->assertTrue( ShortcodeScanner::is_valid_tag( 'old_button-2' ) );
		$this->assertFalse( ShortcodeScanner::is_valid_tag( '1button' ) );
		$this->assertFalse( ShortcodeScanner::is_valid_tag( 'a b' ) );
		$this->assertFalse( ShortcodeScanner::is_valid_tag( '' ) );
	}
}
