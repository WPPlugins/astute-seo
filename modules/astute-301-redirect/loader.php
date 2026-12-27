<?php
/**
 * 301 Redirect Manager — module loader.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'admin-ui.php';
require_once plugin_dir_path( __FILE__ ) . 'export.php';
require_once plugin_dir_path( __FILE__ ) . 'redirect-import.php';

// Redirect logic is handled by the main redirect handler in includes/redirect-handler.php.
// This prevents conflicts between multiple redirect handlers.

if ( function_exists( 'astseo_redirect_export_handler' ) ) {
	add_action( 'admin_post_astute_redirect_export', 'astseo_redirect_export_handler' );
}

if ( function_exists( 'astseo_redirect_import_preview_handler' ) ) {
	add_action( 'admin_post_astute_redirect_import_preview', 'astseo_redirect_import_preview_handler' );
}

if ( function_exists( 'astseo_redirect_import_confirm_handler' ) ) {
	add_action( 'admin_post_astute_redirect_import_confirm', 'astseo_redirect_import_confirm_handler' );
}
