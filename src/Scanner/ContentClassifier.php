<?php
/**
 * Content format classification.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Scanner;

/**
 * Classifies post_content as empty, classic or block content.
 *
 * - empty:   nothing but whitespace.
 * - block:   contains at least one block delimiter (has_blocks()). Content
 *            mixing classic HTML and blocks is classified as block, because
 *            the editor opens it as block content.
 * - classic: anything else.
 */
final class ContentClassifier {

	public const EMPTY   = 'empty';
	public const CLASSIC = 'classic';
	public const BLOCK   = 'block';

	/**
	 * Returns one of the class constants.
	 *
	 * @param string $content Raw post_content.
	 */
	public static function classify( string $content ): string {
		if ( '' === trim( $content ) ) {
			return self::EMPTY;
		}

		return has_blocks( $content ) ? self::BLOCK : self::CLASSIC;
	}
}
