<?php
/**
 * Table of Contents — settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the TOC settings page and handles form saves.
 *
 * @return void
 */
function astseo_toc_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	if ( isset( $_POST['astute_toc_save'] ) ) {
		check_admin_referer( 'astute_toc_settings_save' );

		$enabled   = isset( $_POST['astute_toc_enabled'] ) ? 1 : 0;
		$placement = isset( $_POST['astute_toc_placement'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_toc_placement'] ) ) : 'inline';
		$placement = in_array( $placement, array( 'inline', 'widget' ), true ) ? $placement : 'inline';

		$title = isset( $_POST['astute_toc_title'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_toc_title'] ) ) : __( 'Table of Contents', 'astute-seo' );
		if ( '' === $title ) {
			$title = __( 'Table of Contents', 'astute-seo' );
		}

		$min = isset( $_POST['astute_toc_min_headings'] ) ? max( 1, intval( wp_unslash( $_POST['astute_toc_min_headings'] ) ) ) : 3;

		$valid    = array( 'h2', 'h3', 'h4' );
		$raw_post = isset( $_POST['astute_toc_levels_post'] )
			? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['astute_toc_levels_post'] ) )
			: array();
		$raw_page = isset( $_POST['astute_toc_levels_page'] )
			? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['astute_toc_levels_page'] ) )
			: array();

		$levels_post = array();
		foreach ( $raw_post as $l ) {
			if ( in_array( $l, $valid, true ) ) {
				$levels_post[] = $l;
			}
		}
		$levels_page = array();
		foreach ( $raw_page as $l ) {
			if ( in_array( $l, $valid, true ) ) {
				$levels_page[] = $l;
			}
		}
		if ( empty( $levels_post ) ) {
			$levels_post = array( 'h2', 'h3' );
		}
		if ( empty( $levels_page ) ) {
			$levels_page = array( 'h2', 'h3' );
		}

		$sticky            = isset( $_POST['astute_toc_sticky'] ) ? 1 : 0;
		$collapsible       = isset( $_POST['astute_toc_collapsible'] ) ? 1 : 0;
		$collapsed_default = isset( $_POST['astute_toc_collapsed_default'] ) ? 1 : 0;

		update_option( 'astute_toc_enabled', $enabled );
		update_option( 'astute_toc_placement', $placement );
		update_option( 'astute_toc_sticky', $sticky );
		update_option( 'astute_toc_title', $title );
		update_option( 'astute_toc_min_headings', $min );
		update_option( 'astute_toc_heading_levels_post', $levels_post );
		update_option( 'astute_toc_heading_levels_page', $levels_page );
		update_option( 'astute_toc_collapsible', $collapsible );
		update_option( 'astute_toc_collapsed_default', $collapsed_default );

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Table of Contents settings saved.', 'astute-seo' ) . '</p></div>';
	}

	// Load current values.
	$enabled           = (bool) get_option( 'astute_toc_enabled', 0 );
	$placement         = (string) get_option( 'astute_toc_placement', 'inline' );
	$title             = (string) get_option( 'astute_toc_title', __( 'Table of Contents', 'astute-seo' ) );
	$min               = (int) get_option( 'astute_toc_min_headings', 3 );
	$levels_post       = (array) get_option( 'astute_toc_heading_levels_post', array( 'h2', 'h3' ) );
	$levels_page       = (array) get_option( 'astute_toc_heading_levels_page', array( 'h2', 'h3' ) );
	$collapsible       = (bool) get_option( 'astute_toc_collapsible', false );
	$collapsed_default = (bool) get_option( 'astute_toc_collapsed_default', false );

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Table of Contents', 'astute-seo' ) . '</h1>';

	echo '<form method="post">';
	wp_nonce_field( 'astute_toc_settings_save' );

	echo '<table class="form-table">';

	// Enable toggle.
	echo '<tr><th scope="row">' . esc_html__( 'Enable TOC', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="astute_toc_enabled" value="1"' . checked( $enabled, true, false ) . '> ';
	echo esc_html__( 'Generate a Table of Contents for posts and pages', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	// Placement.
	echo '<tr><th scope="row">' . esc_html__( 'Placement', 'astute-seo' ) . '</th><td>';
	echo '<label style="display:block;margin-bottom:6px;"><input type="radio" name="astute_toc_placement" value="inline"' . checked( $placement, 'inline', false ) . '> ';
	echo esc_html__( 'Inline — prepended to the post content, below the title', 'astute-seo' ) . '</label>';
	echo '<label style="display:block;"><input type="radio" name="astute_toc_placement" value="widget"' . checked( $placement, 'widget', false ) . '> ';
	echo esc_html__( 'Sidebar Widget — place the "Astute TOC" widget via Appearance → Widgets', 'astute-seo' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'In widget mode, heading IDs are still injected into the content so anchor links work. The TOC itself is rendered by the widget.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Sticky widget.
	echo '<tr><th scope="row">' . esc_html__( 'Keep visible while scrolling', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="astute_toc_sticky" value="1"' . checked( (bool) get_option( 'astute_toc_sticky', 0 ), true, false ) . '> ';
	echo esc_html__( 'Pin the sidebar widget near the top of the screen as the reader scrolls, and highlight the section being read', 'astute-seo' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'Widget placement only. On narrow screens, where the sidebar sits below the article, the TOC stays a normal list.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// TOC title.
	echo '<tr><th scope="row">' . esc_html__( 'TOC title', 'astute-seo' ) . '</th><td>';
	echo '<input type="text" name="astute_toc_title" value="' . esc_attr( $title ) . '" class="regular-text">';
	echo '<p class="description">' . esc_html__( 'Heading shown above the list of links.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Minimum headings.
	echo '<tr><th scope="row">' . esc_html__( 'Minimum headings', 'astute-seo' ) . '</th><td>';
	echo '<input type="number" name="astute_toc_min_headings" value="' . esc_attr( (string) $min ) . '" min="1" max="20" style="width:70px;">';
	echo '<p class="description">' . esc_html__( 'Minimum number of matching headings before the TOC is shown. Default: 3.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Heading levels — Posts.
	echo '<tr><th scope="row">' . esc_html__( 'Default levels — Posts', 'astute-seo' ) . '</th><td>';
	foreach ( array( 'h2', 'h3', 'h4' ) as $level ) {
		echo '<label style="display:inline-block;margin-right:16px;">';
		echo '<input type="checkbox" name="astute_toc_levels_post[]" value="' . esc_attr( $level ) . '"' . checked( in_array( $level, $levels_post, true ), true, false ) . '> ';
		echo esc_html( strtoupper( $level ) );
		echo '</label>';
	}
	echo '<p class="description">' . esc_html__( 'Which heading levels to include in the TOC for posts. Can be overridden per post.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Heading levels — Pages.
	echo '<tr><th scope="row">' . esc_html__( 'Default levels — Pages', 'astute-seo' ) . '</th><td>';
	foreach ( array( 'h2', 'h3', 'h4' ) as $level ) {
		echo '<label style="display:inline-block;margin-right:16px;">';
		echo '<input type="checkbox" name="astute_toc_levels_page[]" value="' . esc_attr( $level ) . '"' . checked( in_array( $level, $levels_page, true ), true, false ) . '> ';
		echo esc_html( strtoupper( $level ) );
		echo '</label>';
	}
	echo '<p class="description">' . esc_html__( 'Which heading levels to include in the TOC for pages. Can be overridden per page.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	// Collapsible.
	echo '<tr><th scope="row">' . esc_html__( 'Collapsible', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="astute_toc_collapsible" value="1"' . checked( $collapsible, true, false ) . ' id="astute-toc-collapsible-toggle"> ';
	echo esc_html__( 'Show a toggle to expand/collapse the TOC', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	// Collapsed by default (shown only when collapsible is on, toggled by JS).
	echo '<tr id="astute-toc-collapsed-row" style="' . ( $collapsible ? '' : 'display:none;' ) . '">';
	echo '<th scope="row">' . esc_html__( 'Start collapsed', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" name="astute_toc_collapsed_default" value="1"' . checked( $collapsed_default, true, false ) . '> ';
	echo esc_html__( 'Render the TOC in the closed/collapsed state by default', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	echo '</table>';

	submit_button( esc_html__( 'Save Settings', 'astute-seo' ), 'primary', 'astute_toc_save' );
	echo '</form>';

	echo '<hr style="margin:32px 0 24px;">';
	echo '<h2 style="font-size:1rem;font-weight:600;">' . esc_html__( 'Per-post overrides', 'astute-seo' ) . '</h2>';
	echo '<p>' . esc_html__( 'Each post and page has a "Table of Contents" meta box in the editor sidebar. Use it to disable the TOC entirely for that item, or to override the heading levels independently of the site-wide defaults above.', 'astute-seo' ) . '</p>';

	echo '</div>';

	// Show/hide "Start collapsed" row based on collapsible checkbox.
	?>
	<?php wp_enqueue_script( 'astseo-toc-settings', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/toc-settings.js', array(), ASTSEO_VERSION, true ); ?>
	<?php
}
