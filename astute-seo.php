<?php
/**
 * Plugin Name:       Astute SEO – Meta Tags, XML Sitemap, Schema & 301 Redirects
 * Plugin URI:        https://writeandgrow.com/astute-seo/
 * Description:       Light SEO for WordPress: SEO titles and descriptions, social previews, XML sitemaps, IndexNow, schema, redirects, a 404 monitor and content checks, with settings imported from Yoast, Rank Math or All in One SEO.
 * Version:           0.1.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Write & Grow
 * Author URI:        https://writeandgrow.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       astute-seo
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ASTSEO_VERSION', '0.1.0' );
define( 'ASTSEO_FILE', __FILE__ );
define( 'ASTSEO_DIR', __DIR__ );

/**
 * Whether Astute Pro is active. Pro contains every feature of this
 * plugin, under the same settings, so running both would print every tag
 * twice. Pro (folder astute-pro, astute-seo-toolkit before 1.4.0) loads first, so its functions are
 * already defined when this file runs.
 *
 * @return bool
 */
function astseo_pro_active() {
	return function_exists( 'astute_seo_meta_render_settings_page' );
}

if ( astseo_pro_active() ) {
	add_action(
		'admin_notices',
		static function () {
			// Only on the Plugins screen, where it can be acted on.
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && 'plugins' === $screen->id && current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-info"><p>' . esc_html__( 'Astute SEO is standing down: Astute Pro on this site already includes the same SEO features and uses the same settings. You can deactivate Astute SEO.', 'astute-seo' ) . '</p></div>';
			}
		}
	);
	return;
}

require_once ASTSEO_DIR . '/includes/setup.php';
require_once ASTSEO_DIR . '/includes/admin.php';
require_once ASTSEO_DIR . '/includes/page-output.php';
require_once ASTSEO_DIR . '/includes/redirect-handler.php';

require_once ASTSEO_DIR . '/modules/seo-meta/init.php';
require_once ASTSEO_DIR . '/modules/social-meta/init.php';
require_once ASTSEO_DIR . '/modules/sitemap/init.php';
require_once ASTSEO_DIR . '/modules/indexnow/init.php';
require_once ASTSEO_DIR . '/modules/robots-txt/init.php';
require_once ASTSEO_DIR . '/modules/site-verification/init.php';
require_once ASTSEO_DIR . '/modules/llms-txt/llms-txt.php';
require_once ASTSEO_DIR . '/modules/article-schema/init.php';
require_once ASTSEO_DIR . '/modules/breadcrumb-schema/init.php';
require_once ASTSEO_DIR . '/modules/organization-schema/init.php';
require_once ASTSEO_DIR . '/modules/astute-301-redirect/loader.php';
require_once ASTSEO_DIR . '/modules/404-monitor/init.php';
require_once ASTSEO_DIR . '/modules/heading-analyzer/heading-analyzer.php';
require_once ASTSEO_DIR . '/modules/duplicate-h1-checker/duplicate-h1-checker.php';
require_once ASTSEO_DIR . '/modules/internal-link-checker/init.php';
require_once ASTSEO_DIR . '/modules/table-of-contents/init.php';
require_once ASTSEO_DIR . '/modules/seo-importer/init.php';

register_activation_hook( __FILE__, 'astseo_activate' );
register_deactivation_hook( __FILE__, 'astseo_deactivate' );
