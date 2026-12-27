<?php
/**
 * 404 Error Monitor — admin UI.
 *
 * Displays the 404 hit log with sortable columns, pagination, search, and a
 * clear-log action. Renders the enable/disable toggle in the settings panel.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the 404 Monitor admin page.
 */
function astseo_404_monitor_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;

	$table  = $wpdb->prefix . 'astute_404_hits';
	$notice = '';

	// ── Handle save / clear ───────────────────────────────────────────────────

	if (
		isset( $_POST['astute_404_nonce'] ) &&
		wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['astute_404_nonce'] ) ), 'astute_404_save' )
		&& current_user_can( 'manage_options' )
	) {
		if ( isset( $_POST['astute_save_404_settings'] ) ) {
			$enabled = isset( $_POST['astute_404_monitor_enabled'] ) ? 1 : 0;
			update_option( 'astute_404_monitor_enabled', $enabled );

			$custom_patterns = isset( $_POST['astseo_404_ignore_patterns'] )
				? sanitize_textarea_field( wp_unslash( $_POST['astseo_404_ignore_patterns'] ) )
				: '';
			update_option( 'astute_404_ignore_patterns', $custom_patterns );

			$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'astute-seo' ) . '</p></div>';
		}

		if ( isset( $_POST['astute_clear_404_log'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "TRUNCATE TABLE `{$table}`" );
			$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( '404 log cleared.', 'astute-seo' ) . '</p></div>';
		}
	}

	// ── Query params ──────────────────────────────────────────────────────────

	$enabled         = (int) get_option( 'astute_404_monitor_enabled', 1 );
	$custom_patterns = (string) get_option( 'astute_404_ignore_patterns', '' );
	$per_page        = 25;
	$current_page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
	$offset          = ( $current_page - 1 ) * $per_page;
	$orderby         = isset( $_GET['orderby'] ) ? sanitize_key( $_GET['orderby'] ) : 'hit_count';
	$order           = ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
	$search          = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

	$allowed_orderby = array( 'url', 'hit_count', 'last_hit', 'first_hit' );
	if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
		$orderby = 'hit_count';
	}

	// ── Fetch rows ────────────────────────────────────────────────────────────

	$table_exists = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
	) === $table;

	$rows  = array();
	$total = 0;

	if ( $table_exists ) {
		if ( $search ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM `{$table}` WHERE url LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%'
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT url, hit_count, first_hit, last_hit, referrer FROM `{$table}` WHERE url LIKE %s ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					'%' . $wpdb->esc_like( $search ) . '%',
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT url, hit_count, first_hit, last_hit, referrer FROM `{$table}` ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}
	}

	$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

	// ── Column sort URL helper ────────────────────────────────────────────────

	$base_url = admin_url( 'admin.php?page=astute-404-monitor' );
	if ( $search ) {
		$base_url = add_query_arg( 's', rawurlencode( $search ), $base_url );
	}

	/**
	 * Returns a sortable column header link.
	 *
	 * @param string $col   Column key.
	 * @param string $label Column label.
	 * @return string HTML anchor.
	 */
	$col_link = function ( $col, $label ) use ( $base_url, $orderby, $order ) {
		$next_order = ( $orderby === $col && 'DESC' === $order ) ? 'asc' : 'desc';
		$arrow      = ( $orderby === $col ) ? ( 'DESC' === $order ? ' ▼' : ' ▲' ) : '';
		$url        = add_query_arg(
			array(
				'orderby' => $col,
				'order'   => $next_order,
			),
			$base_url
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . $arrow . '</a>';
	};

	?>
	<div class="wrap">
		<h1><?php esc_html_e( '404 Error Monitor', 'astute-seo' ); ?></h1>
		<?php echo wp_kses_post( $notice ); ?>

		<!-- Settings panel -->
		<form method="post" style="margin-bottom:20px;">
			<?php wp_nonce_field( 'astute_404_save', 'astute_404_nonce' ); ?>
			<table class="form-table" style="max-width:640px;">
				<tr>
					<th scope="row"><?php esc_html_e( 'Monitor Status', 'astute-seo' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="astute_404_monitor_enabled" value="1" <?php checked( $enabled, 1 ); ?>>
							<?php esc_html_e( 'Enable 404 logging', 'astute-seo' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When enabled, every 404 response is recorded in the database.', 'astute-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ignore Patterns', 'astute-seo' ); ?></th>
					<td>
						<textarea name="astseo_404_ignore_patterns" rows="4" class="large-text code" placeholder="wp-admin*&#10;*.php"><?php echo esc_textarea( $custom_patterns ); ?></textarea>
						<p class="description">
							<?php esc_html_e( 'One glob-ish pattern per line (use * as a wildcard). Matched case-insensitively against the 404 path and never logged.', 'astute-seo' ); ?>
							<?php esc_html_e( 'Always ignored: wp-admin*, wp-login*, wp-cron*, xmlrpc*, wp-content/*, wp-includes/*, favicon.ico, apple-touch-icon*, robots.txt, ads.txt, sitemap*.xml, *.php, *.env, .git/*, .well-known/*', 'astute-seo' ); ?>
						</p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<input type="submit" name="astute_save_404_settings" class="button-primary" value="<?php esc_attr_e( 'Save Settings', 'astute-seo' ); ?>">
			</p>
		</form>

		<!-- Search + Clear -->
		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
			<form method="get" style="display:flex;gap:6px;align-items:center;">
				<input type="hidden" name="page" value="astute-404-monitor">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Filter by URL…', 'astute-seo' ); ?>" style="width:260px;">
				<input type="submit" class="button" value="<?php esc_attr_e( 'Search', 'astute-seo' ); ?>">
				<?php if ( $search ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=astute-404-monitor' ) ); ?>" class="button"><?php esc_html_e( 'Clear', 'astute-seo' ); ?></a>
				<?php endif; ?>
			</form>
			<form method="post" onsubmit="return confirm('<?php esc_attr_e( 'Clear all 404 log entries?', 'astute-seo' ); ?>');">
				<?php wp_nonce_field( 'astute_404_save', 'astute_404_nonce' ); ?>
				<input type="submit" name="astute_clear_404_log" class="button" value="<?php esc_attr_e( 'Clear Log', 'astute-seo' ); ?>">
			</form>
		</div>

		<!-- Summary -->
		<p style="color:#555;font-size:13px;margin:0 0 10px;">
			<?php
			printf(
				/* translators: %d: total number of unique 404 URLs */
				esc_html__( '%d unique 404 URL(s) recorded.', 'astute-seo' ),
				(int) $total
			);
			?>
		</p>

		<!-- Data table -->
		<table class="wp-list-table widefat fixed striped" style="font-size:13px;">
			<thead>
				<tr>
					<th style="width:35%;"><?php echo wp_kses_post( $col_link( 'url', __( 'URL', 'astute-seo' ) ) ); ?></th>
					<th style="width:9%;text-align:right;"><?php echo wp_kses_post( $col_link( 'hit_count', __( 'Hits', 'astute-seo' ) ) ); ?></th>
					<th style="width:14%;"><?php echo wp_kses_post( $col_link( 'first_hit', __( 'First Hit', 'astute-seo' ) ) ); ?></th>
					<th style="width:14%;"><?php echo wp_kses_post( $col_link( 'last_hit', __( 'Last Hit', 'astute-seo' ) ) ); ?></th>
					<th><?php esc_html_e( 'Referrer', 'astute-seo' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="5" style="text-align:center;color:#888;padding:20px;">
							<?php esc_html_e( 'No 404 errors recorded yet.', 'astute-seo' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td style="word-break:break-all;">
								<a href="<?php echo esc_url( home_url( $row['url'] ) ); ?>" target="_blank" rel="noopener noreferrer">
									<?php echo esc_html( $row['url'] ); ?>
								</a>
								<br>
								<span style="font-size:11px;">
									<a href="
									<?php
									echo esc_url(
										add_query_arg(
											array(
												'page'    => 'astute-301-redirects',
												'astute_prefill_old_slug' => rawurlencode( $row['url'] ),
												'astute_prefill_type' => 'other',
												'section' => 'other',
											),
											admin_url( 'admin.php' )
										) . '#astute-add-redirect'
									);
									?>
												" style="color:#2271b1;"><?php esc_html_e( '+ Create redirect', 'astute-seo' ); ?></a>
								</span>
							</td>
							<td style="text-align:right;font-weight:600;"><?php echo esc_html( number_format_i18n( (int) $row['hit_count'] ) ); ?></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['first_hit'] ) ) ); ?></td>
							<td><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row['last_hit'] ) ) ); ?></td>
							<td style="word-break:break-all;">
								<?php if ( ! empty( $row['referrer'] ) ) : ?>
									<a href="<?php echo esc_url( $row['referrer'] ); ?>" target="_blank" rel="noopener noreferrer" style="font-size:12px;">
										<?php echo esc_html( $row['referrer'] ); ?>
									</a>
								<?php else : ?>
									<span style="color:#aaa;">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>

		<!-- Pagination -->
		<?php if ( $total_pages > 1 ) : ?>
			<div style="margin-top:14px;display:flex;gap:6px;align-items:center;">
				<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
					<?php if ( $p === $current_page ) : ?>
						<span style="padding:4px 10px;border:1px solid #2271b1;background:#2271b1;color:#fff;border-radius:3px;font-size:13px;"><?php echo esc_html( (string) $p ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( add_query_arg( 'paged', $p, $base_url ) ); ?>" style="padding:4px 10px;border:1px solid #c3c4c7;border-radius:3px;font-size:13px;color:#2271b1;"><?php echo esc_html( (string) $p ); ?></a>
					<?php endif; ?>
				<?php endfor; ?>
				<span style="font-size:12px;color:#555;">
					<?php
					printf(
						/* translators: 1: current page, 2: total pages */
						esc_html__( 'Page %1$d of %2$d', 'astute-seo' ),
						(int) $current_page,
						(int) $total_pages
					);
					?>
				</span>
			</div>
		<?php endif; ?>
	</div>
	<?php
}
