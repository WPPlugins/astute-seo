<?php
/**
 * SEO Importer — admin page and AJAX migration handler.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Detection helpers ─────────────────────────────────────────────────────────

/**
 * Returns how many posts have data for a given meta key.
 * Result is cached for 5 minutes.
 *
 * @param string $meta_key The postmeta key to count.
 * @return int
 */
function astseo_seo_importer_count( $meta_key ) {
	$transient = 'astute_seo_count_' . md5( $meta_key );
	$cached    = get_transient( $transient );

	if ( false !== $cached ) {
		return (int) $cached;
	}

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- result cached in transient above
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
			$meta_key
		)
	);

	set_transient( $transient, $count, 5 * MINUTE_IN_SECONDS );
	return $count;
}

/**
 * Returns how many posts have data for any of the given meta keys.
 * Result is cached for 5 minutes.
 *
 * @param string[] $meta_keys Postmeta keys.
 * @return int
 */
function astseo_seo_importer_count_any( array $meta_keys ) {
	$transient = 'astute_seo_count_' . md5( implode( ',', $meta_keys ) );
	$cached    = get_transient( $transient );
	if ( false !== $cached ) {
		return (int) $cached;
	}
	global $wpdb;
	$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per key; result cached above.
	$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ( {$placeholders} ) AND meta_value != ''", $meta_keys ) );
	// phpcs:enable
	set_transient( $transient, $count, 5 * MINUTE_IN_SECONDS );
	return $count;
}

/**
 * Returns a summary of which importer sources have data available.
 *
 * @return array<string, int> Source slug => post count.
 */
function astseo_seo_importer_detect_sources() {
	return array(
		'yoast'    => astseo_seo_importer_count( astseo_seo_yoast_detect_key() ),
		'rankmath' => astseo_seo_importer_count_any( astseo_seo_rankmath_detect_keys() ),
		'aioseo'   => astseo_seo_aioseo_count(),
	);
}

// ── AJAX handler ──────────────────────────────────────────────────────────────

add_action(
	'wp_ajax_astute_seo_migrate',
	function () {
		check_ajax_referer( 'astute_seo_migrate', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}

		$source     = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$post_types = isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['post_types'] ) ) : array( 'post', 'page' );
		$overwrite  = isset( $_POST['overwrite'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['overwrite'] ) );
		$offset     = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$per_batch  = 50;

		$allowed_sources = array( 'yoast', 'rankmath', 'aioseo' );
		if ( ! in_array( $source, $allowed_sources, true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid source.' ) );
		}

		$allowed_types = array( 'post', 'page' );
		$post_types    = array_intersect( $post_types, $allowed_types );
		if ( empty( $post_types ) ) {
			$post_types = array( 'post', 'page' );
		}

		$query = new WP_Query(
			array(
				'post_type'      => array_values( $post_types ),
				'post_status'    => 'any',
				'posts_per_page' => $per_batch,
				'offset'         => $offset,
				'fields'         => 'ids',
				'no_found_rows'  => false,
			)
		);

		$counts = array(
			'migrated' => 0,
			'skipped'  => 0,
			'empty'    => 0,
			'error'    => 0,
		);

		foreach ( $query->posts as $post_id ) {
			$result = 'error';

			switch ( $source ) {
				case 'yoast':
					$result = astseo_seo_import_post_from_yoast( (int) $post_id, $overwrite );
					break;
				case 'rankmath':
					$result = astseo_seo_import_post_from_rankmath( (int) $post_id, $overwrite );
					break;
				case 'aioseo':
					$result = astseo_seo_import_post_from_aioseo( (int) $post_id, $overwrite );
					break;
			}

			if ( isset( $counts[ $result ] ) ) {
				++$counts[ $result ];
			} else {
				++$counts['error'];
			}
		}

		// Site-wide title settings come across once, with the first batch.
		if ( 'rankmath' === $source && 0 === $offset ) {
			astseo_seo_import_settings_from_rankmath();
		}
		if ( 'aioseo' === $source && 0 === $offset ) {
			astseo_seo_import_settings_from_aioseo();
		}

		$next_offset = $offset + $per_batch;
		$total       = (int) $query->found_posts;
		$done        = ( $next_offset >= $total );

		// Dismiss the admin import-reminder notice once the importer has run.
		if ( $done ) {
			update_option( 'astute_seo_import_notice_dismissed', 1 );
		}

		wp_send_json_success(
			array(
				'counts'      => $counts,
				'next_offset' => $done ? -1 : $next_offset,
				'total'       => $total,
				'done'        => $done,
			)
		);
	}
);

// ── Admin page render ─────────────────────────────────────────────────────────

/**
 * Renders the SEO Importer admin page.
 *
 * @return void
 */
function astseo_seo_importer_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$sources       = astseo_seo_importer_detect_sources();
	$has_any       = array_sum( $sources ) > 0;
	$migrate_nonce = wp_create_nonce( 'astute_seo_migrate' );

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'SEO Data Importer', 'astute-seo' ) . '</h1>';
	echo '<p>' . esc_html__( 'Copy your existing SEO data from Yoast SEO, Rank Math, or AIOSEO into Astute Pro. This is non-destructive — your original plugin data is not modified.', 'astute-seo' ) . '</p>';

	if ( ! $has_any ) {
		echo '<div class="notice notice-info"><p>';
		echo esc_html__( 'No data found for Yoast SEO, Rank Math, or AIOSEO. Nothing to import.', 'astute-seo' );
		echo '</p></div>';
		echo '</div>';
		return;
	}

	// Detection summary.
	echo '<h2>' . esc_html__( 'Detected Data', 'astute-seo' ) . '</h2>';
	echo '<table class="widefat fixed striped" style="max-width:500px;margin-bottom:20px;">';
	echo '<thead><tr><th>' . esc_html__( 'Plugin', 'astute-seo' ) . '</th><th>' . esc_html__( 'Posts with data', 'astute-seo' ) . '</th></tr></thead><tbody>';

	$labels = array(
		'yoast'    => 'Yoast SEO',
		'rankmath' => 'Rank Math',
		'aioseo'   => 'AIOSEO',
	);

	foreach ( $sources as $slug => $count ) {
		echo '<tr>';
		echo '<td>' . esc_html( $labels[ $slug ] ) . '</td>';
		echo '<td>';
		if ( $count > 0 ) {
			echo '<strong>' . esc_html( (string) $count ) . '</strong>';
		} else {
			echo '<span style="color:#999;">' . esc_html__( 'None', 'astute-seo' ) . '</span>';
		}
		echo '</td>';
		echo '</tr>';
	}

	echo '</tbody></table>';

	// Import form.
	echo '<h2>' . esc_html__( 'Run Import', 'astute-seo' ) . '</h2>';
	echo '<table class="form-table">';

	// Source.
	echo '<tr><th scope="row">' . esc_html__( 'Import from', 'astute-seo' ) . '</th><td>';
	foreach ( $sources as $slug => $count ) {
		if ( 0 === $count ) {
			continue;
		}
		echo '<label style="display:block;margin-bottom:6px;">';
		echo '<input type="radio" name="astute_importer_source" value="' . esc_attr( $slug ) . '" checked> ';
		echo esc_html( $labels[ $slug ] ) . ' <span style="color:#888;">(' . esc_html( (string) $count ) . ' ' . esc_html__( 'posts', 'astute-seo' ) . ')</span>';
		echo '</label>';
		break; // Pre-select first with data; JS handles the rest.
	}
	// Re-emit all for JS-based radio switching.
	foreach ( $sources as $slug => $count ) {
		echo '<label style="display:block;margin-bottom:6px;">';
		echo '<input type="radio" name="astute_importer_source" value="' . esc_attr( $slug ) . '"';
		if ( $count <= 0 ) {
			echo ' disabled';
		}
		echo '> ';
		echo esc_html( $labels[ $slug ] );
		if ( $count > 0 ) {
			echo ' <span style="color:#888;">(' . esc_html( (string) $count ) . ' ' . esc_html__( 'posts', 'astute-seo' ) . ')</span>';
		} else {
			echo ' <span style="color:#bbb;">(' . esc_html__( 'no data', 'astute-seo' ) . ')</span>';
		}
		echo '</label>';
	}
	echo '</td></tr>';

	// Post types.
	echo '<tr><th scope="row">' . esc_html__( 'Post types', 'astute-seo' ) . '</th><td>';
	echo '<label style="display:block;margin-bottom:6px;"><input type="checkbox" name="astute_importer_types[]" value="post" checked> ' . esc_html__( 'Posts', 'astute-seo' ) . '</label>';
	echo '<label><input type="checkbox" name="astute_importer_types[]" value="page" checked> ' . esc_html__( 'Pages', 'astute-seo' ) . '</label>';
	echo '</td></tr>';

	// Overwrite.
	echo '<tr><th scope="row">' . esc_html__( 'Overwrite existing data', 'astute-seo' ) . '</th><td>';
	echo '<label><input type="checkbox" id="astute_importer_overwrite" value="1"> ';
	echo esc_html__( 'Overwrite posts that already have Astute SEO data', 'astute-seo' ) . '</label>';
	echo '<p class="description">' . esc_html__( 'Default: skip posts that already have data in this plugin.', 'astute-seo' ) . '</p>';
	echo '</td></tr>';

	echo '</table>';

	// Progress area (hidden until import starts).
	echo '<div id="astute-importer-progress" style="display:none;max-width:600px;margin:16px 0;">';
	echo '<div style="background:#e0e0e0;border-radius:4px;height:20px;overflow:hidden;">';
	echo '<div id="astute-importer-bar" style="background:#2271b1;height:100%;width:0%;transition:width 0.3s;"></div>';
	echo '</div>';
	echo '<p id="astute-importer-status" style="margin:8px 0 0;"></p>';
	echo '</div>';

	// Results area.
	echo '<div id="astute-importer-results" style="display:none;max-width:600px;"></div>';

	// Start button.
	echo '<p><button type="button" id="astute-importer-start" class="button button-primary">' . esc_html__( 'Start Import', 'astute-seo' ) . '</button></p>';

	// Batched migration script (assets/admin/importer.js).
	?>
	<?php
	wp_enqueue_script( 'astseo-importer', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/importer.js', array(), ASTSEO_VERSION, true );
	wp_add_inline_script( 'astseo-importer', 'var astseoImporter = ' . wp_json_encode( array( 'nonce' => $migrate_nonce, 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	?>
	<?php

	echo '</div><!-- .wrap -->';
}
