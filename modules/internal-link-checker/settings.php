<?php
/**
 * Internal Link Checker — settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Internal Link Checker settings form and handles POST saves.
 */
function astseo_ilc_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	if ( isset( $_POST['submit'] ) ) {
		check_admin_referer( 'astute_ilc_settings' );

		$batch_size    = isset( $_POST['batch_size'] ) ? intval( wp_unslash( $_POST['batch_size'] ) ) : 50;
		$scan_interval = isset( $_POST['scan_interval'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_interval'] ) ) : 'hourly';
		$http_head     = isset( $_POST['http_head_fallback'] ) ? 1 : 0;
		$max_head      = isset( $_POST['max_head_requests'] ) ? intval( wp_unslash( $_POST['max_head_requests'] ) ) : 10;
		$ignore        = isset( $_POST['ignore_patterns'] ) ? sanitize_textarea_field( wp_unslash( $_POST['ignore_patterns'] ) ) : '';

		update_option( 'astute_ilc_batch_size', max( 1, $batch_size ) );
		update_option( 'astute_ilc_scan_interval', $scan_interval );
		update_option( 'astute_ilc_http_head_fallback', $http_head );
		update_option( 'astute_ilc_max_head_requests', max( 1, $max_head ) );
		update_option( 'astute_ilc_ignore_patterns', $ignore );

		astseo_ilc_reschedule_cron();

		echo '<div class="updated"><p>' . esc_html__( 'Settings saved and cron rescheduled.', 'astute-seo' ) . '</p></div>';
	}

	$batch     = get_option( 'astute_ilc_batch_size', 50 );
	$interval  = get_option( 'astute_ilc_scan_interval', 'hourly' );
	$http_head = get_option( 'astute_ilc_http_head_fallback', 0 );
	$max_head  = get_option( 'astute_ilc_max_head_requests', 10 );
	$ignore    = get_option( 'astute_ilc_ignore_patterns', '' );
	$next_run  = wp_next_scheduled( 'astute_ilc_scan_cron' );

	echo '<div class="wrap"><h1>' . esc_html__( 'Internal Link Checker Settings', 'astute-seo' ) . '</h1>';
	echo '<form method="post">';
	wp_nonce_field( 'astute_ilc_settings' );
	echo '<table class="form-table">';

	// Batch size.
	echo '<tr><th scope="row">' . esc_html__( 'Batch size', 'astute-seo' ) . '</th><td>';
	echo '<input type="number" name="batch_size" value="' . esc_attr( (string) $batch ) . '" min="1" max="500" />';
	echo '<p class="description">' . esc_html__( 'Number of posts scanned per cron run.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Scan interval.
	echo '<tr><th scope="row">' . esc_html__( 'Scan interval', 'astute-seo' ) . '</th><td>';
	echo '<select name="scan_interval">';
	$available_intervals = array(
		'every5minutes'  => __( 'Every 5 Minutes', 'astute-seo' ),
		'every15minutes' => __( 'Every 15 Minutes', 'astute-seo' ),
		'every30minutes' => __( 'Every 30 Minutes', 'astute-seo' ),
		'hourly'         => __( 'Hourly', 'astute-seo' ),
		'twicedaily'     => __( 'Twice Daily', 'astute-seo' ),
		'daily'          => __( 'Daily', 'astute-seo' ),
		'weekly'         => __( 'Weekly', 'astute-seo' ),
	);
	foreach ( $available_intervals as $val => $label ) {
		echo '<option value="' . esc_attr( $val ) . '"' . selected( $interval, $val, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	echo '<p class="description">' . esc_html__( 'How often the scan should run.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// HTTP-HEAD fallback toggle.
	echo '<tr><th scope="row">' . esc_html__( 'HTTP-HEAD fallback', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="http_head_fallback" value="1"' . checked( $http_head, 1, false ) . '> ';
	echo esc_html__( 'Enable wp_remote_head() fallback when url_to_postid() returns 0', 'astute-seo' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'Issues an HTTP HEAD request for links that cannot be resolved locally. Use a low batch size when enabled.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Max HEAD requests per run.
	echo '<tr><th scope="row">' . esc_html__( 'Max HEAD requests / run', 'astute-seo' ) . '</th><td>';
	echo '<input type="number" name="max_head_requests" value="' . esc_attr( (string) $max_head ) . '" min="1" max="100" />';
	echo '<p class="description">' . esc_html__( 'Maximum HTTP HEAD requests issued per cron run (rate limit).', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Ignore patterns.
	echo '<tr><th scope="row">' . esc_html__( 'Ignore patterns', 'astute-seo' ) . '</th><td>';
	echo '<textarea name="ignore_patterns" rows="5" cols="50" class="large-text code">' . esc_textarea( (string) $ignore ) . '</textarea>';
	echo '<p class="description">' . esc_html__( 'One URL substring or glob pattern per line. Matching internal links will be skipped during the scan.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	echo '</table>';
	submit_button( esc_html__( 'Save Settings', 'astute-seo' ) );
	echo '</form>';

	if ( $next_run ) {
		$next_run_local = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_run ) );
		$tz_string      = get_option( 'timezone_string' );
		$gmt_offset     = get_option( 'gmt_offset' );
		$tz_display     = $tz_string ? $tz_string : 'UTC ' . ( $gmt_offset >= 0 ? '+' : '' ) . $gmt_offset;
		echo '<div style="margin-top:15px;"><strong>' . esc_html__( 'Next scheduled run:', 'astute-seo' ) . '</strong> '
			. esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $next_run_local ) ) )
			. ' <em>(' . esc_html( $tz_display ) . ')</em></div>';
	} else {
		echo '<div style="margin-top:15px;"><strong>' . esc_html__( 'Next scheduled run:', 'astute-seo' ) . '</strong> '
			. esc_html__( 'Not scheduled', 'astute-seo' ) . '</div>';
	}

	echo '</div>';
}
