<?php
/**
 * Output rendering.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Support;

use WP_CLI\Utils;

/**
 * Renders rows with WP-CLI's formatter after format-specific value encoding.
 *
 * Rows keep native PHP types (int, bool, string) until this point so JSON
 * output gets real integers and booleans. Table and CSV get "true"/"false"
 * because WP-CLI would otherwise print "1" and an empty string.
 */
final class ResultFormatter {

	/**
	 * Characters that make spreadsheet software treat a cell as a formula.
	 */
	private const FORMULA_TRIGGERS = array( '=', '+', '-', '@', "\t", "\r" );

	/**
	 * C0 controls (including ESC), DEL, C1 controls and Unicode bidirectional
	 * overrides/isolates.
	 */
	private const CONTROL_CHARACTERS = '/[\x00-\x1F\x7F]|[\x{0080}-\x{009F}]|[\x{202A}-\x{202E}]|[\x{2066}-\x{2069}]/u';

	/**
	 * Prints rows to STDOUT. Nothing else is written to STDOUT.
	 *
	 * Rows are collected completely before anything is printed: if the scan
	 * fails part-way (for example a database error in a later batch), nothing
	 * reaches STDOUT, so a truncated report can never be mistaken for a
	 * complete one. Rows hold short fields only, never post content.
	 *
	 * @param iterable $rows   Rows of array<string, mixed> (an array or a generator).
	 * @param string[] $fields Columns, in output order.
	 * @param string   $format One of ScanOptions::FORMATS.
	 */
	public static function render( iterable $rows, array $fields, string $format ): void {
		$encoded = array();
		foreach ( $rows as $row ) {
			$encoded[] = self::encode_row( $row, $format );
		}

		Utils\format_items( $format, $encoded, $fields );
	}

	/**
	 * Encodes one row for the given format.
	 *
	 * @param array<string, mixed> $row    Row with native values.
	 * @param string               $format Output format.
	 * @return array<string, mixed>
	 */
	public static function encode_row( array $row, string $format ): array {
		foreach ( $row as $field => $value ) {
			if ( is_bool( $value ) && 'json' !== $format ) {
				$row[ $field ] = $value ? 'true' : 'false';
			} elseif ( is_string( $value ) && 'csv' === $format ) {
				$row[ $field ] = self::neutralize_formula( $value );
			} elseif ( is_string( $value ) && 'table' === $format ) {
				$row[ $field ] = self::neutralize_control_characters( $value );
			}
		}

		return $row;
	}

	/**
	 * Makes control characters visible in human-readable table output.
	 *
	 * Titles and URLs are editable by site users. Printed raw, an ESC sequence
	 * could recolour the terminal, rewrite its title or hide text, and tabs or
	 * line breaks would break the table layout. Each such character is shown
	 * as a visible escape such as "\x1B" or "\u202E". Applied to table output
	 * only: JSON escapes control characters itself, and CSV keeps the data.
	 * For invalid UTF-8, ASCII control characters are still escaped and all
	 * other bytes are kept.
	 *
	 * @param string $value Cell value.
	 */
	public static function neutralize_control_characters( string $value ): string {
		$result = preg_replace_callback(
			self::CONTROL_CHARACTERS,
			static function ( array $matches ): string {
				// The pattern only matches 1- to 3-byte UTF-8 sequences; decode without mbstring.
				$bytes = array_map( 'ord', str_split( $matches[0] ) );
				$code  = match ( count( $bytes ) ) {
					1       => $bytes[0],
					2       => ( ( $bytes[0] & 0x1F ) << 6 ) | ( $bytes[1] & 0x3F ),
					default => ( ( $bytes[0] & 0x0F ) << 12 ) | ( ( $bytes[1] & 0x3F ) << 6 ) | ( $bytes[2] & 0x3F ),
				};

				return $code < 0x80 ? sprintf( '\\x%02X', $code ) : sprintf( '\\u%04X', $code );
			},
			$value
		);

		return null === $result ? self::escape_ascii_controls( $value ) : $result;
	}

	/**
	 * Fallback for invalid UTF-8, where the Unicode pattern cannot run.
	 *
	 * @param string $value Cell value.
	 */
	private static function escape_ascii_controls( string $value ): string {
		return (string) preg_replace_callback(
			'/[\x00-\x1F\x7F]/',
			static fn( array $matches ): string => sprintf( '\\x%02X', ord( $matches[0] ) ),
			$value
		);
	}

	/**
	 * Prefixes values that a spreadsheet would evaluate as a formula.
	 *
	 * Post titles and URLs are editable by site users, so a CSV opened in a
	 * spreadsheet could otherwise run "=HYPERLINK(...)" style payloads. The
	 * apostrophe prefix is the OWASP-recommended mitigation. Applied to CSV
	 * only; JSON keeps the original value.
	 *
	 * @param string $value Cell value.
	 */
	public static function neutralize_formula( string $value ): string {
		if ( '' !== $value && in_array( $value[0], self::FORMULA_TRIGGERS, true ) ) {
			return "'" . $value;
		}

		return $value;
	}
}
