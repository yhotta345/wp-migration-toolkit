<?php
/**
 * Package installation and command registration.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The package is installed with "wp package install" (not --require) and registers its commands.
 */
final class PackageTest extends WpCliTestCase {

	public function test_package_is_installed_as_wp_cli_package(): void {
		$packages = self::wp_json( array( 'package', 'list', '--fields=name' ) );

		$this->assertContains( 'yhotta345/wp-migration-toolkit', array_column( $packages, 'name' ) );
	}

	/**
	 * Commands and a fragment of their help text.
	 *
	 * @return array<string, array{0: array<int, string>, 1: string}>
	 */
	public static function commands(): array {
		return array(
			'namespace'  => array( array( 'migration' ), 'wp migration <command>' ),
			'audit'      => array( array( 'migration', 'audit' ), 'posts_with_external_urls' ),
			'shortcodes' => array( array( 'migration', 'shortcodes', 'scan' ), '[--unregistered]' ),
			'blocks'     => array( array( 'migration', 'blocks', 'scan' ), '[--namespace=<namespace>]' ),
			'urls'       => array( array( 'migration', 'urls', 'scan' ), '[--domain=<host>]' ),
		);
	}

	/**
	 * Each command is registered and has help.
	 *
	 * @param array<int, string> $command  Command path.
	 * @param string             $fragment Expected help text.
	 */
	#[DataProvider( 'commands' )]
	public function test_command_is_registered_with_help( array $command, string $fragment ): void {
		$this->assertSame( 0, self::wp( array( 'cli', 'has-command', implode( ' ', $command ) ) )['exit'] );
		$this->assertStringContainsString( $fragment, self::wp_ok( array_merge( array( 'help' ), $command ) ) );
	}

	public function test_findings_do_not_change_the_exit_code(): void {
		// The fixtures contain unregistered blocks and shortcode candidates.
		$result = self::wp( array( 'migration', 'blocks', 'scan', '--unregistered', self::ids( 'blocks' ) ) );

		$this->assertSame( 0, $result['exit'] );
		$this->assertStringContainsString( 'legacy-theme/box', $result['stdout'] );
	}
}
