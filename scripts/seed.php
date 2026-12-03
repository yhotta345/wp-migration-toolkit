<?php
/**
 * Development data seeder. NOT part of the WP-CLI package.
 *
 * Run inside the development container:
 *
 *   wp eval-file /workspace/scripts/seed.php small          # fixture set used by tests and README
 *   wp eval-file /workspace/scripts/seed.php perf [count]   # fictional bulk posts (default 6000)
 *   wp eval-file /workspace/scripts/seed.php reset small|perf
 *
 * Every post created here carries the _wmt_fixture meta key. Seeding skips
 * posts that already exist, and reset deletes only posts carrying the meta
 * key of the given set, so unrelated content is never modified.
 *
 * @package MigrationToolkit
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

const WMT_FIXTURE_META     = '_wmt_fixture';
const WMT_FIXTURE_KEY_META = '_wmt_fixture_key';

/**
 * IDs of posts belonging to a fixture set, keyed by fixture key.
 *
 * @param string $set Fixture set name.
 * @return array<string, int>
 */
function wmt_existing_fixtures( string $set ): array {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT k.post_id, k.meta_value AS fixture_key FROM {$wpdb->postmeta} k
			INNER JOIN {$wpdb->postmeta} s ON s.post_id = k.post_id AND s.meta_key = %s AND s.meta_value = %s
			WHERE k.meta_key = %s",
			WMT_FIXTURE_META,
			$set,
			WMT_FIXTURE_KEY_META
		),
		ARRAY_A
	);

	$existing = array();
	foreach ( $rows as $row ) {
		$existing[ $row['fixture_key'] ] = (int) $row['post_id'];
	}

	return $existing;
}

/**
 * Inserts one fixture post with its content stored verbatim.
 *
 * @param string               $set  Fixture set name.
 * @param string               $key  Fixture key.
 * @param array<string, mixed> $post Post fields.
 */
function wmt_insert_fixture( string $set, string $key, array $post ): int {
	$post['meta_input'] = array(
		WMT_FIXTURE_META     => $set,
		WMT_FIXTURE_KEY_META => $key,
	);

	// wp_insert_post() expects slashed data.
	$id = wp_insert_post( wp_slash( $post ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( sprintf( 'Could not create fixture "%s": %s', $key, $id->get_error_message() ) );
	}

	return (int) $id;
}

/**
 * Seeds the small fixture set.
 */
function wmt_seed_small(): void {
	$fixtures = require dirname( __DIR__ ) . '/tests/Fixtures/small-posts.php';
	$existing = wmt_existing_fixtures( 'small' );
	$home     = untrailingslashit( home_url() );
	$created  = 0;

	foreach ( $fixtures as $key => $post ) {
		if ( isset( $existing[ $key ] ) ) {
			continue;
		}
		$post['post_content'] = str_replace( '{{home}}', $home, $post['post_content'] );
		wmt_insert_fixture( 'small', $key, $post );
		++$created;
	}

	WP_CLI::success( sprintf( 'Small fixture set: %d created, %d already present.', $created, count( $existing ) ) );
}

/**
 * Seeds fictional posts for performance measurements.
 *
 * @param int $count Number of posts the set should contain.
 */
function wmt_seed_perf( int $count ): void {
	$existing = count( wmt_existing_fixtures( 'perf' ) );
	if ( $existing >= $count ) {
		WP_CLI::success( sprintf( 'Performance set already has %d posts.', $existing ) );
		return;
	}

	$home      = untrailingslashit( home_url() );
	$templates = array(
		// Classic content with shortcodes and links.
		'<p>Classic article %1$d. [old_button color="blue"]Buy[/old_button] [wmt_button]</p><p><a href="https://old.example.com/article/%1$d/">old link</a> <a href="' . $home . '/page-%1$d/">internal</a></p><p>' . str_repeat( 'Lorem ipsum dolor sit amet. ', 40 ) . '</p>',
		// Block content with nested and unregistered blocks.
		'<!-- wp:group --><div class="wp-block-group"><!-- wp:heading --><h2 class="wp-block-heading">Post %1$d</h2><!-- /wp:heading --><!-- wp:paragraph --><p>' . str_repeat( 'Block paragraph text. ', 40 ) . '</p><!-- /wp:paragraph --><!-- wp:legacy-theme/box --><div class="legacy-box">Box</div><!-- /wp:legacy-theme/box --></div><!-- /wp:group --><!-- wp:image --><figure class="wp-block-image"><img src="https://cdn.example.net/uploads/%1$d.jpg" srcset="https://cdn.example.net/uploads/%1$d-300.jpg 300w, https://cdn.example.net/uploads/%1$d-600.jpg 600w" alt=""/></figure><!-- /wp:image -->',
		// Block content without legacy dependencies.
		'<!-- wp:paragraph --><p>Clean post %1$d with an <a href="/about/">internal link</a>.</p><!-- /wp:paragraph --><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:paragraph --><p>' . str_repeat( 'Column text. ', 30 ) . '</p><!-- /wp:paragraph --></div><!-- /wp:column --></div><!-- /wp:columns -->',
		// Mixed content with an embed.
		'<p>Intro %1$d [old_gallery ids="1,2,3"]</p><!-- wp:html --><iframe src="https://video.example.com/embed/%1$d"></iframe><!-- /wp:html -->',
	);

	wp_defer_term_counting( true );
	wp_suspend_cache_addition( true );

	$progress = WP_CLI\Utils\make_progress_bar( 'Creating performance posts', $count - $existing );
	for ( $i = $existing + 1; $i <= $count; $i++ ) {
		wmt_insert_fixture(
			'perf',
			'perf-' . $i,
			array(
				'post_type'    => 0 === $i % 10 ? 'page' : 'post',
				'post_status'  => 0 === $i % 7 ? 'draft' : 'publish',
				'post_title'   => sprintf( 'Performance fixture %d', $i ),
				'post_content' => sprintf( $templates[ $i % count( $templates ) ], $i ),
			)
		);
		$progress->tick();

		if ( 0 === $i % 500 ) {
			wp_cache_flush_runtime();
		}
	}
	$progress->finish();

	wp_defer_term_counting( false );
	wp_suspend_cache_addition( false );

	WP_CLI::success( sprintf( 'Performance set now has %d posts.', $count ) );
}

/**
 * Deletes the posts of one fixture set, and nothing else.
 *
 * @param string $set Fixture set name.
 */
function wmt_reset( string $set ): void {
	$ids = wmt_existing_fixtures( $set );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}

	WP_CLI::success( sprintf( 'Deleted %d posts of the "%s" fixture set.', count( $ids ), $set ) );
}

// Store fixture HTML verbatim: without this, KSES would strip iframes and
// other markup for the CLI user, and the fixtures would not match the tests.
kses_remove_filters();

$command = $args[0] ?? 'small';
switch ( $command ) {
	case 'small':
		wmt_seed_small();
		break;
	case 'perf':
		$count = isset( $args[1] ) ? (int) $args[1] : 6000;
		if ( $count < 1 || $count > 100000 ) {
			WP_CLI::error( 'The post count must be between 1 and 100000.' );
		}
		wmt_seed_perf( $count );
		break;
	case 'reset':
		$set = $args[1] ?? '';
		if ( ! in_array( $set, array( 'small', 'perf' ), true ) ) {
			WP_CLI::error( 'Usage: wp eval-file seed.php reset small|perf' );
		}
		wmt_reset( $set );
		break;
	default:
		WP_CLI::error( 'Usage: wp eval-file seed.php small | perf [count] | reset small|perf' );
}
