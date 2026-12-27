<?php
/**
 * Internal Link Checker — bootstrap.
 *
 * Loads sub-modules, registers cron schedules, and wires up the manual-scan
 * admin-post action.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/scan.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/settings.php';

// Register custom cron schedules (idempotent — only adds a key if absent).
add_filter(
	'cron_schedules', // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- short intervals registered for sites that need fast link checks
	function ( $schedules ) {
		$defaults = array(
			'every5minutes'  => array(
				'interval' => 300,
				'display'  => __( 'Every 5 Minutes', 'astute-seo' ),
			),
			'every15minutes' => array(
				'interval' => 900,
				'display'  => __( 'Every 15 Minutes', 'astute-seo' ),
			),
			'every30minutes' => array(
				'interval' => 1800,
				'display'  => __( 'Every 30 Minutes', 'astute-seo' ),
			),
			'weekly'         => array(
				'interval' => 604800,
				'display'  => __( 'Once Weekly', 'astute-seo' ),
			),
		);
		foreach ( $defaults as $key => $def ) {
			if ( ! isset( $schedules[ $key ] ) ) {
				$schedules[ $key ] = $def;
			}
		}
		return $schedules;
	}
);

add_action( 'astute_ilc_scan_cron', 'astseo_ilc_scan_batch' );

/**
 * Make sure the scan is actually scheduled.
 *
 * astseo_ilc_reschedule_cron() only ran when somebody saved the settings page,
 * so a site where nobody opened that screen never scanned at all — Golf Daily
 * RoundUp had the event, Tech World News did not, and neither site's owner
 * would have had any way to notice. Scheduling is not something to leave to a
 * visit.
 */
add_action(
	'init',
	static function () {
		if ( wp_next_scheduled( 'astute_ilc_scan_cron' ) ) {
			return;
		}
		if ( ! get_option( 'astute_ilc_enabled', 1 ) ) {
			return;
		}

		astseo_ilc_reschedule_cron();
	},
	20
);

/**
 * Clears the existing cron event and reschedules it at the saved interval.
 */
function astseo_ilc_reschedule_cron() {
	wp_clear_scheduled_hook( 'astute_ilc_scan_cron' );

	$interval  = get_option( 'astute_ilc_scan_interval', 'hourly' );
	$schedules = wp_get_schedules();

	if ( ! isset( $schedules[ $interval ] ) ) {
		$interval = 'hourly';
	}

	$start = time() + $schedules[ $interval ]['interval'];
	wp_schedule_event( $start, $interval, 'astute_ilc_scan_cron' );
}

// Manual scan trigger via admin-post (nonce verified below).
add_action(
	'admin_post_astute_ilc_manual_scan',
	function () {
		check_admin_referer( 'astute_ilc_manual_scan' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'astute-seo' ) );
		}

		astseo_ilc_scan_batch();

		$offset = (int) get_option( 'astute_ilc_scan_offset', 0 );
		if ( $offset > 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=astute-internal-link-checker&scan=running' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=astute-internal-link-checker&scan=done' ) );
		}
		exit;
	}
);
