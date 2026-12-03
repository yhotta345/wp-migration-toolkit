<?php
/**
 * Gutenberg block detection.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Scanner;

use Closure;
use WP_Block_Type_Registry;

/**
 * Counts the block names stored in post_content.
 *
 * Uses WordPress' own parser (parse_blocks()), so block delimiters are read
 * exactly as the editor and renderer read them; short names such as
 * "wp:paragraph" come back as "core/paragraph". Blocks are never rendered and
 * core/block references (synced patterns) are counted without loading the
 * referenced pattern.
 *
 * "Registered" means registered on the server through WP_Block_Type_Registry
 * in the current request. Blocks registered only in JavaScript are reported
 * as unregistered; that limitation is documented.
 */
final class BlockScanner {

	/**
	 * Registration check, injectable for tests.
	 *
	 * @var Closure(string): bool
	 */
	private Closure $registration_check;

	/**
	 * Registration results per block name, so the registry is asked once per name.
	 *
	 * @var array<string, bool>
	 */
	private array $registered = array();

	/**
	 * Constructor.
	 *
	 * @param (callable(string): bool)|null $registration_check Defaults to WP_Block_Type_Registry.
	 */
	public function __construct( ?callable $registration_check = null ) {
		$this->registration_check = null !== $registration_check
			? Closure::fromCallable( $registration_check )
			: static fn( string $name ): bool => WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}

	/**
	 * Counts blocks, including blocks nested in innerBlocks at any depth.
	 *
	 * Freeform content (blockName null, i.e. classic HTML between or outside
	 * blocks) is not a block and is not counted.
	 *
	 * @param string $content Raw post_content.
	 * @return array<string, int> Occurrences per block name, sorted by name.
	 */
	public function scan( string $content ): array {
		if ( ! has_blocks( $content ) ) {
			return array();
		}

		$counts = array();
		$this->count_blocks( parse_blocks( $content ), $counts );
		ksort( $counts, SORT_STRING );

		return $counts;
	}

	/**
	 * Whether the block type is registered on the server.
	 *
	 * @param string $name Block name, e.g. "core/paragraph".
	 */
	public function is_registered( string $name ): bool {
		if ( ! isset( $this->registered[ $name ] ) ) {
			$this->registered[ $name ] = ( $this->registration_check )( $name );
		}

		return $this->registered[ $name ];
	}

	/**
	 * Namespace part of a block name ("core" for "core/paragraph").
	 *
	 * @param string $name Block name.
	 */
	public static function namespace_of( string $name ): string {
		$slash = strpos( $name, '/' );

		return false === $slash ? '' : substr( $name, 0, $slash );
	}

	/**
	 * Walks a parsed block list depth-first.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param array<string, int>               $counts Counts, updated in place.
	 */
	private function count_blocks( array $blocks, array &$counts ): void {
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? null;
			if ( is_string( $name ) && '' !== $name ) {
				$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->count_blocks( $block['innerBlocks'], $counts );
			}
		}
	}
}
