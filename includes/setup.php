<?php
/**
 * Activation, deactivation and table upgrades.
 *
 * Tables, options, post meta and cron hooks keep the names Astute Pro
 * uses, so a site that upgrades to Pro keeps every setting, redirect and
 * scan result. Only PHP function names differ (astseo_ here, astute_ in Pro),
 * so the two never collide while both are installed.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bump when a table below changes, so upgrades re-run dbDelta. */
const ASTSEO_DB_VERSION = '1';

/**
 * Creates or upgrades the plugin's tables.
 *
 * @return void
 */
function astseo_create_tables() {
	global $wpdb;

	$charset = $wpdb->get_charset_collate();
	$p       = $wpdb->prefix;

	$tables = array(
		"CREATE TABLE {$p}astute_bci_category_redirects (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			old_slug VARCHAR(255) NOT NULL,
			new_slug VARCHAR(255) NOT NULL,
			type VARCHAR(50) NOT NULL,
			reference_id BIGINT(20),
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			hit_count INT DEFAULT 0,
			last_accessed DATETIME DEFAULT NULL,
			admin_user VARCHAR(60),
			PRIMARY KEY  (id)
		) $charset;",
		"CREATE TABLE {$p}astute_bci_redirect_logs (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			slug VARCHAR(255) NOT NULL,
			ip_address VARCHAR(45),
			referrer TEXT,
			user_agent TEXT,
			accessed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id)
		) $charset;",
		"CREATE TABLE {$p}astute_redirect_visit_logs (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			redirect_id BIGINT(20) UNSIGNED NOT NULL,
			ip_address VARCHAR(45),
			referrer TEXT,
			user_agent TEXT,
			visited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY redirect_id (redirect_id)
		) $charset;",
		"CREATE TABLE {$p}astute_deleted_content (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			content_type VARCHAR(50) NOT NULL,
			old_slug VARCHAR(255) NOT NULL,
			title VARCHAR(255),
			deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			admin_user VARCHAR(60),
			redirect_created TINYINT(1) DEFAULT 0,
			PRIMARY KEY  (id)
		) $charset;",
		"CREATE TABLE {$p}astute_heading_issues (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT UNSIGNED NOT NULL,
			issue TEXT NOT NULL,
			found_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id)
		) $charset;",
		"CREATE TABLE {$p}astute_duplicate_h1s (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			h1_text TEXT NOT NULL,
			type VARCHAR(20) NOT NULL,
			ref_id BIGINT NOT NULL,
			taxonomy VARCHAR(50) DEFAULT NULL,
			title TEXT,
			url TEXT,
			edit_url TEXT,
			scanned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id)
		) $charset;",
		"CREATE TABLE {$p}astute_internal_link_issues (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			source_post_id BIGINT(20) UNSIGNED NOT NULL,
			link_url VARCHAR(2083) NOT NULL,
			link_text TEXT,
			status VARCHAR(30) NOT NULL DEFAULT 'ok',
			resolution_method VARCHAR(30) DEFAULT NULL,
			deleted_content_id BIGINT(20) UNSIGNED DEFAULT NULL,
			first_detected DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_checked DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			resolved_at DATETIME DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unique_source_url (source_post_id,link_url(191)),
			KEY status (status),
			KEY first_detected (first_detected)
		) $charset;",
		"CREATE TABLE {$p}astute_404_hits (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			url VARCHAR(500) NOT NULL,
			hit_count INT UNSIGNED NOT NULL DEFAULT 1,
			first_hit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			last_hit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			referrer VARCHAR(500) DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url (url(191))
		) $charset;",
	);

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	foreach ( $tables as $sql ) {
		dbDelta( $sql );
	}

	// The 404 monitor's own lazy guard checks this flag.
	update_option( 'astute_404_monitor_table_v1', 1 );
	update_option( 'astseo_db_version', ASTSEO_DB_VERSION );
}

/**
 * Re-runs the table setup after an update that changed a table, since
 * updates don't fire the activation hook.
 *
 * @return void
 */
function astseo_maybe_upgrade() {
	if ( get_option( 'astseo_db_version' ) !== ASTSEO_DB_VERSION ) {
		astseo_create_tables();
	}
}
add_action( 'admin_init', 'astseo_maybe_upgrade' );

/**
 * Activation: tables, defaults and the background scans.
 *
 * Defaults go in with add_option(), which leaves an existing value alone, so
 * a site coming back from Astute Pro keeps its settings.
 *
 * @return void
 */
function astseo_activate() {
	astseo_create_tables();

	// SEO titles and descriptions on, standing aside when another SEO plugin is active.
	add_option( 'astute_seo_enabled', 1 );
	add_option( 'astute_seo_conflict_mode', 'skip' );

	// Sitemap on; it stands down by itself when another sitemap plugin is active.
	add_option( 'astute_sitemap_enabled', 1 );
	add_option( 'astute_sitemap_mode', 'auto' );
	add_option( 'astute_sitemap_post_types', array( 'post', 'page' ) );
	add_option( 'astute_sitemap_taxonomies', array( 'category', 'post_tag' ) );
	add_option( 'astute_sitemap_include_images', 1 );
	add_option( 'astute_sitemap_max_urls', 1000 );
	add_option( 'astute_news_sitemap_enabled', 0 );

	// IndexNow sends URLs to an outside service, so it waits for the owner to switch it on.
	add_option( 'astute_indexnow_enabled', 0 );

	add_option( 'astute_heading_batch_size', 50 );
	add_option( 'astute_heading_scan_interval', 'hourly' );
	add_option( 'astute_heading_scan_offset', 0 );
	add_option( 'astute_ilc_batch_size', 50 );
	add_option( 'astute_ilc_scan_interval', 'hourly' );
	add_option( 'astute_ilc_scan_offset', 0 );

	foreach ( astseo_cron_hooks() as $hook ) {
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time(), 'hourly', $hook );
		}
	}

	if ( function_exists( 'astseo_sitemap_register_rewrites' ) ) {
		astseo_sitemap_register_rewrites();
	}
	astseo_llms_add_rewrite();
	flush_rewrite_rules();
}

/**
 * Deactivation: stops the background scans and drops the plugin's URLs.
 *
 * @return void
 */
function astseo_deactivate() {
	foreach ( astseo_cron_hooks() as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	wp_clear_scheduled_hook( 'astute_llms_rebuild_cron' );
	flush_rewrite_rules();
}

/**
 * The background scans this plugin schedules.
 *
 * @return string[]
 */
function astseo_cron_hooks() {
	return array( 'astute_heading_scan_cron', 'astute_duplicate_h1_cron', 'astute_ilc_scan_cron' );
}
