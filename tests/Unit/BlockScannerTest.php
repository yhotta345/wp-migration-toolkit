<?php
/**
 * Tests for BlockScanner and ContentClassifier.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Unit;

use MigrationToolkit\Scanner\BlockScanner;
use MigrationToolkit\Scanner\ContentClassifier;
use PHPUnit\Framework\TestCase;

/**
 * Block counting on top of parse_blocks().
 */
final class BlockScannerTest extends TestCase {

	/**
	 * Scanner where core blocks and "theme/registered" are registered.
	 */
	private function scanner(): BlockScanner {
		return new BlockScanner(
			static fn( string $name ): bool => str_starts_with( $name, 'core/' ) || 'theme/registered' === $name
		);
	}

	public function test_core_blocks_and_short_names(): void {
		$content = '<!-- wp:paragraph --><p>a</p><!-- /wp:paragraph --><!-- wp:heading --><h2>b</h2><!-- /wp:heading --><!-- wp:image --><figure><img src="a.jpg"/></figure><!-- /wp:image -->';

		$this->assertSame(
			array(
				'core/heading'   => 1,
				'core/image'     => 1,
				'core/paragraph' => 1,
			),
			$this->scanner()->scan( $content )
		);
	}

	public function test_custom_registered_and_unregistered_blocks(): void {
		$scanner = $this->scanner();
		$counts  = $scanner->scan( '<!-- wp:theme/registered /--><!-- wp:legacy-theme/box --><div>x</div><!-- /wp:legacy-theme/box -->' );

		$this->assertSame(
			array(
				'legacy-theme/box' => 1,
				'theme/registered' => 1,
			),
			$counts
		);
		$this->assertTrue( $scanner->is_registered( 'theme/registered' ) );
		$this->assertFalse( $scanner->is_registered( 'legacy-theme/box' ) );
	}

	public function test_nested_blocks_are_counted_recursively(): void {
		$content = <<<'HTML'
<!-- wp:group --><div class="wp-block-group">
<!-- wp:columns --><div class="wp-block-columns">
<!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>a</p><!-- /wp:paragraph --></div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column"><!-- wp:group --><div><!-- wp:legacy-theme/box /--></div><!-- /wp:group --></div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
HTML;

		$this->assertSame(
			array(
				'core/column'      => 2,
				'core/columns'     => 1,
				'core/group'       => 2,
				'core/paragraph'   => 1,
				'legacy-theme/box' => 1,
			),
			$this->scanner()->scan( $content )
		);
	}

	public function test_freeform_content_is_not_a_block(): void {
		$this->assertSame( array(), $this->scanner()->scan( '<p>Classic content</p>' ) );
		$this->assertSame(
			array( 'core/paragraph' => 1 ),
			$this->scanner()->scan( "<p>Classic part</p>\n<!-- wp:paragraph --><p>Block part</p><!-- /wp:paragraph -->" )
		);
	}

	public function test_empty_content(): void {
		$this->assertSame( array(), $this->scanner()->scan( '' ) );
	}

	public function test_reference_block_is_counted_but_not_expanded(): void {
		// Post 999999 does not exist: if the reference were expanded this would fail or return its blocks.
		$this->assertSame( array( 'core/block' => 1 ), $this->scanner()->scan( '<!-- wp:block {"ref":999999} /-->' ) );
	}

	public function test_namespace_of(): void {
		$this->assertSame( 'legacy-theme', BlockScanner::namespace_of( 'legacy-theme/box' ) );
		$this->assertSame( '', BlockScanner::namespace_of( 'invalid' ) );
	}

	public function test_registry_is_used_by_default(): void {
		$scanner = new BlockScanner();

		$this->assertTrue( $scanner->is_registered( 'core/paragraph' ) );
		$this->assertFalse( $scanner->is_registered( 'legacy-theme/never-registered' ) );
	}

	public function test_content_classification(): void {
		$this->assertSame( ContentClassifier::EMPTY, ContentClassifier::classify( '' ) );
		$this->assertSame( ContentClassifier::EMPTY, ContentClassifier::classify( " \n\t " ) );
		$this->assertSame( ContentClassifier::CLASSIC, ContentClassifier::classify( '<p>Classic</p>' ) );
		$this->assertSame( ContentClassifier::BLOCK, ContentClassifier::classify( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->' ) );
		$this->assertSame( ContentClassifier::BLOCK, ContentClassifier::classify( '<p>Mixed</p><!-- wp:legacy/box /-->' ) );
	}
}
