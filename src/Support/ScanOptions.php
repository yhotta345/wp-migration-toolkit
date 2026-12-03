<?php
/**
 * Options shared by every command.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Support;

use InvalidArgumentException;

/**
 * Validated, normalised form of the common command-line options.
 *
 * Selection rules (documented in the README):
 * - Default post types are those registered with public=true, minus WordPress
 *   internal types.
 * - Internal types (built-in types other than post and page: attachment,
 *   revision, nav_menu_item, wp_block, wp_template, wp_navigation, ...) are
 *   rejected even when requested explicitly, because their post_content is
 *   not page content (or, for synced patterns, is reported through core/block
 *   references instead).
 * - Explicitly requested non-public custom post types are allowed.
 * - trash, auto-draft and inherit are never scanned.
 * - --post_type, --post_status and --post_id are combined with AND.
 */
final class ScanOptions {

	public const DEFAULT_FORMAT = 'table';

	public const FORMATS = array( 'table', 'csv', 'json' );

	public const DEFAULT_BATCH_SIZE = 200;

	/**
	 * Upper bound keeps one batch of post_content within a predictable memory budget.
	 */
	public const MAX_BATCH_SIZE = 1000;

	public const DEFAULT_POST_STATUSES = array( 'publish' );

	public const EXCLUDED_POST_STATUSES = array( 'trash', 'auto-draft', 'inherit' );

	/**
	 * Built-in post types whose content is treated as page content.
	 */
	public const CONTENT_BUILTIN_TYPES = array( 'post', 'page' );

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $post_types    Post types to scan.
	 * @param array<int, string> $post_statuses Post statuses to scan.
	 * @param array<int, int>    $post_ids      Restrict to these IDs (empty: no restriction).
	 * @param string             $format        Output format.
	 * @param int                $batch_size    Posts per database query.
	 * @param bool               $details       Per-post output instead of a summary.
	 */
	public function __construct(
		public readonly array $post_types,
		public readonly array $post_statuses,
		public readonly array $post_ids,
		public readonly string $format,
		public readonly int $batch_size,
		public readonly bool $details,
	) {
	}

	/**
	 * Builds options from WP-CLI associative arguments.
	 *
	 * Requires WordPress to be loaded because post types and statuses are
	 * validated against the current registry.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI associative arguments.
	 * @throws InvalidArgumentException On invalid input.
	 */
	public static function from_assoc_args( array $assoc_args ): self {
		return new self(
			self::parse_post_types( $assoc_args['post_type'] ?? null ),
			self::parse_post_statuses( $assoc_args['post_status'] ?? null ),
			self::parse_post_ids( $assoc_args['post_id'] ?? null ),
			self::parse_format( $assoc_args['format'] ?? null ),
			self::parse_batch_size( $assoc_args['batch-size'] ?? null ),
			self::parse_flag( 'details', $assoc_args['details'] ?? null ),
		);
	}

	/**
	 * Splits a comma-separated option value.
	 *
	 * Whitespace around items is ignored and duplicates are removed, but empty
	 * items ("post,,page", "post,") are rejected: they usually mean a typo or
	 * an unexpanded shell variable, and silently dropping them would scan
	 * something other than what was asked for.
	 *
	 * @param string $option Option name, for error messages.
	 * @param mixed  $value  Raw value.
	 * @return array<int, string>
	 * @throws InvalidArgumentException On empty values or empty items.
	 */
	public static function parse_list( string $option, mixed $value ): array {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw new InvalidArgumentException( sprintf( '--%s requires a value.', $option ) );
		}

		$items = array_map( 'trim', explode( ',', $value ) );
		if ( in_array( '', $items, true ) ) {
			throw new InvalidArgumentException(
				sprintf( '--%s contains an empty item in "%s". Use a comma-separated list without empty entries.', $option, $value )
			);
		}

		return array_values( array_unique( $items ) );
	}

	/**
	 * Reads a WP-CLI flag; flags take no value.
	 *
	 * @param string $option Option name, for error messages.
	 * @param mixed  $value  Raw value (true for --flag, false for --no-flag).
	 * @throws InvalidArgumentException When a value was given.
	 */
	public static function parse_flag( string $option, mixed $value ): bool {
		if ( null === $value || is_bool( $value ) ) {
			return (bool) $value;
		}

		throw new InvalidArgumentException( sprintf( '--%s is a flag and does not take a value.', $option ) );
	}

	/**
	 * Post types scanned when --post_type is omitted.
	 *
	 * @return array<int, string>
	 */
	public static function default_post_types(): array {
		$types = array_values(
			array_filter(
				get_post_types( array( 'public' => true ) ),
				static fn( string $type ): bool => ! self::is_internal_post_type( $type )
			)
		);
		sort( $types, SORT_STRING );

		return $types;
	}

	/**
	 * Whether a registered post type is a WordPress internal type.
	 *
	 * @param string $type Registered post type.
	 */
	public static function is_internal_post_type( string $type ): bool {
		$object = get_post_type_object( $type );

		return null !== $object && $object->_builtin && ! in_array( $type, self::CONTENT_BUILTIN_TYPES, true );
	}

	/**
	 * Validates --post_type.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>
	 * @throws InvalidArgumentException On unknown or internal post types.
	 */
	private static function parse_post_types( mixed $value ): array {
		if ( null === $value ) {
			$types = self::default_post_types();
			if ( array() === $types ) {
				throw new InvalidArgumentException( 'No public post types are registered. Use --post_type to choose post types.' );
			}
			return $types;
		}

		$types = self::parse_list( 'post_type', $value );
		foreach ( $types as $type ) {
			if ( ! post_type_exists( $type ) ) {
				throw new InvalidArgumentException( sprintf( 'Invalid post type "%s": it is not registered on this site.', $type ) );
			}
			if ( self::is_internal_post_type( $type ) ) {
				throw new InvalidArgumentException(
					sprintf( 'Post type "%s" is a WordPress internal type and cannot be scanned.', $type )
				);
			}
		}

		return $types;
	}

	/**
	 * Validates --post_status.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, string>
	 * @throws InvalidArgumentException On unknown or excluded statuses.
	 */
	private static function parse_post_statuses( mixed $value ): array {
		if ( null === $value ) {
			return self::DEFAULT_POST_STATUSES;
		}

		$statuses   = self::parse_list( 'post_status', $value );
		$registered = get_post_stati();
		foreach ( $statuses as $status ) {
			if ( in_array( $status, self::EXCLUDED_POST_STATUSES, true ) ) {
				throw new InvalidArgumentException( sprintf( 'Post status "%s" is not scanned by this tool.', $status ) );
			}
			if ( ! isset( $registered[ $status ] ) ) {
				throw new InvalidArgumentException( sprintf( 'Invalid post status "%s": it is not registered on this site.', $status ) );
			}
		}

		return $statuses;
	}

	/**
	 * Validates --post_id.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, int>
	 * @throws InvalidArgumentException On non-positive or non-integer IDs.
	 */
	private static function parse_post_ids( mixed $value ): array {
		if ( null === $value ) {
			return array();
		}

		$ids = array();
		foreach ( self::parse_list( 'post_id', $value ) as $item ) {
			if ( 1 !== preg_match( '/^[1-9][0-9]*$/', $item ) || (string) (int) $item !== $item ) {
				throw new InvalidArgumentException( sprintf( 'Invalid post ID "%s": post IDs must be positive integers.', $item ) );
			}
			$ids[] = (int) $item;
		}

		$ids = array_values( array_unique( $ids ) );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * Validates --format.
	 *
	 * @param mixed $value Raw value.
	 * @throws InvalidArgumentException On unsupported formats.
	 */
	private static function parse_format( mixed $value ): string {
		if ( null === $value ) {
			return self::DEFAULT_FORMAT;
		}

		if ( ! is_string( $value ) || ! in_array( $value, self::FORMATS, true ) ) {
			throw new InvalidArgumentException(
				sprintf( 'Invalid format "%s". Supported formats: %s.', is_string( $value ) ? $value : '', implode( ', ', self::FORMATS ) )
			);
		}

		return $value;
	}

	/**
	 * Validates --batch-size.
	 *
	 * @param mixed $value Raw value.
	 * @throws InvalidArgumentException When not an integer between 1 and MAX_BATCH_SIZE.
	 */
	private static function parse_batch_size( mixed $value ): int {
		if ( null === $value ) {
			return self::DEFAULT_BATCH_SIZE;
		}

		// WP-CLI passes the docblock default as an integer and user input as a string.
		$value = is_int( $value ) ? (string) $value : $value;
		$value = is_string( $value ) ? trim( $value ) : $value;
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]{0,5}$/', $value ) || self::MAX_BATCH_SIZE < (int) $value ) {
			throw new InvalidArgumentException(
				sprintf( 'Invalid batch size "%s". Use an integer between 1 and %d.', is_string( $value ) ? $value : '', self::MAX_BATCH_SIZE )
			);
		}

		return (int) $value;
	}
}
