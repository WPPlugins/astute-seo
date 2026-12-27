<?php
/**
 * Robots.txt Editor — bootstrap.
 *
 * Hooks custom rules into the WordPress robots_txt filter and registers the
 * admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin.php';

/**
 * Append admin-defined custom rules after the WordPress-generated robots.txt.
 *
 * Priority 20 runs after the sitemap module (priority 10) so the Sitemap:
 * directive already appears before the custom block.
 *
 * @param string $output    Current robots.txt content.
 * @param int    $is_public Whether the site is set to public.
 * @return string
 */
function astseo_robots_txt_append_custom( $output, $is_public ) {
	if ( ! $is_public ) {
		return $output;
	}
	$custom = trim( (string) get_option( 'astute_robots_txt_custom', '' ) );
	if ( empty( $custom ) ) {
		return $output;
	}
	return $output . "\n" . $custom . "\n";
}
add_filter( 'robots_txt', 'astseo_robots_txt_append_custom', 20, 2 );
