<?php
/**
 * Removes Astute SEO's settings, tables and scheduled scans when the plugin
 * is deleted.
 *
 * Astute Pro uses the same settings and tables, so when Pro is
 * installed they are left for it. Per-post SEO titles, descriptions and
 * social fields are always kept: they are part of your content, and losing
 * them would change what search engines show for every post.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'astute_heading_scan_cron', 'astute_duplicate_h1_cron', 'astute_ilc_scan_cron', 'astute_llms_rebuild_cron' ) as $astseo_hook ) {
	wp_clear_scheduled_hook( $astseo_hook );
}
delete_option( 'astseo_db_version' );
delete_option( 'astseo_indexnow_last' );

if ( file_exists( WP_PLUGIN_DIR . '/astute-pro/astute-pro.php' ) || file_exists( WP_PLUGIN_DIR . '/astute-seo-toolkit/index.php' ) ) {
	return;
}

// The llms.txt file this plugin wrote at the site root, if it is still ours.
$astseo_llms = ABSPATH . 'llms.txt';
if ( is_file( $astseo_llms ) && md5_file( $astseo_llms ) === get_option( 'astute_llms_static_file' ) ) {
	wp_delete_file( $astseo_llms );
}

foreach ( array(
	'astute_404_ignore_patterns',
	'astute_404_monitor_enabled',
	'astute_404_monitor_table_v1',
	'astute_article_schema_enabled',
	'astute_article_schema_logo',
	'astute_article_schema_post_types',
	'astute_article_schema_type',
	'astute_breadcrumb_home_label',
	'astute_breadcrumb_schema_enabled',
	'astute_duplicate_h1_last_run',
	'astute_duplicate_h1_offset',
	'astute_duplicate_h1_total',
	'astute_heading_batch_size',
	'astute_heading_last_run',
	'astute_heading_scan_interval',
	'astute_heading_scan_offset',
	'astute_ilc_batch_size',
	'astute_ilc_enabled',
	'astute_ilc_http_head_fallback',
	'astute_ilc_ignore_patterns',
	'astute_ilc_last_scan',
	'astute_ilc_max_head_requests',
	'astute_ilc_scan_interval',
	'astute_ilc_scan_offset',
	'astute_indexnow_enabled',
	'astute_indexnow_key',
	'astute_llms_enabled',
	'astute_llms_intro',
	'astute_llms_max_items',
	'astute_llms_post_types',
	'astute_llms_static_file',
	'astute_llms_txt_cache',
	'astute_news_sitemap_enabled',
	'astute_news_sitemap_name',
	'astute_organization_schema',
	'astute_robots_txt_custom',
	'astute_seo_conflict_mode',
	'astute_seo_enabled',
	'astute_seo_home_description',
	'astute_seo_import_notice_dismissed',
	'astute_seo_title_sep',
	'astute_seo_title_template_category',
	'astute_seo_title_template_home',
	'astute_seo_title_template_page',
	'astute_seo_title_template_post',
	'astute_sitemap_enabled',
	'astute_sitemap_include_images',
	'astute_sitemap_max_urls',
	'astute_sitemap_mode',
	'astute_sitemap_post_types',
	'astute_sitemap_taxonomies',
	'astute_social_media_options',
	'astute_toc_collapsed_default',
	'astute_toc_collapsible',
	'astute_toc_enabled',
	'astute_toc_heading_levels_page',
	'astute_toc_heading_levels_post',
	'astute_toc_min_headings',
	'astute_toc_placement',
	'astute_toc_sticky',
	'astute_toc_title',
) as $astseo_option ) {
	delete_option( $astseo_option );
}

global $wpdb;
foreach ( array(
	'astute_bci_category_redirects',
	'astute_bci_redirect_logs',
	'astute_redirect_visit_logs',
	'astute_deleted_content',
	'astute_heading_issues',
	'astute_duplicate_h1s',
	'astute_internal_link_issues',
	'astute_404_hits',
) as $astseo_table ) {
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}{$astseo_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
}

