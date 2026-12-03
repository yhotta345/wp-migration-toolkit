<?php
/**
 * Tests for the support layer.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Tests\Unit;

use InvalidArgumentException;
use MigrationToolkit\Repository\PostRecord;
use MigrationToolkit\Support\ResultFormatter;
use MigrationToolkit\Support\ScanOptions;
use MigrationToolkit\Support\ScanRunner;
use MigrationToolkit\Support\Tally;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Option parsing, aggregation and output encoding.
 */
final class SupportTest extends TestCase {

	public function test_tally_separates_posts_from_occurrences(): void {
		$tally = new Tally();
		$tally->add( 'old_button', array( 'occurrences' => 3 ) );
		$tally->add( 'old_button', array( 'occurrences' => 2 ) );
		$tally->add( 'gallery', array( 'occurrences' => 1 ) );

		$this->assertSame(
			array(
				array(
					'posts'       => 2,
					'occurrences' => 5,
				),
				array(
					'posts'       => 1,
					'occurrences' => 1,
				),
			),
			$tally->rows()
		);
	}

	public function test_tally_orders_by_occurrences_then_key(): void {
		$tally = new Tally();
		foreach ( array(
			'b'  => 1,
			'c'  => 5,
			'a'  => 1,
			'10' => 1,
		) as $key => $occurrences ) {
			$tally->add(
				(string) $key,
				array(
					'key'         => (string) $key,
					'occurrences' => $occurrences,
				)
			);
		}

		$this->assertSame( array( 'c', '10', 'a', 'b' ), array_column( $tally->rows(), 'key' ) );
	}

	public function test_scan_failures_name_the_post(): void {
		$post = new PostRecord( 42, 'post', 'publish', 'Title', 'content' );

		$this->assertSame( 'ok', ScanRunner::inspect( $post, static fn(): string => 'ok' ) );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Post 42 could not be scanned: Backtrack limit exhausted' );
		ScanRunner::inspect(
			$post,
			static function (): void {
				throw new RuntimeException( 'Backtrack limit exhausted' );
			}
		);
	}

	public function test_encode_row_per_format(): void {
		$row = array(
			'post_title'  => '=SUM(1,2)',
			'occurrences' => 2,
			'registered'  => false,
		);

		$this->assertSame( $row, ResultFormatter::encode_row( $row, 'json' ) );
		$this->assertSame(
			array(
				'post_title'  => '=SUM(1,2)',
				'occurrences' => 2,
				'registered'  => 'false',
			),
			ResultFormatter::encode_row( $row, 'table' )
		);
		$this->assertSame(
			array(
				'post_title'  => "'=SUM(1,2)",
				'occurrences' => 2,
				'registered'  => 'false',
			),
			ResultFormatter::encode_row( $row, 'csv' )
		);
	}

	/**
	 * Values a spreadsheet could evaluate.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function formula_values(): array {
		return array(
			'equals'     => array( '=1+1', "'=1+1" ),
			'plus'       => array( '+1', "'+1" ),
			'minus'      => array( '-1', "'-1" ),
			'at'         => array( '@SUM(A1)', "'@SUM(A1)" ),
			'tab'        => array( "\t=1", "'\t=1" ),
			'cr'         => array( "\r=1", "'\r=1" ),
			'plain'      => array( 'Hello', 'Hello' ),
			'url'        => array( 'https://www.example.org/', 'https://www.example.org/' ),
			'empty'      => array( '', '' ),
			'inner sign' => array( 'a=b', 'a=b' ),
		);
	}

	/**
	 * Formula neutralization.
	 *
	 * @param string $value    Input.
	 * @param string $expected Output.
	 */
	#[DataProvider( 'formula_values' )]
	public function test_neutralize_formula( string $value, string $expected ): void {
		$this->assertSame( $expected, ResultFormatter::neutralize_formula( $value ) );
	}

	/**
	 * Control characters in user-editable values.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function control_character_values(): array {
		return array(
			'ansi colour'         => array( "A\e[31mred\e[0m", 'A\\x1B[31mred\\x1B[0m' ),
			'osc title + bel'     => array( "\e]0;pwned\x07x", '\\x1B]0;pwned\\x07x' ),
			'tab and newline'     => array( "a\tb\nc\rd", 'a\\x09b\\x0Ac\\x0Dd' ),
			'nul and del'         => array( "a\0b\x7F", 'a\\x00b\\x7F' ),
			'c1 csi'              => array( "a\u{009B}31m", 'a\\u009B31m' ),
			'bidi override'       => array( "abc\u{202E}fed", 'abc\\u202Efed' ),
			'plain unicode'       => array( 'Café 日本語 – ok', 'Café 日本語 – ok' ),
			'invalid utf-8 + esc' => array( "\xFF\e[1m", "\xFF\\x1B[1m" ),
		);
	}

	/**
	 * Control characters become visible escapes in table output.
	 *
	 * @param string $value    Input.
	 * @param string $expected Output.
	 */
	#[DataProvider( 'control_character_values' )]
	public function test_neutralize_control_characters( string $value, string $expected ): void {
		$this->assertSame( $expected, ResultFormatter::neutralize_control_characters( $value ) );
	}

	public function test_control_characters_are_only_escaped_for_table(): void {
		$row = array( 'post_title' => "A\e[31m" );

		$this->assertSame( array( 'post_title' => 'A\\x1B[31m' ), ResultFormatter::encode_row( $row, 'table' ) );
		$this->assertSame( $row, ResultFormatter::encode_row( $row, 'json' ) );
		$this->assertSame( $row, ResultFormatter::encode_row( $row, 'csv' ) );
	}

	public function test_parse_list(): void {
		$this->assertSame( array( 'post', 'page' ), ScanOptions::parse_list( 'post_type', ' post , page,post ' ) );
	}

	/**
	 * Malformed lists.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalid_lists(): array {
		return array(
			'empty string'   => array( '' ),
			'whitespace'     => array( '  ' ),
			'double comma'   => array( 'post,,page' ),
			'trailing comma' => array( 'post,' ),
			'leading comma'  => array( ',post' ),
			'flag form'      => array( true ),
		);
	}

	/**
	 * Malformed lists are rejected.
	 *
	 * @param mixed $value Raw option value.
	 */
	#[DataProvider( 'invalid_lists' )]
	public function test_parse_list_rejects_malformed_values( mixed $value ): void {
		$this->expectException( InvalidArgumentException::class );
		ScanOptions::parse_list( 'post_type', $value );
	}

	public function test_parse_flag(): void {
		$this->assertTrue( ScanOptions::parse_flag( 'details', true ) );
		$this->assertFalse( ScanOptions::parse_flag( 'details', false ) );
		$this->assertFalse( ScanOptions::parse_flag( 'details', null ) );

		$this->expectException( InvalidArgumentException::class );
		ScanOptions::parse_flag( 'details', 'yes' );
	}

	public function test_defaults(): void {
		$options = ScanOptions::from_assoc_args( array() );

		$this->assertContains( 'post', $options->post_types );
		$this->assertContains( 'page', $options->post_types );
		$this->assertNotContains( 'attachment', $options->post_types );
		$this->assertSame( array( 'publish' ), $options->post_statuses );
		$this->assertSame( array(), $options->post_ids );
		$this->assertSame( 'table', $options->format );
		$this->assertSame( 200, $options->batch_size );
		$this->assertFalse( $options->details );
	}

	public function test_default_post_types_exclude_internal_types(): void {
		foreach ( array( 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' ) as $type ) {
			$this->assertNotContains( $type, ScanOptions::default_post_types() );
			if ( post_type_exists( $type ) ) {
				$this->assertTrue( ScanOptions::is_internal_post_type( $type ), $type );
			}
		}
	}

	public function test_explicit_values_are_normalised(): void {
		$options = ScanOptions::from_assoc_args(
			array(
				'post_type'   => 'page,post',
				'post_status' => 'draft,publish',
				'post_id'     => '30, 4,30',
				'format'      => 'json',
				'batch-size'  => '50',
				'details'     => true,
			)
		);

		$this->assertSame( array( 'page', 'post' ), $options->post_types );
		$this->assertSame( array( 'draft', 'publish' ), $options->post_statuses );
		$this->assertSame( array( 4, 30 ), $options->post_ids );
		$this->assertSame( 'json', $options->format );
		$this->assertSame( 50, $options->batch_size );
		$this->assertTrue( $options->details );
	}

	/**
	 * Invalid option combinations.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function invalid_options(): array {
		return array(
			'unknown post type'   => array( array( 'post_type' => 'no_such_type' ) ),
			'internal post type'  => array( array( 'post_type' => 'attachment' ) ),
			'revision'            => array( array( 'post_type' => 'revision' ) ),
			'unknown status'      => array( array( 'post_status' => 'bogus' ) ),
			'trash'               => array( array( 'post_status' => 'trash' ) ),
			'auto-draft'          => array( array( 'post_status' => 'auto-draft' ) ),
			'zero id'             => array( array( 'post_id' => '0' ) ),
			'negative id'         => array( array( 'post_id' => '-3' ) ),
			'non-numeric id'      => array( array( 'post_id' => '12a' ) ),
			'overflowing id'      => array( array( 'post_id' => '99999999999999999999' ) ),
			'unsupported format'  => array( array( 'format' => 'yaml' ) ),
			'zero batch'          => array( array( 'batch-size' => '0' ) ),
			'huge batch'          => array( array( 'batch-size' => '1001' ) ),
			'fractional batch'    => array( array( 'batch-size' => '1.5' ) ),
			'details with value'  => array( array( 'details' => 'yes' ) ),
			'empty post id list'  => array( array( 'post_id' => '' ) ),
			'empty status member' => array( array( 'post_status' => 'publish,' ) ),
		);
	}

	/**
	 * Invalid input is rejected with an exception (the command turns it into an error).
	 *
	 * @param array<string, mixed> $assoc_args Arguments.
	 */
	#[DataProvider( 'invalid_options' )]
	public function test_invalid_options_are_rejected( array $assoc_args ): void {
		$this->expectException( InvalidArgumentException::class );
		ScanOptions::from_assoc_args( $assoc_args );
	}
}
