<?php
/**
 * Changing the finished page, without an output buffer of the plugin's own.
 *
 * The performance and critical CSS modules each rewrite the page's HTML once it
 * is complete. With WP Rocket they run on its rocket_buffer filter, last, after
 * its minify and combine have produced the final tags, so the cached copy
 * carries the change. Otherwise they use WordPress's template enhancement
 * output buffer (WordPress 6.9+): WordPress opens and closes that buffer
 * itself and passes the whole page through the wp_template_enhancement_output_buffer
 * filter, so the plugin never leaves a buffer open.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs $rewrite on the finished page.
 *
 * Call it before the template is loaded (template_redirect or earlier), so
 * WordPress knows to buffer the page.
 *
 * @param callable $rewrite  Takes the page's HTML, returns it changed.
 * @param int      $priority Order among the plugin's rewrites: lower runs first.
 * @return void
 */
function astseo_rewrite_page( callable $rewrite, $priority ) {
	if ( defined( 'WP_ROCKET_VERSION' ) ) {
		add_filter( 'rocket_buffer', $rewrite, $priority );
	} else {
		add_filter( 'wp_template_enhancement_output_buffer', $rewrite, $priority );
	}
}
