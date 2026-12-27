<?php
/**
 * Internal Link Checker — admin issues page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Internal Link Checker admin page: summary card and issues table.
 */
function astseo_ilc_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	global $wpdb;
	$table     = $wpdb->prefix . 'astute_internal_link_issues';
	$del_table = $wpdb->prefix . 'astute_deleted_content';

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Internal Link Checker', 'astute-seo' ) . '</h1>';

	// Status message set by the admin-post redirect.
	$scan_status = isset( $_GET['scan'] ) ? sanitize_text_field( wp_unslash( $_GET['scan'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status param set by wp_safe_redirect after admin_post handler

	if ( 'running' === $scan_status ) {
		echo '<div class="notice notice-info"><p>'
			. esc_html__( 'Scan in progress… this page will refresh until the scan is complete.', 'astute-seo' )
			. '</p></div>';
		echo '<meta http-equiv="refresh" content="20;url=' . esc_url( admin_url( 'admin-post.php?action=astute_ilc_manual_scan' ) ) . '">';
	}
	if ( 'done' === $scan_status ) {
		echo '<div class="notice notice-success"><p>'
			. esc_html__( 'Scan completed successfully.', 'astute-seo' )
			. '</p></div>';
	}

	// Summary card.

	$cache_group      = 'astute_ilc';
	$cache_key_totals = 'astute_ilc_totals';
	$totals           = wp_cache_get( $cache_key_totals, $cache_group );
	if ( false === $totals ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- aggregate stats on custom table; $table is safe from $wpdb->prefix
		$totals = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM `{$table}` GROUP BY status", OBJECT_K );
		wp_cache_set( $cache_key_totals, $totals, $cache_group, MINUTE_IN_SECONDS );
	}

	$total_issues = 0;
	foreach ( (array) $totals as $row ) {
		$total_issues += (int) $row->cnt;
	}
	$broken_count  = isset( $totals['broken'] ) ? (int) $totals['broken']->cnt : 0;
	$gone_count    = isset( $totals['410'] ) ? (int) $totals['410']->cnt : 0;
	$redir_missing = isset( $totals['redirect_target_missing'] ) ? (int) $totals['redirect_target_missing']->cnt : 0;
	$ok_count      = isset( $totals['ok'] ) ? (int) $totals['ok']->cnt : 0;

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table safe from $wpdb->prefix
	$posts_scanned     = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT source_post_id) FROM `{$table}`" );
	$last_scan         = get_option( 'astute_ilc_last_scan', '' );
	$last_scan_display = $last_scan
		? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $last_scan ) )
		: __( 'Never', 'astute-seo' );

	echo '<div class="notice notice-info" style="margin:20px 0;">';
	echo '<h2 style="margin-top:0;">' . esc_html__( 'Summary', 'astute-seo' ) . '</h2>';
	echo '<p><strong>' . esc_html__( 'Total issues:', 'astute-seo' ) . '</strong> ' . esc_html( (string) $total_issues ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Broken:', 'astute-seo' ) . '</strong> ' . esc_html( (string) $broken_count ) . '</p>';
	echo '<p><strong>' . esc_html__( '410 Gone:', 'astute-seo' ) . '</strong> ' . esc_html( (string) $gone_count ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Redirect target missing:', 'astute-seo' ) . '</strong> ' . esc_html( (string) $redir_missing ) . '</p>';
	echo '<p><strong>' . esc_html__( 'OK (resolved):', 'astute-seo' ) . '</strong> ' . esc_html( (string) $ok_count ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Posts scanned:', 'astute-seo' ) . '</strong> ' . esc_html( (string) $posts_scanned ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Last scan:', 'astute-seo' ) . '</strong> ' . esc_html( $last_scan_display ) . '</p>';
	echo '</div>';

	// Scan trigger — plain link, nonce embedded in URL via wp_nonce_url.
	echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=astute_ilc_manual_scan' ), 'astute_ilc_manual_scan' ) ) . '" class="button button-primary">'
		. esc_html__( 'Run Scan Now', 'astute-seo' ) . '</a></p>';

	// Issues table.

	$status_filter = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter param

	$allowed_orderby = array( 'first_detected', 'last_checked', 'status' );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sort param
	$raw_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
	$orderby     = in_array( $raw_orderby, $allowed_orderby, true ) ? $raw_orderby : 'first_detected';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sort param
	$order = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'ASC' : 'DESC';

	$per_page = 25;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination param
	$current_page = max( 1, isset( $_GET['paged'] ) ? intval( $_GET['paged'] ) : 1 );
	$offset       = ( $current_page - 1 ) * $per_page;

	// Status filter form.
	echo '<form method="get" style="margin-bottom:12px;">';
	echo '<input type="hidden" name="page" value="astute-internal-link-checker">';
	echo '<label for="astute-ilc-status">' . esc_html__( 'Filter by status:', 'astute-seo' ) . ' </label>';
	echo '<select id="astute-ilc-status" name="status" onchange="this.form.submit()">';
	$status_opts = array(
		''                        => __( 'All', 'astute-seo' ),
		'broken'                  => __( 'Broken', 'astute-seo' ),
		'410'                     => __( '410 Gone', 'astute-seo' ),
		'redirect_target_missing' => __( 'Redirect target missing', 'astute-seo' ),
		'ok'                      => __( 'OK', 'astute-seo' ),
	);
	foreach ( $status_opts as $val => $label ) {
		echo '<option value="' . esc_attr( $val ) . '"' . selected( $status_filter, $val, false ) . '>'
			. esc_html( $label ) . '</option>';
	}
	echo '</select></form>';

	// Count and fetch rows.
	if ( $status_filter ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table safe from $wpdb->prefix; WHERE clause prepared
		$total_items = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$table}` WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status_filter
			)
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table/$orderby/$order safe; values whitelisted above
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE status = %s ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$status_filter,
				$per_page,
				$offset
			)
		);
	} else {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table safe from $wpdb->prefix
		$total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table/$orderby/$order safe; $orderby whitelisted above
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$per_page,
				$offset
			)
		);
	}

	$total_pages = (int) ceil( $total_items / $per_page );

	if ( empty( $results ) ) {
		echo '<p>' . esc_html__( 'No internal link issues found yet. Run a scan to populate the table.', 'astute-seo' ) . '</p>';
		echo '</div>';
		return;
	}

	// Batch-load deleted_content rows referenced by this page to avoid N+1 queries.
	$dc_ids              = array_filter( array_unique( array_column( $results, 'deleted_content_id' ) ) );
	$deleted_content_map = array();

	if ( ! empty( $dc_ids ) ) {
		$cache_key_dc = 'astute_ilc_dc_' . md5( implode( ',', $dc_ids ) );
		$cached_dc    = wp_cache_get( $cache_key_dc, $cache_group );
		if ( false === $cached_dc ) {
			$placeholders = implode( ',', array_fill( 0, count( $dc_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $del_table safe; placeholders generated from count
			$dc_rows = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->prepare(
					"SELECT id, content_type, old_slug FROM `{$del_table}` WHERE id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is built from array_fill('%d')
					...$dc_ids
				)
			);
			if ( $dc_rows ) {
				foreach ( $dc_rows as $dc_row ) {
					$deleted_content_map[ (int) $dc_row->id ] = $dc_row;
				}
			}
			wp_cache_set( $cache_key_dc, $deleted_content_map, $cache_group, MINUTE_IN_SECONDS );
		} else {
			$deleted_content_map = $cached_dc;
		}
	}

	// Sort URL helper.
	$base_url = admin_url( 'admin.php?page=astute-internal-link-checker' );
	if ( $status_filter ) {
		$base_url = add_query_arg( 'status', $status_filter, $base_url );
	}
	$make_sort_url = function ( $col ) use ( $base_url, $orderby, $order ) {
		$new_order = ( $orderby === $col && 'ASC' === $order ) ? 'desc' : 'asc';
		return add_query_arg(
			array(
				'orderby' => $col,
				'order'   => $new_order,
			),
			$base_url
		);
	};

	// Pre-fill type mapping mirrors the existing deleted-content notice in ui.php.
	$prefill_types = array(
		'category' => 'other',
		'post'     => 'post',
		'page'     => 'page',
	);

	$status_labels = array(
		'ok'                      => __( 'OK', 'astute-seo' ),
		'broken'                  => __( 'Broken', 'astute-seo' ),
		'410'                     => __( '410 Gone', 'astute-seo' ),
		'redirect_target_missing' => __( 'Redirect target missing', 'astute-seo' ),
	);

	echo '<div style="overflow-x:auto;">';
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th>' . esc_html__( 'Source post', 'astute-seo' ) . '</th>';
	echo '<th>' . esc_html__( 'Link text', 'astute-seo' ) . '</th>';
	echo '<th>' . esc_html__( 'Target URL', 'astute-seo' ) . '</th>';
	echo '<th><a href="' . esc_url( $make_sort_url( 'status' ) ) . '">' . esc_html__( 'Status', 'astute-seo' ) . '</a></th>';
	echo '<th><a href="' . esc_url( $make_sort_url( 'first_detected' ) ) . '">' . esc_html__( 'First detected', 'astute-seo' ) . '</a></th>';
	echo '<th><a href="' . esc_url( $make_sort_url( 'last_checked' ) ) . '">' . esc_html__( 'Last checked', 'astute-seo' ) . '</a></th>';
	echo '<th>' . esc_html__( 'Actions', 'astute-seo' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $results as $row ) {
		$source_edit_url = get_edit_post_link( (int) $row->source_post_id );
		$source_title    = get_the_title( (int) $row->source_post_id );
		$status_label    = isset( $status_labels[ $row->status ] ) ? $status_labels[ $row->status ] : esc_html( $row->status );

		echo '<tr>';
		echo '<td><a href="' . esc_url( (string) $source_edit_url ) . '">' . esc_html( $source_title ) . '</a></td>';
		echo '<td>' . esc_html( $row->link_text ) . '</td>';
		echo '<td><a href="' . esc_url( $row->link_url ) . '" target="_blank">' . esc_html( $row->link_url ) . '</a></td>';
		echo '<td>' . esc_html( $status_label ) . '</td>';
		echo '<td>' . esc_html( $row->first_detected ) . '</td>';
		echo '<td>' . esc_html( $row->last_checked ) . '</td>';
		echo '<td>';

		$dc_id = (int) $row->deleted_content_id;
		if ( $dc_id && isset( $deleted_content_map[ $dc_id ] ) ) {
			$deleted      = $deleted_content_map[ $dc_id ];
			$prefill_type = isset( $prefill_types[ $deleted->content_type ] ) ? $prefill_types[ $deleted->content_type ] : 'other';
			$redirect_url = add_query_arg(
				array(
					'page'                    => 'astute-301-redirect',
					'astute_prefill_old_slug' => rawurlencode( $deleted->old_slug ),
					'astute_prefill_type'     => $prefill_type,
					'astute_deleted_id'       => (int) $deleted->id,
				),
				admin_url( 'admin.php' )
			);
			echo '<a href="' . esc_url( $redirect_url ) . '" class="button button-small">'
				. esc_html__( 'Create 301 Redirect Now', 'astute-seo' ) . '</a>';
		} elseif ( 'broken' === $row->status ) {
			echo '<a href="' . esc_url( (string) $source_edit_url ) . '" class="button button-small">'
				. esc_html__( 'Edit source post', 'astute-seo' ) . '</a>';
		}

		echo '</td>';
		echo '</tr>';
	}

	echo '</tbody></table></div>';

	// Pagination.
	if ( $total_pages > 1 ) {
		echo '<div class="tablenav"><div class="tablenav-pages">';
		echo '<span class="displaying-num">' . esc_html(
			sprintf(
				// translators: %s: formatted item count.
				_n( '%s item', '%s items', $total_items, 'astute-seo' ),
				number_format_i18n( $total_items )
			)
		) . '</span>';
		$pagination = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'prev_text' => __( '&laquo;', 'astute-seo' ),
				'next_text' => __( '&raquo;', 'astute-seo' ),
				'total'     => $total_pages,
				'current'   => $current_page,
				'type'      => 'plain',
				'end_size'  => 1,
				'mid_size'  => 1,
			)
		);
		if ( $pagination ) {
			echo '<span class="pagination-links">' . wp_kses_post( $pagination ) . '</span>';
		}
		echo '</div></div>';
	}

	echo '</div>';
}
