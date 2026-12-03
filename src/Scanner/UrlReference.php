<?php
/**
 * A URL found in post content.
 *
 * @package MigrationToolkit
 */

declare(strict_types=1);

namespace MigrationToolkit\Scanner;

/**
 * One URL reference found in an HTML attribute.
 *
 * Detection and display are kept apart: $host and $internal are derived from
 * the full URL, while $display_url has credentials, query string and fragment
 * removed. The full URL is never part of any output.
 */
final class UrlReference {

	/**
	 * Constructor.
	 *
	 * @param string $display_url URL without user info, query string and fragment.
	 * @param string $host        Lower-case host name without port (the site host for relative URLs).
	 * @param bool   $internal    Whether $host equals the home_url() host.
	 * @param string $type        link, image, embed or media.
	 * @param string $attribute   HTML attribute the URL came from.
	 */
	public function __construct(
		public readonly string $display_url,
		public readonly string $host,
		public readonly bool $internal,
		public readonly string $type,
		public readonly string $attribute,
	) {
	}
}
