<?php
/**
 * XML Sitemap — bootstrap: rewrite rules, query vars, hooks, admin menu.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/conflict.php';
require_once __DIR__ . '/third-party-cache.php';
require_once __DIR__ . '/generator.php';
require_once __DIR__ . '/news.php';
require_once __DIR__ . '/admin.php';

/**
 * Turn off WordPress's built-in sitemap (WP 5.5+) only while this one is serving.
 *
 * Switching it off unconditionally left sites with no sitemap at all when
 * this module was disabled or standing down.
 *
 * @param bool $enabled Whether core sitemaps are enabled.
 * @return bool
 */
function astseo_sitemap_core_sitemaps_enabled( $enabled ) {
	if ( get_option( 'astute_sitemap_enabled', 0 ) && astseo_sitemap_is_serving() ) {
		return false;
	}
	return $enabled;
}
add_filter( 'wp_sitemaps_enabled', 'astseo_sitemap_core_sitemaps_enabled' );

/**
 * Register rewrite rules for sitemap URLs.
 *
 * Called both from the 'init' action (normal runtime) and directly from
 * astseo_plugin_activate() before flush_rewrite_rules() so the rules are
 * written to the DB on first activation.
 *
 * Paginated rule must be registered before the non-paginated rule so that
 * /sitemap-post-2.xml is not matched by the non-paginated pattern.
 */
function astseo_sitemap_register_rewrites() {
	add_rewrite_rule(
		'^sitemap-([a-z0-9_-]+)-([0-9]+)\.xml$',
		'index.php?astute_sitemap_type=$matches[1]&astute_sitemap_page=$matches[2]',
		'top'
	);
	add_rewrite_rule(
		'^sitemap-([a-z0-9_-]+)\.xml$',
		'index.php?astute_sitemap_type=$matches[1]',
		'top'
	);
	add_rewrite_rule(
		'^sitemap\.xml$',
		'index.php?astute_sitemap_type=index',
		'top'
	);
}
add_action( 'init', 'astseo_sitemap_register_rewrites', 1 );

/**
 * Register sitemap query vars.
 *
 * @param array $vars Existing query vars.
 * @return array
 */
function astseo_sitemap_query_vars( $vars ) {
	$vars[] = 'astute_sitemap_type';
	$vars[] = 'astute_sitemap_page';
	return $vars;
}
add_filter( 'query_vars', 'astseo_sitemap_query_vars' );

/**
 * Dispatch sitemap requests from template_redirect.
 *
 * Priority 0 so it runs before redirect_canonical(), which would otherwise
 * send /sitemap.xml to /sitemap.xml/ on sites whose permalinks end in a slash.
 */
add_action( 'template_redirect', 'astseo_sitemap_serve_request', 0 );

/**
 * Where an old sitemap URL should now point, or null when it is not one.
 *
 * Search engines remember the sitemap URLs a site used before, so when this
 * module takes over from Rank Math, Yoast or WordPress core their addresses
 * (sitemap_index.xml, post-sitemap.xml, wp-sitemap.xml, ...) are sent to
 * /sitemap.xml instead of returning 404. Pure so it can be unit-tested.
 *
 * @param string $request_path Path from the request URI (no query string).
 * @param string $home_path    Path part of home_url(), e.g. '' or '/blog'.
 * @return string|null Target path relative to the home URL.
 */
function astseo_sitemap_legacy_target( $request_path, $home_path = '' ) {
	$home_path = rtrim( (string) $home_path, '/' );
	$path      = (string) $request_path;

	if ( '' !== $home_path ) {
		if ( 0 !== strpos( $path, $home_path . '/' ) ) {
			return null;
		}
		$path = substr( $path, strlen( $home_path ) );
	}

	$legacy = '#^/(?:sitemap_index\.xml|wp-sitemap(?:-[a-z0-9_-]+)?\.xml|[a-z0-9_]+(?:-[a-z0-9_]+)*-sitemap[0-9]*\.xml)$#i';

	return preg_match( $legacy, $path ) ? '/sitemap.xml' : null;
}

/**
 * Redirect old sitemap URLs to this module's index while it is serving.
 *
 * Only for requests nothing else answers: 404s, and WordPress core's own
 * sitemap URLs (matched by its rewrite rules, but switched off while this
 * module serves). Another plugin that still serves its file is never overridden.
 *
 * @return void
 */
function astseo_sitemap_redirect_legacy() {
	$unanswered = is_404() || '' !== (string) get_query_var( 'sitemap' );

	if ( ! $unanswered || ! isset( $_SERVER['REQUEST_URI'] ) || ! get_option( 'astute_sitemap_enabled', 0 ) || ! astseo_sitemap_is_serving() ) {
		return;
	}

	$request_path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$target       = astseo_sitemap_legacy_target( $request_path, (string) wp_parse_url( home_url(), PHP_URL_PATH ) );

	if ( null !== $target ) {
		wp_safe_redirect( home_url( $target ), 301, 'Astute SEO Toolkit' );
		exit;
	}
}
add_action( 'template_redirect', 'astseo_sitemap_redirect_legacy', 0 );

/**
 * Append the sitemap URL to the virtual robots.txt output.
 *
 * @param string $output    Existing robots.txt content.
 * @param int    $is_public Whether the site is set to public.
 * @return string
 */
function astseo_sitemap_robots_txt( $output, $is_public ) {
	if ( ! $is_public || ! get_option( 'astute_sitemap_enabled', 0 ) || ! astseo_sitemap_is_serving() ) {
		return $output;
	}
	return $output . "\nSitemap: " . esc_url( home_url( '/sitemap.xml' ) ) . "\n";
}
// After All in One SEO, which rebuilds robots.txt at priority 10000: it keeps the
// Disallow rules it finds but drops other plugins' Sitemap lines (blogswizards.net).
add_filter( 'robots_txt', 'astseo_sitemap_robots_txt', 10050, 2 );

// ── Cache invalidation hooks ──────────────────────────────────────────────────

add_action( 'save_post', 'astseo_sitemap_invalidate_count_caches' );
add_action( 'delete_post', 'astseo_sitemap_invalidate_count_caches' );
add_action( 'edit_term', 'astseo_sitemap_invalidate_count_caches' );
add_action( 'created_term', 'astseo_sitemap_invalidate_count_caches' );
add_action( 'delete_term', 'astseo_sitemap_invalidate_count_caches' );
add_action( 'updated_post_meta', 'astseo_sitemap_invalidate_noindex_caches', 10, 4 );
add_action( 'deleted_post_meta', 'astseo_sitemap_invalidate_noindex_caches', 10, 4 );

// ── Admin menu ────────────────────────────────────────────────────────────────

/**
 * Register the XML Sitemap submenu page.
 */
function astseo_sitemap_admin_menu() {
	add_submenu_page(
		'astute-seo',
		__( 'XML Sitemap', 'astute-seo' ),
		__( 'XML Sitemap', 'astute-seo' ),
		'manage_options',
		'astute-sitemap',
		'astseo_sitemap_render_admin_page'
	);
}
add_action( 'admin_menu', 'astseo_sitemap_admin_menu', 9 );
