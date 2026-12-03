<?php
/**
 * Command registration.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit;

use MigrationToolkit\Commands\AuditCommand;
use MigrationToolkit\Commands\BlockCommand;
use MigrationToolkit\Commands\MigrationNamespace;
use MigrationToolkit\Commands\ShortcodeCommand;
use MigrationToolkit\Commands\UrlCommand;
use WP_CLI;

/**
 * Registers the "wp migration" command tree with WP-CLI.
 */
final class MigrationToolkit {

	public const VERSION = '0.1.0';

	public const MIN_WP_CLI_VERSION = '2.11.0';

	public const MIN_WP_VERSION = '6.6';

	public const COMMAND_NAMESPACE = 'migration';

	/**
	 * Guards against a second registration when the package is loaded twice
	 * (for example installed as a package and also loaded with --require).
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Adds the commands, unless the runtime is too old or the namespace is taken.
	 *
	 * WP-CLI would silently merge our subcommands into an existing "migration"
	 * command registered by another package, so an existing registration is
	 * reported instead of being overridden.
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		if ( ! defined( 'WP_CLI_VERSION' ) || version_compare( WP_CLI_VERSION, self::MIN_WP_CLI_VERSION, '<' ) ) {
			WP_CLI::warning(
				sprintf(
					'WP Migration Toolkit requires WP-CLI %s or later. The "wp %s" commands are not available.',
					self::MIN_WP_CLI_VERSION,
					self::COMMAND_NAMESPACE
				)
			);
			return;
		}

		$path = array( self::COMMAND_NAMESPACE );
		if ( WP_CLI::get_root_command()->find_subcommand( $path ) ) {
			WP_CLI::warning(
				sprintf(
					'A "wp %s" command is already registered by another package. WP Migration Toolkit did not register its commands to avoid overriding it.',
					self::COMMAND_NAMESPACE
				)
			);
			return;
		}

		WP_CLI::add_command( self::COMMAND_NAMESPACE, MigrationNamespace::class );
		WP_CLI::add_command( self::COMMAND_NAMESPACE . ' audit', AuditCommand::class );
		WP_CLI::add_command( self::COMMAND_NAMESPACE . ' shortcodes', ShortcodeCommand::class );
		WP_CLI::add_command( self::COMMAND_NAMESPACE . ' blocks', BlockCommand::class );
		WP_CLI::add_command( self::COMMAND_NAMESPACE . ' urls', UrlCommand::class );

		self::$registered = true;
	}

	/**
	 * Stops before scanning when WordPress lacks the APIs the scanners rely on
	 * (for example WP_HTML_Tag_Processor behaviour), rather than reporting
	 * misleading results. Called by each command once WordPress is loaded.
	 */
	public static function assert_wordpress_version(): void {
		$wp_version = (string) get_bloginfo( 'version' );
		if ( version_compare( $wp_version, self::MIN_WP_VERSION, '<' ) ) {
			WP_CLI::error(
				sprintf( 'WP Migration Toolkit requires WordPress %s or later (found %s).', self::MIN_WP_VERSION, $wp_version )
			);
		}
	}
}
