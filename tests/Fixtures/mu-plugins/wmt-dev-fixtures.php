<?php
/**
 * Plugin Name: WMT Development Fixtures
 * Description: Registers fictional post types, shortcodes and blocks used by the WP Migration Toolkit test data. Development environment only; not part of the WP-CLI package.
 *
 * @package MigrationToolkit
 */

add_action(
	'init',
	static function (): void {
		// A public custom post type: scanned by default.
		register_post_type(
			'wmt_case_study',
			array(
				'label'        => 'Case studies',
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor' ),
			)
		);

		// A non-public custom post type: only scanned when requested explicitly.
		register_post_type(
			'wmt_internal',
			array(
				'label'   => 'Internal notes',
				'public'  => false,
				'show_ui' => true,
			)
		);

		// Registered shortcodes. They are never executed by the toolkit.
		add_shortcode( 'wmt_button', static fn(): string => '' );
		add_shortcode( 'wmt_note', static fn( $atts, $content = '' ): string => (string) $content );

		// A server-side registered custom block.
		register_block_type( 'wmt-demo/notice', array( 'render_callback' => static fn(): string => '' ) );
	}
);
