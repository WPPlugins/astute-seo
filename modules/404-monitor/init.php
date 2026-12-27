<?php
/**
 * 404 Error Monitor — bootstrap.
 *
 * Registers the lazy-creation guard for the {prefix}astute_404_hits table and
 * the front-end hook that logs every 404 request.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/detect.php';
require_once __DIR__ . '/admin.php';

/**
 * Creates the 404 hits table on the first admin load after activation.
 *
 * Checks for the sentinel option before running so the dbDelta call only
 * fires once, keeping repeated admin_init invocations fast.
 *
 * @since 1.0.0
 * @return void
 */
function astseo_404_monitor_maybe_create_table() {
	if ( get_option( 'astute_404_monitor_table_v1' ) ) {
		return;
	}

	global $wpdb;

	$charset = $wpdb->get_charset_collate();
	$table   = $wpdb->prefix . 'astute_404_hits';

	$sql = "CREATE TABLE IF NOT EXISTS $table (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		url VARCHAR(500) NOT NULL,
		hit_count INT UNSIGNED NOT NULL DEFAULT 1,
		first_hit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		last_hit DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		referrer VARCHAR(500) DEFAULT NULL,
		PRIMARY KEY (id),
		UNIQUE KEY url (url(191))
	) $charset;";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange

	update_option( 'astute_404_monitor_table_v1', 1 );
}
add_action( 'admin_init', 'astseo_404_monitor_maybe_create_table' );

/**
 * Logs a 404 response to the custom hits table.
 *
 * Uses INSERT … ON DUPLICATE KEY UPDATE so that repeated hits to the same URL
 * increment hit_count and refresh last_hit rather than inserting duplicate rows.
 * Returns early when monitoring is disabled via the admin toggle.
 *
 * @since 1.0.0
 * @return void
 */
function astseo_404_monitor_log() {
	if ( ! is_404() ) {
		return;
	}

	if ( ! get_option( 'astute_404_monitor_enabled', 1 ) ) {
		return;
	}

	global $wpdb;

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- REQUEST_URI is always set in WordPress.
	$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
	$request     = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	$relative    = astseo_404_relative_path( $request, (string) wp_parse_url( home_url(), PHP_URL_PATH ) );

	if ( astseo_404_should_ignore( $relative, astseo_404_ignore_patterns() ) ) {
		return;
	}

	// Stored relative to the home URL, as redirects are, so the log's links and "Create redirect" work in a subfolder too.
	$path = substr( '/' . $relative . ( '/' === substr( $request, -1 ) ? '/' : '' ), 0, 500 );

	$referrer = isset( $_SERVER['HTTP_REFERER'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 500 )
		: '';

	$table = $wpdb->prefix . 'astute_404_hits';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO `{$table}` (url, referrer, hit_count, first_hit, last_hit) VALUES (%s, %s, 1, NOW(), NOW()) ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_hit = NOW(), referrer = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$path,
			$referrer,
			$referrer
		)
	);
}
add_action( 'template_redirect', 'astseo_404_monitor_log' );
