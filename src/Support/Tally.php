<?php
/**
 * Aggregation of per-post findings.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Support;

/**
 * Accumulates "how many posts" and "how many occurrences" per key.
 *
 * Call add() at most once per key and post: the post count is
 * incremented on every call, while the occurrence count grows by the number
 * of occurrences found in that post. Keeping both counters side by side is
 * what prevents the two from being confused in the reports.
 */
final class Tally {

	/**
	 * Entries keyed by the finding key.
	 *
	 * @var array<string, array{key: string, posts: int, occurrences: int, fields: array<string, mixed>}>
	 */
	private array $entries = array();

	/**
	 * Records one post's finding.
	 *
	 * @param string               $key    Identifier (tag, block name, host...).
	 * @param array<string, mixed> $fields Output fields; "occurrences" is the count within the post.
	 */
	public function add( string $key, array $fields ): void {
		$occurrences = (int) ( $fields['occurrences'] ?? 0 );
		unset( $fields['occurrences'] );

		// Prefix the array key so numeric strings (e.g. a decimal IP host) stay strings.
		$slot = 'k:' . $key;
		if ( ! isset( $this->entries[ $slot ] ) ) {
			$this->entries[ $slot ] = array(
				'key'         => $key,
				'posts'       => 0,
				'occurrences' => 0,
				'fields'      => $fields,
			);
		}

		++$this->entries[ $slot ]['posts'];
		$this->entries[ $slot ]['occurrences'] += $occurrences;
	}

	/**
	 * Summary rows ordered by occurrences (descending), then key (ascending).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(): array {
		$entries = array_values( $this->entries );
		usort(
			$entries,
			static function ( array $a, array $b ): int {
				$by_occurrences = $b['occurrences'] <=> $a['occurrences'];

				return 0 !== $by_occurrences ? $by_occurrences : strcmp( $a['key'], $b['key'] );
			}
		);

		return array_map(
			static fn( array $entry ): array => $entry['fields'] + array(
				'posts'       => $entry['posts'],
				'occurrences' => $entry['occurrences'],
			),
			$entries
		);
	}
}
