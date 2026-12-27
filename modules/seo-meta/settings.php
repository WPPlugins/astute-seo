<?php
/**
 * SEO Meta — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the SEO Meta settings page and handles form saves.
 *
 * @return void
 */
function astseo_seo_meta_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	if ( isset( $_POST['astute_seo_meta_save'] ) ) {
		check_admin_referer( 'astute_seo_meta_settings_save' );

		update_option( 'astute_seo_enabled', isset( $_POST['astute_seo_enabled'] ) ? 1 : 0 );

		$conflict_mode = isset( $_POST['astute_seo_conflict_mode'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_seo_conflict_mode'] ) )
			: 'skip';
		update_option( 'astute_seo_conflict_mode', in_array( $conflict_mode, array( 'skip', 'force', 'astute' ), true ) ? $conflict_mode : 'skip' );

		$sep = isset( $_POST['astute_seo_title_sep'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_seo_title_sep'] ) )
			: '|';
		update_option( 'astute_seo_title_sep', '' !== $sep ? $sep : '|' );

		$templates = array(
			'astute_seo_title_template_post'     => '%title% %sep% %sitename%',
			'astute_seo_title_template_page'     => '%title% %sep% %sitename%',
			'astute_seo_title_template_category' => '%term% %sep% %sitename%',
			'astute_seo_title_template_home'     => '%sitename% %sep% %tagline%',
		);
		foreach ( $templates as $key => $default ) {
			$val = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
			update_option( $key, '' !== $val ? $val : $default );
		}

		$home_desc = isset( $_POST['astute_seo_home_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['astute_seo_home_description'] ) ) : '';
		update_option( 'astute_seo_home_description', $home_desc );
		update_option( 'astute_strip_category_base', isset( $_POST['astute_strip_category_base'] ) ? 1 : 0 );

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'SEO settings saved.', 'astute-seo' ) . '</p></div>';
	}

	// Load current values.
	$enabled       = (bool) get_option( 'astute_seo_enabled', 0 );
	$conflict_mode = (string) get_option( 'astute_seo_conflict_mode', 'skip' );
	$sep           = (string) get_option( 'astute_seo_title_sep', '|' );
	$tpl_post      = (string) get_option( 'astute_seo_title_template_post', '%title% %sep% %sitename%' );
	$tpl_page      = (string) get_option( 'astute_seo_title_template_page', '%title% %sep% %sitename%' );
	$tpl_category  = (string) get_option( 'astute_seo_title_template_category', '%term% %sep% %sitename%' );
	$tpl_home      = (string) get_option( 'astute_seo_title_template_home', '%sitename% %sep% %tagline%' );

	$other_active = astseo_seo_other_plugin_active();

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'SEO Settings', 'astute-seo' ) . '</h1>';

	if ( $other_active ) {
		echo '<div class="notice notice-warning"><p>';
		echo '<strong>' . esc_html__( 'Another SEO plugin detected.', 'astute-seo' ) . '</strong> ';
		echo esc_html__( 'Yoast SEO, Rank Math, or AIOSEO is active. Use the conflict mode setting below to control whether this plugin outputs its own title and meta tags.', 'astute-seo' );
		echo '</p></div>';
	}

	echo '<form method="post">';
	wp_nonce_field( 'astute_seo_meta_settings_save' );
	echo '<table class="form-table">';

	// Enable.
	echo '<tr><th scope="row">' . esc_html__( 'Enable SEO output', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="astute_seo_enabled" value="1"' . checked( $enabled, true, false ) . '> ';
	echo esc_html__( 'Output title, meta description, canonical, and robots meta tags', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	// Conflict mode.
	echo '<tr><th scope="row">' . esc_html__( 'Conflict mode', 'astute-seo' ) . '</th><td>';
	echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="astute_seo_conflict_mode" value="astute"' . checked( $conflict_mode, 'astute', false ) . '> ';
	echo esc_html__( 'Astute is in charge — if another SEO plugin is switched on, its tags are kept off the site (use once you have moved to Astute)', 'astute-seo' ) . '</label>';
	echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="astute_seo_conflict_mode" value="skip"' . checked( $conflict_mode, 'skip', false ) . '> ';
	echo esc_html__( 'Skip output when another SEO plugin is active (recommended while migrating)', 'astute-seo' ) . '</label>';
	echo '<label style="display:block;"><input type="radio" name="astute_seo_conflict_mode" value="force"' . checked( $conflict_mode, 'force', false ) . '> ';
	echo esc_html__( 'Always output, alongside the other plugin (both print their tags)', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	// Separator.
	echo '<tr><th scope="row">' . esc_html__( 'Title separator', 'astute-seo' ) . '</th><td>';
	echo '<input type="text" name="astute_seo_title_sep" value="' . esc_attr( $sep ) . '" style="width:60px;">';
	echo '<p class="description">' . esc_html__( 'Used as %sep% in title templates. Default: |', 'astute-seo' ) . '</p>'; // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment,WordPress.WP.I18n.OrderedPlaceholders -- %sep% is a template variable name, not a printf placeholder
	echo '</td></tr>';

	// Title templates.
	$template_rows = array(
		'astute_seo_title_template_post'     => array(
			'label'   => __( 'Post title template', 'astute-seo' ),
			'current' => $tpl_post,
		),
		'astute_seo_title_template_page'     => array(
			'label'   => __( 'Page title template', 'astute-seo' ),
			'current' => $tpl_page,
		),
		'astute_seo_title_template_category' => array(
			'label'   => __( 'Category/tag/archive title template', 'astute-seo' ),
			'current' => $tpl_category,
		),
		'astute_seo_title_template_home'     => array(
			'label'   => __( 'Home page title template', 'astute-seo' ),
			'current' => $tpl_home,
		),
	);

	foreach ( $template_rows as $option_key => $row ) {
		echo '<tr><th scope="row">' . esc_html( $row['label'] ) . '</th><td>';
		echo '<input type="text" name="' . esc_attr( $option_key ) . '" value="' . esc_attr( $row['current'] ) . '" class="regular-text">';
		echo '</td></tr>';
	}

	echo '<tr><th scope="row">' . esc_html__( 'Category base', 'astute-seo' ) . '</th><td><label>';
	echo '<input type="checkbox" name="astute_strip_category_base" value="1"' . checked( (bool) get_option( 'astute_strip_category_base', 0 ), true, false ) . '> ';
	echo esc_html__( 'Remove "/category/" from category URLs (e.g. /news/ instead of /category/news/). Old addresses redirect.', 'astute-seo' );
	echo '</label></td></tr>';

	echo '<tr><th scope="row">' . esc_html__( 'Home page description', 'astute-seo' ) . '</th><td>';
	echo '<textarea name="astute_seo_home_description" rows="2" class="large-text">' . esc_textarea( (string) get_option( 'astute_seo_home_description', '' ) ) . '</textarea>';
	echo '<p class="description">' . esc_html__( 'Used when the home page lists your latest posts. A static home page uses its own SEO description.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	echo '</table>';

	echo '<p class="description" style="max-width:600px;margin:8px 0 20px;">';
	// phpcs:disable WordPress.WP.I18n -- %title% etc. are custom template variable names, not printf placeholders
	echo esc_html__( 'Available variables: %title%, %sitename%, %tagline%, %sep%, %term% (archive name), %page% (pagination).', 'astute-seo' );
	// phpcs:enable WordPress.WP.I18n
	echo ' ' . esc_html__( 'Individual posts and pages can override their title and description via the SEO sidebar panel in the block editor.', 'astute-seo' );
	echo '</p>';

	submit_button( esc_html__( 'Save Settings', 'astute-seo' ), 'primary', 'astute_seo_meta_save' );
	echo '</form>';
	echo '</div>';
}
