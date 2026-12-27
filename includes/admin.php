<?php
/**
 * The Astute SEO admin menu, its overview page and the upgrade page.
 *
 * Screens keep the page slugs Astute Pro uses, so links between them
 * (and any bookmarks) stay the same after an upgrade.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Where the upgrade page sends people. */
const ASTSEO_PRO_URL = 'https://writeandgrow.com/astute-pro';

/**
 * Registers the menu. Priority 9 so the sitemap and verification modules,
 * which add their own items at 9 and 10, land under it.
 *
 * @return void
 */
function astseo_admin_menu() {
	$cap = 'manage_options';

	// A one-colour SVG, which WordPress recolours to match the admin colour scheme.
	$icon = 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( ASTSEO_DIR . '/assets/images/menu-icon.svg' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	add_menu_page( __( 'Astute SEO', 'astute-seo' ), __( 'Astute SEO', 'astute-seo' ), $cap, 'astute-seo', 'astseo_render_overview', $icon, 80 );
	add_submenu_page( 'astute-seo', __( 'Astute SEO', 'astute-seo' ), __( 'Overview', 'astute-seo' ), $cap, 'astute-seo', 'astseo_render_overview' );

	$pages = array(
		array( __( 'SEO Titles & Meta', 'astute-seo' ), 'astute-seo-settings', 'astseo_seo_meta_render_settings_page' ),
		array( __( 'Social Previews', 'astute-seo' ), 'social-media-settings', 'astseo_social_meta_render_settings' ),
		array( __( 'IndexNow', 'astute-seo' ), 'astute-indexnow', 'astseo_indexnow_render_page' ),
		array( __( 'Robots.txt', 'astute-seo' ), 'astute-robots-txt', 'astseo_robots_txt_render_page' ),
		array( __( 'llms.txt', 'astute-seo' ), 'astute-llms-txt', 'astseo_llms_settings_page' ),
		array( __( 'Article Schema', 'astute-seo' ), 'astute-article-schema', 'astseo_article_schema_render_page' ),
		array( __( 'Breadcrumb Schema', 'astute-seo' ), 'astute-breadcrumb-schema', 'astseo_breadcrumb_schema_render_page' ),
		array( __( 'Organization Schema', 'astute-seo' ), 'astute-organization-schema', 'astseo_org_schema_render_page' ),
		array( __( '301 Redirects', 'astute-seo' ), 'astute-301-redirects', 'astseo_render_301_redirect_ui' ),
		array( __( '404 Monitor', 'astute-seo' ), 'astute-404-monitor', 'astseo_404_monitor_render_page' ),
		array( __( 'Heading Issues', 'astute-seo' ), 'astute-heading-issues', 'astseo_heading_issues_page' ),
		array( __( 'Heading Scan Settings', 'astute-seo' ), 'astute-heading-settings', 'astseo_heading_settings_page' ),
		array( __( 'Duplicate H1s', 'astute-seo' ), 'astute-duplicate-h1s', 'astseo_render_duplicate_h1s_page' ),
		array( __( 'Internal Link Checker', 'astute-seo' ), 'astute-internal-link-checker', 'astseo_ilc_admin_page' ),
		array( __( 'Internal Link Settings', 'astute-seo' ), 'astute-internal-link-settings', 'astseo_ilc_settings_page' ),
		array( __( 'Table of Contents', 'astute-seo' ), 'astute-toc-settings', 'astseo_toc_render_settings_page' ),
		array( __( 'Import Settings', 'astute-seo' ), 'astute-seo-importer', 'astseo_seo_importer_render_page' ),
	);

	foreach ( $pages as $page ) {
		if ( function_exists( $page[2] ) ) {
			add_submenu_page( 'astute-seo', $page[0], $page[0], $cap, $page[1], $page[2] );
		}
	}
}
add_action( 'admin_menu', 'astseo_admin_menu', 9 );

/**
 * The upgrade item goes last, after the modules' own items.
 *
 * @return void
 */
function astseo_admin_menu_upgrade() {
	add_submenu_page( 'astute-seo', __( 'Upgrade to Pro', 'astute-seo' ), __( 'Upgrade to Pro', 'astute-seo' ), 'manage_options', 'astute-seo-pro', 'astseo_render_upgrade' );
}
add_action( 'admin_menu', 'astseo_admin_menu_upgrade', 99 );

/**
 * One line on the Plugins screen: Settings, beside Deactivate.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function astseo_plugin_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=astute-seo' ) ) . '">' . esc_html__( 'Settings', 'astute-seo' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( ASTSEO_FILE ), 'astseo_plugin_action_links' );

/**
 * The overview: what is on, what stood aside for another plugin, and where to go next.
 *
 * @return void
 */
function astseo_render_overview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$sitemap_url = home_url( '/sitemap.xml' );
	$rows        = array(
		array(
			__( 'SEO titles and descriptions', 'astute-seo' ),
			(bool) get_option( 'astute_seo_enabled', 0 ) && ! ( function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ),
			'astute-seo-settings',
			function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ? __( 'Standing aside: another SEO plugin prints the titles.', 'astute-seo' ) : '',
		),
		array( __( 'XML sitemap', 'astute-seo' ), (bool) get_option( 'astute_sitemap_enabled', 0 ), 'astute-sitemap', '' ),
		array( __( 'IndexNow', 'astute-seo' ), (bool) get_option( 'astute_indexnow_enabled', 0 ), 'astute-indexnow', '' ),
		array( __( 'Article schema', 'astute-seo' ), (bool) get_option( 'astute_article_schema_enabled', 0 ), 'astute-article-schema', '' ),
		array( __( 'Breadcrumb schema', 'astute-seo' ), (bool) get_option( 'astute_breadcrumb_schema_enabled', 1 ), 'astute-breadcrumb-schema', '' ),
		array( __( '404 monitor', 'astute-seo' ), (bool) get_option( 'astute_404_monitor_enabled', 1 ), 'astute-404-monitor', '' ),
		array( __( 'llms.txt', 'astute-seo' ), (bool) get_option( 'astute_llms_enabled', 0 ), 'astute-llms-txt', '' ),
		array( __( 'Table of contents', 'astute-seo' ), (bool) get_option( 'astute_toc_enabled', 0 ), 'astute-toc-settings', '' ),
	);
	?>
	<div class="wrap">
		<h1 style="margin-bottom:12px">
			<img src="<?php echo esc_url( plugins_url( 'assets/images/logo.webp', ASTSEO_FILE ) ); ?>" width="136" height="48" alt="<?php esc_attr_e( 'Astute SEO', 'astute-seo' ); ?>" style="display:block;height:48px;width:auto">
		</h1>
		<p><?php esc_html_e( 'SEO basics that keep your pages light. Moving from Yoast, Rank Math or All in One SEO? Bring your titles and descriptions across first:', 'astute-seo' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=astute-seo-importer' ) ); ?>"><?php esc_html_e( 'Import settings', 'astute-seo' ); ?></a>.</p>
		<table class="widefat striped" style="max-width:760px">
			<thead><tr><th><?php esc_html_e( 'Feature', 'astute-seo' ); ?></th><th><?php esc_html_e( 'Status', 'astute-seo' ); ?></th><th></th></tr></thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row[0] ); ?><?php echo $row[3] ? '<br><small>' . esc_html( $row[3] ) . '</small>' : ''; ?></td>
						<td><?php echo $row[1] ? '<span style="color:#008a20">' . esc_html__( 'On', 'astute-seo' ) . '</span>' : esc_html__( 'Off', 'astute-seo' ); ?></td>
						<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $row[2] ) ); ?>"><?php esc_html_e( 'Settings', 'astute-seo' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( get_option( 'astute_sitemap_enabled', 0 ) ) : ?>
			<p><?php esc_html_e( 'Your sitemap:', 'astute-seo' ); ?> <a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $sitemap_url ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * The upgrade page: what Astute Pro adds. Described here only, never
 * shown as locked features elsewhere in the plugin.
 *
 * @return void
 */
function astseo_render_upgrade() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$extras = array(
		__( 'Bulk SEO editor for titles and descriptions across hundreds of posts', 'astute-seo' ),
		__( 'Per-post schema types: FAQ, How-to, Product, Review, Event; local business and WooCommerce schema', 'astute-seo' ),
		__( 'Auto-linker, link suggestions and an external link tracker', 'astute-seo' ),
		__( 'Affiliate links: short /go/ links that count clicks, marked as sponsored, with a disclosure line', 'astute-seo' ),
		__( 'Readability, cornerstone and orphaned-content checks', 'astute-seo' ),
		__( 'AI crawler log and AI referral report', 'astute-seo' ),
		__( 'Everything in Astute Speed: critical CSS for every page type, image optimization, the first image loaded first', 'astute-seo' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Astute Pro', 'astute-seo' ); ?></h1>
		<p><?php esc_html_e( 'Astute Pro is the paid version of this plugin and of Astute Speed in one. It uses the same settings, so switching keeps everything you have set up here.', 'astute-seo' ); ?></p>
		<ul style="list-style:disc;padding-left:20px">
			<?php foreach ( $extras as $extra ) : ?>
				<li><?php echo esc_html( $extra ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p><a class="button button-primary" href="<?php echo esc_url( ASTSEO_PRO_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Astute Pro', 'astute-seo' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'Astute SEO stays free and complete on its own. Nothing here stops working if you don\'t upgrade.', 'astute-seo' ); ?></p>
	</div>
	<?php
}
