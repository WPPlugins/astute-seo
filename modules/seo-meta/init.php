<?php
/**
 * SEO Meta module — bootstrap.
 *
 * Loads head output, settings page, registers post meta, and enqueues the
 * Gutenberg sidebar panel.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/head.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/meta-box.php';

// ── Post meta registration ────────────────────────────────────────────────────

add_action(
	'init',
	function () {
		$string_args   = array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		);
		$url_args      = array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		);
		$boolean_args  = array(
			'show_in_rest'  => true,
			'single'        => true,
			'type'          => 'boolean',
			'auth_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		);
		$textarea_args = array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		);

		$integer_args = array(
			'show_in_rest'      => true,
			'single'            => true,
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'auth_callback'     => function () {
				return current_user_can( 'edit_posts' );
			},
		);

		foreach ( array( 'post', 'page' ) as $post_type ) {
			register_post_meta( $post_type, '_astute_seo_title', $string_args );
			register_post_meta( $post_type, '_astute_seo_description', $textarea_args );
			register_post_meta( $post_type, '_astute_seo_canonical', $url_args );
			register_post_meta( $post_type, '_astute_seo_robots_noindex', $boolean_args );
			register_post_meta( $post_type, '_astute_seo_robots_nofollow', $boolean_args );
			register_post_meta( $post_type, '_astute_focus_keyword', $string_args );
			// Per-post social meta overrides.
			register_post_meta( $post_type, '_astute_og_title', $string_args );
			register_post_meta( $post_type, '_astute_og_description', $textarea_args );
			register_post_meta( $post_type, '_astute_og_image', $integer_args );
			// Advanced robots directives.
			register_post_meta( $post_type, '_astute_seo_robots_nosnippet', $boolean_args );
			register_post_meta( $post_type, '_astute_seo_robots_max_snippet', $string_args );
			register_post_meta( $post_type, '_astute_seo_robots_max_image_preview', $string_args );
			register_post_meta( $post_type, '_astute_seo_robots_max_video_preview', $string_args );
		}
	}
);

// ── Gutenberg sidebar ─────────────────────────────────────────────────────────

add_action(
	'enqueue_block_editor_assets',
	function () {
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return;
		}

		$js_path = plugin_dir_path( __FILE__ ) . 'js/seo-sidebar.js';
		if ( ! file_exists( $js_path ) ) {
			return;
		}

		wp_enqueue_script(
			'astute-seo-sidebar',
			plugin_dir_url( __FILE__ ) . 'js/seo-sidebar.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data' ),
			(string) filemtime( $js_path ),
			true
		);

		wp_localize_script(
			'astute-seo-sidebar',
			'astuteSEOMeta',
			array(
				'siteName' => get_bloginfo( 'name' ),
				'titleSep' => (string) get_option( 'astute_seo_title_sep', '|' ),
				'siteUrl'  => trailingslashit( get_bloginfo( 'url' ) ),
			)
		);
	}
);
