<?php
/**
 * The "wp migration" namespace.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Commands;

use WP_CLI\Dispatcher\CommandNamespace;

/**
 * Audits WordPress content before a theme change, plugin removal or site migration.
 *
 * All commands are read-only: they read raw post_content from the database
 * and never update posts, options or files, execute shortcodes, render blocks
 * or send HTTP requests.
 *
 * ## EXAMPLES
 *
 *     # Overview of the published content
 *     $ wp migration audit
 *
 *     # Shortcodes that are no longer registered
 *     $ wp migration shortcodes scan --unregistered
 *
 *     # Blocks that are no longer registered on the server
 *     $ wp migration blocks scan --unregistered
 *
 *     # References to an old domain
 *     $ wp migration urls scan --domain=old.example.com --details
 */
final class MigrationNamespace extends CommandNamespace {
}
