<?php
/**
 * Argument validation through the real CLI.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Invalid input ends with a specific message on STDERR, nothing on STDOUT and exit code 1.
 */
final class ValidationTest extends WpCliTestCase {

	/**
	 * Invalid invocations and an expected message fragment.
	 *
	 * @return array<string, array{0: array<int, string>, 1: string}>
	 */
	public static function invalid_invocations(): array {
		return array(
			'non-numeric post id'   => array( array( 'audit', '--post_id=abc' ), 'Invalid post ID "abc"' ),
			'zero batch size'       => array( array( 'audit', '--batch-size=0' ), 'Invalid batch size "0"' ),
			'too large batch size'  => array( array( 'audit', '--batch-size=1001' ), 'between 1 and 1000' ),
			'unsupported format'    => array( array( 'audit', '--format=xml' ), "'format'" ),
			'empty list item'       => array( array( 'audit', '--post_type=post,,page' ), 'empty item' ),
			'unknown post type'     => array( array( 'audit', '--post_type=nope' ), 'Invalid post type "nope"' ),
			'internal post type'    => array( array( 'audit', '--post_type=attachment' ), 'internal type' ),
			'trash status'          => array( array( 'audit', '--post_status=trash' ), '"trash" is not scanned' ),
			'unknown status'        => array( array( 'audit', '--post_status=bogus' ), 'Invalid post status "bogus"' ),
			'unknown option'        => array( array( 'audit', '--unknown=1' ), 'unknown --unknown parameter' ),
			'flag with value'       => array( array( 'audit', '--details=yes' ), 'does not take a value' ),
			'invalid tag'           => array( array( 'shortcodes', 'scan', '--tag=a b' ), 'Invalid shortcode tag' ),
			'invalid block name'    => array( array( 'blocks', 'scan', '--block=box' ), 'Invalid block name "box"' ),
			'invalid namespace'     => array( array( 'blocks', 'scan', '--namespace=Legacy_Theme' ), 'Invalid block namespace' ),
			'domain with scheme'    => array( array( 'urls', 'scan', '--domain=https://old.example.com' ), 'Invalid domain' ),
			'unsupported url type'  => array( array( 'urls', 'scan', '--type=script' ), "'type'" ),
			'command-specific flag' => array( array( 'audit', '--unregistered' ), 'unknown --unregistered parameter' ),
		);
	}

	/**
	 * Invalid input fails cleanly.
	 *
	 * @param array<int, string> $args     Arguments after "migration".
	 * @param string             $fragment Expected error fragment.
	 */
	#[DataProvider( 'invalid_invocations' )]
	public function test_invalid_input_fails_with_message( array $args, string $fragment ): void {
		$has_format = array() !== preg_grep( '/^--format=/', $args );
		$result     = self::wp( array_merge( array( 'migration' ), $args, $has_format ? array() : array( '--format=json' ) ) );

		$this->assertSame( 1, $result['exit'] );
		$this->assertSame( '', $result['stdout'] );
		$this->assertStringContainsString( $fragment, $result['stderr'] );
	}
}
