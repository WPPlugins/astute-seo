<?php
/**
 * Sitemap freshness when another SEO plugin serves the sitemap.
 *
 * Rank Math caches its sitemaps as files and relies on a cache watcher to
 * delete them when a post changes. Posts created or updated through the REST
 * API — publishing tools, apps, ATLAS — can leave those files in place, so the
 * sitemap keeps the old <lastmod> (or misses a new post) and search engines
 * have no reason to re-crawl the page. Seen on peachyhealthy.com 2026-10-22: a
 * rewritten article kept its 2025 date until the cache files were deleted.
 *
 * This asks the other plugin to drop the affected sitemap caches whenever a
 * public post is saved, trashed or deleted. It uses each plugin's own API and
 * does nothing when neither serves sitemaps.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post types whose changes must refresh the sitemap, collected during the
 * request and flushed once at shutdown.
 *
 * @param string|null $add Post type to queue, or null to read the queue.
 * @return array<string, true>
 */
function astseo_sitemap_cache_queue( $add = null ) {
	static $queue = array();
	if ( null !== $add ) {
		$queue[ $add ] = true;
	}
	return $queue;
}

/**
 * Queue a refresh for a post's sitemap.
 *
 * @param int|WP_Post $post Post ID or object.
 * @return void
 */
function astseo_sitemap_cache_touch( $post ) {
	$post = get_post( $post );
	if ( ! $post || wp_is_post_revision( $post ) || 'auto-draft' === $post->post_status ) {
		return;
	}
	if ( ! is_post_type_viewable( $post->post_type ) ) {
		return;
	}
	if ( ! astseo_sitemap_rank_math_active() && ! astseo_sitemap_yoast_active() ) {
		return;
	}

	astseo_sitemap_cache_queue( $post->post_type );
}
add_action( 'save_post', 'astseo_sitemap_cache_touch', 99 );
add_action( 'wp_trash_post', 'astseo_sitemap_cache_touch' );
add_action( 'untrashed_post', 'astseo_sitemap_cache_touch' );
add_action( 'before_delete_post', 'astseo_sitemap_cache_touch' );

/**
 * Drop the queued sitemap caches: the post type's sitemap and the index.
 *
 * @return void
 */
function astseo_sitemap_cache_flush() {
	$types = array_keys( astseo_sitemap_cache_queue() );
	if ( array() === $types ) {
		return;
	}

	// Rank Math: its file cache, by sitemap type; '1' is the index.
	if ( astseo_sitemap_rank_math_active() && class_exists( '\RankMath\Sitemap\Cache' ) ) {
		foreach ( array_merge( array( '1' ), $types ) as $type ) {
			\RankMath\Sitemap\Cache::invalidate_storage( $type );
		}
	}

	// Yoast: transient cache, same idea.
	if ( astseo_sitemap_yoast_active() && class_exists( 'WPSEO_Sitemaps_Cache' ) ) {
		foreach ( $types as $type ) {
			WPSEO_Sitemaps_Cache::invalidate( $type );
		}
	}
}
add_action( 'shutdown', 'astseo_sitemap_cache_flush' );
