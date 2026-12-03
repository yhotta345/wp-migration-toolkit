<?php
/**
 * The audit command and output formats.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Integration;

/**
 * Summary metrics, per-post details, batching and output encoding.
 */
final class AuditCommandTest extends WpCliTestCase {

	/**
	 * Arguments selecting every scannable small fixture.
	 *
	 * @return array<int, string>
	 */
	private static function all_fixtures(): array {
		return array(
			'--post_type=post,page,wmt_case_study',
			'--post_status=publish,draft,private',
			self::ids( 'shortcodes', 'blocks', 'urls', 'mixed-draft', 'classic-private', 'empty', 'whitespace', 'case-study', 'formula-title' ),
		);
	}

	public function test_summary_metrics(): void {
		$rows = self::wp_json( array_merge( array( 'migration', 'audit' ), self::all_fixtures() ) );

		$this->assertSame(
			array(
				'total_posts'                    => 9,
				'empty_content_posts'            => 2,
				'classic_only_posts'             => 4,
				'block_content_posts'            => 3,
				'posts_with_shortcodes'          => 5,
				'posts_with_unregistered_shortcode_candidates' => 4,
				'posts_with_unregistered_blocks' => 1,
				'posts_with_external_urls'       => 4,
			),
			array_column( $rows, 'value', 'metric' )
		);
	}

	public function test_details_per_post(): void {
		$rows = self::wp_json( array_merge( array( 'migration', 'audit', '--details' ), self::all_fixtures() ) );
		$ids  = array_column( $rows, 'post_id' );

		$this->assertCount( 9, $rows );
		$sorted = $ids;
		sort( $sorted );
		$this->assertSame( $sorted, $ids, 'Rows are ordered by post ID.' );

		$by_id = array_column( $rows, null, 'post_id' );
		$this->assertSame(
			array(
				'post_id'                            => self::fixture_id( 'mixed-draft' ),
				'post_type'                          => 'post',
				'post_title'                         => 'Fixture: mixed classic and block content',
				'post_status'                        => 'draft',
				'content_format'                     => 'block',
				'shortcode_occurrences'              => 1,
				'unregistered_shortcode_occurrences' => 1,
				'block_occurrences'                  => 2,
				'unregistered_block_occurrences'     => 0,
				'url_occurrences'                    => 0,
				'external_url_occurrences'           => 0,
			),
			$by_id[ self::fixture_id( 'mixed-draft' ) ]
		);
		$this->assertSame( 18, $by_id[ self::fixture_id( 'urls' ) ]['url_occurrences'] );
		$this->assertSame( 15, $by_id[ self::fixture_id( 'urls' ) ]['external_url_occurrences'] );
	}

	public function test_batch_size_does_not_change_results(): void {
		$default = self::wp_ok( array( 'migration', 'audit', '--details', '--format=json', '--post_status=publish,draft,private' ) );

		foreach ( array( '1', '2', '7', '1000' ) as $batch_size ) {
			$this->assertSame(
				$default,
				self::wp_ok( array( 'migration', 'audit', '--details', '--format=json', '--post_status=publish,draft,private', '--batch-size=' . $batch_size ) ),
				"Batch size {$batch_size}"
			);
		}
	}

	public function test_post_status_filter(): void {
		$rows = self::wp_json( array( 'migration', 'audit', '--details', '--post_status=draft', self::ids( 'mixed-draft', 'shortcodes' ) ) );

		$this->assertSame( array( self::fixture_id( 'mixed-draft' ) ), array_column( $rows, 'post_id' ) );
	}

	public function test_json_types(): void {
		$rows = self::wp_json( array( 'migration', 'shortcodes', 'scan', self::ids( 'shortcodes' ) ) );

		$this->assertIsInt( $rows[0]['posts'] );
		$this->assertIsInt( $rows[0]['occurrences'] );
		$this->assertIsBool( $rows[0]['registered'] );
	}

	public function test_csv_output_and_formula_neutralization(): void {
		$args = array( 'migration', 'shortcodes', 'scan', '--tag=old_button', '--details', self::ids( 'formula-title' ) );

		$csv   = self::wp_ok( array_merge( $args, array( '--format=csv' ) ) );
		$lines = array_map(
			static fn( string $line ): array => str_getcsv( $line, ',', '"', '' ),
			array_filter( explode( "\n", $csv ) )
		);
		$this->assertSame( array( 'post_id', 'post_type', 'post_title', 'post_status', 'tag', 'occurrences', 'registered' ), $lines[0] );
		$this->assertSame( '\'=HYPERLINK("https://attacker.example.com","click")', $lines[1][2] );
		$this->assertSame( 'false', $lines[1][6] );

		$json = self::wp_json( $args );
		$this->assertSame( '=HYPERLINK("https://attacker.example.com","click")', $json[0]['post_title'], 'JSON keeps the original value.' );
	}

	public function test_empty_results_in_every_format(): void {
		$args = array( 'migration', 'shortcodes', 'scan', '--tag=wmt_does_not_exist' );

		$this->assertSame( '[]', trim( self::wp_ok( array_merge( $args, array( '--format=json' ) ) ) ) );
		$this->assertSame( 'tag,posts,occurrences,registered', trim( self::wp_ok( array_merge( $args, array( '--format=csv' ) ) ) ) );
		$this->assertStringContainsString( 'occurrences', self::wp_ok( array_merge( $args, array( '--format=table' ) ) ) );

		$details = array( 'migration', 'urls', 'scan', '--details', '--domain=nothing.example.com' );
		$this->assertSame( '[]', trim( self::wp_ok( array_merge( $details, array( '--format=json' ) ) ) ) );
		$this->assertSame(
			'post_id,post_type,post_title,post_status,url,host,type,attribute,occurrences,internal',
			trim( self::wp_ok( array_merge( $details, array( '--format=csv' ) ) ) )
		);
	}

	public function test_stdout_contains_only_the_report(): void {
		foreach ( array( 'audit', 'shortcodes scan', 'blocks scan', 'urls scan' ) as $command ) {
			$result = self::wp( array_merge( array( 'migration' ), explode( ' ', $command ), array( '--format=json' ) ) );

			$this->assertSame( 0, $result['exit'], $command );
			$this->assertIsArray( json_decode( $result['stdout'], true ), "{$command}: STDOUT is valid JSON" );
			$this->assertSame( '', $result['stderr'], "{$command}: nothing on STDERR" );
		}
	}
}
