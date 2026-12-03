<?php
/**
 * Post data needed by the scanners.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Repository;

/**
 * The raw, unfiltered columns of a single post.
 *
 * Deliberately not a WP_Post: WP_Post instances are added to the object cache
 * and carry every column, which adds up on sites with tens of thousands of
 * posts. Values are exactly what is stored in the database (no the_title or
 * the_content filters).
 */
final class PostRecord {

	/**
	 * Constructor.
	 *
	 * @param int    $id      Post ID.
	 * @param string $type    Post type.
	 * @param string $status  Post status.
	 * @param string $title   Raw post title.
	 * @param string $content Raw post_content.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $type,
		public readonly string $status,
		public readonly string $title,
		public readonly string $content,
	) {
	}
}
