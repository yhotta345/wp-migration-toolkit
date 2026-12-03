<?php
/**
 * Shortcode, block and URL scans against the fixture set.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

/**
 * Exact counts for the fixtures in tests/Fixtures/small-posts.php.
 */
final class ScanCommandsTest extends WpCliTestCase {

	private const ALL_STATUSES = '--post_status=publish,draft,private';

	public function test_shortcode_summary_counts_posts_and_occurrences(): void {
		$rows = self::wp_json(
			array( 'migration', 'shortcodes', 'scan', self::ALL_STATUSES, self::ids( 'shortcodes', 'mixed-draft', 'classic-private', 'case-study', 'formula-title' ) )
		);

		$this->assertSame(
			array(
				array( 'old_button', 3, 3, false ),
				array( 'old_tab', 1, 2, false ),
				array( 'legacy_notice', 1, 1, false ),
				array( 'old_gallery', 1, 1, false ),
				array( 'old_tabs', 1, 1, false ),
				array( 'wmt_button', 1, 1, true ),
				array( 'wmt_note', 1, 1, true ),
			),
			array_map( static fn( array $r ): array => array( $r['tag'], $r['posts'], $r['occurrences'], $r['registered'] ), $rows )
		);
	}

	public function test_shortcode_filters_and_details(): void {
		$unregistered = self::wp_json( array( 'migration', 'shortcodes', 'scan', '--unregistered', self::ids( 'shortcodes' ) ) );
		$this->assertSame( array( 'old_tab', 'old_button', 'old_gallery', 'old_tabs' ), array_column( $unregistered, 'tag' ) );

		$details = self::wp_json(
			array( 'migration', 'shortcodes', 'scan', '--tag=old_button', '--details', self::ALL_STATUSES, self::ids( 'shortcodes', 'mixed-draft', 'formula-title' ) )
		);
		$this->assertSame(
			array( self::fixture_id( 'shortcodes' ), self::fixture_id( 'mixed-draft' ), self::fixture_id( 'formula-title' ) ),
			array_column( $details, 'post_id' )
		);
		$this->assertSame(
			array( 'post_id', 'post_type', 'post_title', 'post_status', 'tag', 'occurrences', 'registered' ),
			array_keys( $details[0] )
		);
		$this->assertSame( 'draft', $details[1]['post_status'] );
	}

	public function test_post_type_filter_includes_explicit_non_public_type(): void {
		$default = self::wp_json( array( 'migration', 'shortcodes', 'scan', self::ids( 'internal-type' ) ) );
		$this->assertSame( array(), $default, 'Non-public post types are not scanned by default.' );

		$explicit = self::wp_json( array( 'migration', 'shortcodes', 'scan', '--post_type=wmt_internal' ) );
		$this->assertSame( array( 'old_button' ), array_column( $explicit, 'tag' ) );
	}

	public function test_custom_post_type_filter(): void {
		$rows = self::wp_json( array( 'migration', 'blocks', 'scan', '--post_type=wmt_case_study' ) );

		$this->assertSame( array( 'core/paragraph', 'wmt-demo/notice' ), array_column( $rows, 'block' ) );
	}

	public function test_block_summary_with_nesting(): void {
		$rows = self::wp_json( array( 'migration', 'blocks', 'scan', self::ids( 'blocks' ) ) );

		$this->assertSame(
			array(
				array( 'core/column', 'core', 2, true ),
				array( 'core/paragraph', 'core', 2, true ),
				array( 'legacy-theme/box', 'legacy-theme', 2, false ),
				array( 'core/block', 'core', 1, true ),
				array( 'core/columns', 'core', 1, true ),
				array( 'core/group', 'core', 1, true ),
				array( 'core/heading', 'core', 1, true ),
				array( 'core/image', 'core', 1, true ),
				array( 'wmt-demo/notice', 'wmt-demo', 1, true ),
			),
			array_map( static fn( array $r ): array => array( $r['block'], $r['namespace'], $r['occurrences'], $r['registered'] ), $rows )
		);
	}

	public function test_block_filters(): void {
		$ids = self::ids( 'blocks', 'case-study' );

		$this->assertSame( array( 'legacy-theme/box' ), array_column( self::wp_json( array( 'migration', 'blocks', 'scan', '--unregistered', $ids ) ), 'block' ) );
		$this->assertSame( array( 'wmt-demo/notice' ), array_column( self::wp_json( array( 'migration', 'blocks', 'scan', '--namespace=wmt-demo', $ids ) ), 'block' ) );

		$block = self::wp_json( array( 'migration', 'blocks', 'scan', '--block=wmt-demo/notice', $ids ) );
		$this->assertSame( 2, $block[0]['posts'] );

		$details = self::wp_json( array( 'migration', 'blocks', 'scan', '--unregistered', '--details', $ids ) );
		$this->assertCount( 1, $details );
		$this->assertSame( self::fixture_id( 'blocks' ), $details[0]['post_id'] );
		$this->assertSame( 2, $details[0]['occurrences'] );
	}

	public function test_url_summary_by_host(): void {
		$rows = self::wp_json( array( 'migration', 'urls', 'scan', self::ids( 'urls' ) ) );

		$this->assertSame(
			array(
				array( 'old.example.com', 6, false ),
				array( self::site_host(), 3, true ),
				array( 'media.example.net', 2, false ),
				array( 'www.example.org', 2, false ),
				array( 'cdn.example.net', 1, false ),
				array( 'private.example.net', 1, false ),
				array( 'res.example.net', 1, false ),
				array( 'sub.old.example.com', 1, false ),
				array( 'video.example.com', 1, false ),
			),
			array_map( static fn( array $r ): array => array( $r['host'], $r['occurrences'], $r['internal'] ), $rows )
		);
	}

	public function test_url_filters(): void {
		$ids = self::ids( 'urls', 'blocks' );

		$domain = self::wp_json( array( 'migration', 'urls', 'scan', '--domain=OLD.Example.com', $ids ) );
		$this->assertSame( array( array( 'old.example.com', 2, 7 ) ), array_map( static fn( array $r ): array => array( $r['host'], $r['posts'], $r['occurrences'] ), $domain ) );

		$external = self::wp_json( array( 'migration', 'urls', 'scan', '--external', $ids ) );
		$this->assertNotContains( self::site_host(), array_column( $external, 'host' ) );
		$this->assertSame( array( false ), array_values( array_unique( array_column( $external, 'internal' ) ) ) );

		$images = self::wp_json( array( 'migration', 'urls', 'scan', '--type=image', self::ids( 'urls' ) ) );
		$this->assertSame( array( array( 'old.example.com', 4 ), array( 'res.example.net', 1 ) ), array_map( static fn( array $r ): array => array( $r['host'], $r['occurrences'] ), $images ) );
	}

	public function test_url_details_redact_sensitive_parts_without_changing_counts(): void {
		$details = self::wp_json( array( 'migration', 'urls', 'scan', '--details', self::ids( 'urls' ) ) );
		$summary = self::wp_json( array( 'migration', 'urls', 'scan', self::ids( 'urls' ) ) );

		$this->assertSame( array_sum( array_column( $summary, 'occurrences' ) ), array_sum( array_column( $details, 'occurrences' ) ) );

		$output = (string) wp_json_encode( $details );
		foreach ( array( 'secret-password', 'user:', 'token', 'abc123', 'utm_source', '#frag', '#top', 'a=1' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $output );
		}
		$this->assertContains( 'https://private.example.net/path', array_column( $details, 'url' ) );
		$this->assertContains( 'https://old.example.com:8443/port/', array_column( $details, 'url' ) );
	}

	public function test_unmatched_post_ids_are_reported_on_stderr(): void {
		$result = self::wp( array( 'migration', 'audit', '--format=json', self::ids( 'trashed', 'shortcodes' ) ) );

		$this->assertSame( 0, $result['exit'] );
		$this->assertIsArray( json_decode( $result['stdout'], true ), 'STDOUT must stay valid JSON.' );
		$this->assertStringContainsString( (string) self::fixture_id( 'trashed' ), $result['stderr'] );
	}
}
