<?php
/**
 * 301 Redirect Manager — admin UI.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clears the 301 redirect cache groups from object cache.
 *
 * @since 1.0.0
 * @return void
 */
function astseo_clear_301_redirect_cache() {
	wp_cache_delete( 'astute_301_redirects', 'astute_seo_toolkit' );
	wp_cache_delete( 'astute_301_all_redirects', 'astute_seo_toolkit' );
}

/**
 * Renders the full 301 Redirect Manager admin page.
 *
 * @since 1.0.0
 * @return void
 */
function astseo_render_301_redirect_ui() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	global $wpdb;
	$table = $wpdb->prefix . 'astute_bci_category_redirects';

	// Pre-fill params set by the deleted-content admin notice button.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pre-fill params from notice link
	$prefill_old_slug = isset( $_GET['astute_prefill_old_slug'] ) ? sanitize_text_field( wp_unslash( $_GET['astute_prefill_old_slug'] ) ) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$prefill_type = isset( $_GET['astute_prefill_type'] ) ? sanitize_text_field( wp_unslash( $_GET['astute_prefill_type'] ) ) : 'other';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$deleted_id = isset( $_GET['astute_deleted_id'] ) ? intval( $_GET['astute_deleted_id'] ) : 0;
	if ( ! $deleted_id && isset( $_POST['astute_deleted_id'] ) ) {
		$deleted_id = intval( $_POST['astute_deleted_id'] );
	}

	// Active section tab.
	$valid_sections = array( 'post', 'page', 'category', 'other' );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab navigation param
	$active_section = isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : 'post';
	if ( ! in_array( $active_section, $valid_sections, true ) ) {
		$active_section = 'post';
	}

	// ── Handle delete redirect ────────────────────────────────────────────────
	$del_nonce = isset( $_POST['delete_redirect_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['delete_redirect_nonce'] ) ) : '';
	if ( $del_nonce && wp_verify_nonce( $del_nonce, 'delete_301_redirect_action' ) ) {
		$redirect_id = isset( $_POST['redirect_id'] ) ? intval( $_POST['redirect_id'] ) : 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- write to custom table
		$result = $wpdb->delete( $table, array( 'id' => $redirect_id ) );
		if ( $result ) {
			// Also purge visit logs for this redirect.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- write to custom table
			$wpdb->delete( $wpdb->prefix . 'astute_redirect_visit_logs', array( 'redirect_id' => $redirect_id ) );
			astseo_clear_301_redirect_cache();
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Redirect deleted successfully.', 'astute-seo' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Failed to delete redirect.', 'astute-seo' ) . '</p></div>';
		}
	}

	// ── Handle add-redirect form submission ───────────────────────────────────
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['astute_301_old_slug'], $_POST['astute_301_new_slug'] ) ) {
		check_admin_referer( 'astute_301_redirect_save' );

		$old_slug   = sanitize_text_field( wp_unslash( $_POST['astute_301_old_slug'] ) );
		$new_slug   = sanitize_text_field( wp_unslash( $_POST['astute_301_new_slug'] ) );
		$type       = sanitize_text_field( wp_unslash( $_POST['astute_redirect_type'] ?? 'other' ) );
		$admin_user = wp_get_current_user()->user_login;

		if ( ! empty( $old_slug ) && ! empty( $new_slug ) ) {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` WHERE old_slug = %s", $old_slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			if ( $existing ) {
				astseo_clear_301_redirect_cache();
				echo '<div class="notice notice-error"><p>' . esc_html__( 'A redirect for this old URL already exists.', 'astute-seo' ) . '</p></div>';
			} else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom redirects table
				$wpdb->insert(
					$table,
					array(
						'old_slug'      => $old_slug,
						'new_slug'      => $new_slug,
						'type'          => $type,
						'admin_user'    => $admin_user,
						'created_at'    => current_time( 'mysql' ),
						'hit_count'     => 0,
						'last_accessed' => null,
					)
				);
				astseo_clear_301_redirect_cache();

				if ( $deleted_id > 0 ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- update custom deleted_content table to mark redirect created
					$wpdb->update(
						$wpdb->prefix . 'astute_deleted_content',
						array( 'redirect_created' => 1 ),
						array( 'id' => $deleted_id ),
						array( '%d' ),
						array( '%d' )
					);
				}

				echo '<div class="notice notice-success"><p>' . esc_html__( 'Redirect added successfully.', 'astute-seo' ) . '</p></div>';
				// Switch to the tab matching the type just saved.
				$active_section = in_array( $type, $valid_sections, true ) ? $type : 'other';
			}
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Please provide both old and new URLs.', 'astute-seo' ) . '</p></div>';
		}
	}

	// ── Fetch all redirects and group by type ─────────────────────────────────
	$all_redirects = wp_cache_get( 'astute_301_all_redirects', 'astute_seo_toolkit' );
	if ( false === $all_redirects ) {
		$all_redirects = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY hit_count DESC, last_accessed DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reads all redirects; result cached immediately below
		wp_cache_set( 'astute_301_all_redirects', $all_redirects, 'astute_seo_toolkit', 30 * MINUTE_IN_SECONDS );
	}

	$groups = array(
		'post'     => array(),
		'page'     => array(),
		'category' => array(),
		'other'    => array(),
	);
	foreach ( (array) $all_redirects as $r ) {
		$key              = in_array( $r->type, $valid_sections, true ) ? $r->type : 'other';
		$groups[ $key ][] = $r;
	}

	$section_labels = array(
		'post'     => __( 'Posts', 'astute-seo' ),
		'page'     => __( 'Pages', 'astute-seo' ),
		'category' => __( 'Categories', 'astute-seo' ),
		'other'    => __( 'Other', 'astute-seo' ),
	);

	$visit_log_nonce  = wp_create_nonce( 'astute_visit_log_nonce' );
	$delete_nonce_val = wp_create_nonce( 'delete_301_redirect_action' );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( '301 Redirect Manager', 'astute-seo' ); ?></h1>

		<div class="notice notice-info" style="margin: 20px 0;">
			<h3><?php esc_html_e( 'How to Add 301 Redirects', 'astute-seo' ); ?></h3>
			<p><?php esc_html_e( 'Enter the old URL that should redirect to a new URL. You can use:', 'astute-seo' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Relative paths: /old-page', 'astute-seo' ); ?></li>
				<li><?php esc_html_e( 'Full URLs: https://example.com/old-page', 'astute-seo' ); ?></li>
				<li><?php esc_html_e( 'WordPress post/page slugs: old-post-slug', 'astute-seo' ); ?></li>
			</ul>
		</div>

		<form id="astute-add-redirect" method="post" style="margin-bottom: 20px;">
			<?php wp_nonce_field( 'astute_301_redirect_save' ); ?>
			<?php if ( $deleted_id > 0 ) : ?>
				<input type="hidden" name="astute_deleted_id" value="<?php echo esc_attr( $deleted_id ); ?>">
			<?php endif; ?>
			<table class="form-table">
				<tr>
					<th scope="row"><label for="astute_301_old_slug"><?php esc_html_e( 'Old URL', 'astute-seo' ); ?></label></th>
					<td>
						<input type="text" id="astute_301_old_slug" name="astute_301_old_slug" class="regular-text"
								value="<?php echo esc_attr( $prefill_old_slug ); ?>"
								placeholder="/old-page or old-post-slug" required>
						<p class="description"><?php esc_html_e( 'The URL that should redirect (without domain)', 'astute-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="astute_301_new_slug"><?php esc_html_e( 'New URL', 'astute-seo' ); ?></label></th>
					<td>
						<input type="text" id="astute_301_new_slug" name="astute_301_new_slug" class="regular-text"
								placeholder="/new-page or https://example.com/new-page" required>
						<p class="description"><?php esc_html_e( 'Where to redirect to (can be relative or absolute URL)', 'astute-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="astute_redirect_type"><?php esc_html_e( 'Redirect Type', 'astute-seo' ); ?></label></th>
					<td>
						<select id="astute_redirect_type" name="astute_redirect_type">
							<option value="post"     <?php selected( $prefill_type, 'post' ); ?>><?php esc_html_e( 'Post', 'astute-seo' ); ?></option>
							<option value="page"     <?php selected( $prefill_type, 'page' ); ?>><?php esc_html_e( 'Page', 'astute-seo' ); ?></option>
							<option value="category" <?php selected( $prefill_type, 'category' ); ?>><?php esc_html_e( 'Category', 'astute-seo' ); ?></option>
							<option value="other"    <?php selected( $prefill_type, 'other', ! in_array( $prefill_type, array( 'post', 'page', 'category' ), true ) ); ?>><?php esc_html_e( 'Other', 'astute-seo' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Type of content being redirected', 'astute-seo' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<input type="submit" class="button button-primary" value="<?php echo esc_attr__( 'Add Redirect', 'astute-seo' ); ?>">
			</p>
		</form>

		<?php
		$total_redirects = array_sum( array_map( 'count', $groups ) );
		$total_visits    = array_sum( array_column( (array) $all_redirects, 'hit_count' ) );
		?>
		<h2><?php esc_html_e( 'Existing Redirects', 'astute-seo' ); ?>
			<span style="font-size:13px; font-weight:400; color:#666; margin-left:10px;">
				<?php
				echo esc_html(
					sprintf(
					/* translators: %1$d total redirects, %2$d total visits */
						__( '%1$d redirects · %2$s total visits', 'astute-seo' ),
						$total_redirects,
						number_format( $total_visits )
					)
				);
				?>
			</span>
		</h2>

		<nav class="nav-tab-wrapper" style="margin-bottom: 0;">
			<?php foreach ( $section_labels as $key => $label ) : ?>
				<?php
				$count     = count( $groups[ $key ] );
				$is_active = $active_section === $key;
				$badge_bg  = $count > 0 ? '#2271b1' : '#c3c4c7';
				$tab_url   = add_query_arg(
					array(
						'page'    => 'astute-301-redirect',
						'section' => $key,
					),
					admin_url( 'admin.php' )
				);
				?>
				<a href="<?php echo esc_url( $tab_url ); ?>"
					class="nav-tab <?php echo $is_active ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html( $label ); ?>
					<span style="display:inline-block; background:<?php echo esc_attr( $badge_bg ); ?>; color:#fff; border-radius:10px; padding:1px 8px; font-size:11px; margin-left:5px; line-height:18px; vertical-align:middle;">
						<?php echo esc_html( $count ); ?>
					</span>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php $section_rows = $groups[ $active_section ]; ?>

		<?php if ( empty( $section_rows ) ) : ?>
			<p style="margin-top: 14px; color: #666;">
				<?php
				echo esc_html(
					sprintf(
					/* translators: %s: content type e.g. "post", "page", "category" */
						__( 'No %s redirects yet. Add one using the form above.', 'astute-seo' ),
						strtolower( $section_labels[ $active_section ] )
					)
				);
				?>
			</p>
		<?php else : ?>
			<table class="widefat striped" style="margin-top: 0; border-top: none; table-layout: fixed; width: 100%;">
				<thead>
					<tr>
						<th style="width: 26%;"><?php esc_html_e( 'Old URL', 'astute-seo' ); ?></th>
						<th style="width: 25%;"><?php esc_html_e( 'New URL', 'astute-seo' ); ?></th>
						<th style="width: 9%; text-align: center;"><?php esc_html_e( 'Visits', 'astute-seo' ); ?></th>
						<th style="width: 13%;"><?php esc_html_e( 'Last Visit', 'astute-seo' ); ?></th>
						<th style="width: 10%;"><?php esc_html_e( 'Created', 'astute-seo' ); ?></th>
						<th style="width: 17%;"><?php esc_html_e( 'Actions', 'astute-seo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $section_rows as $row ) : ?>
						<?php $hit_count = (int) $row->hit_count; ?>
						<tr>
							<td style="word-break: break-all;"><code><?php echo esc_html( $row->old_slug ); ?></code></td>
							<td style="word-break: break-all;">
								<?php if ( filter_var( $row->new_slug, FILTER_VALIDATE_URL ) ) : ?>
									<a href="<?php echo esc_url( $row->new_slug ); ?>" target="_blank" style="color: #0073aa;">
										<?php echo esc_html( $row->new_slug ); ?>
									</a>
								<?php else : ?>
									<code><?php echo esc_html( $row->new_slug ); ?></code>
								<?php endif; ?>
							</td>
							<td style="text-align: center;">
								<strong style="font-size: 15px; color: <?php echo $hit_count > 0 ? '#2271b1' : '#999'; ?>;">
									<?php echo esc_html( number_format( $hit_count ) ); ?>
								</strong>
							</td>
							<td>
								<?php if ( $row->last_accessed ) : ?>
									<span title="<?php echo esc_attr( $row->last_accessed ); ?>">
										<?php echo esc_html( human_time_diff( strtotime( $row->last_accessed ) ) . ' ' . __( 'ago', 'astute-seo' ) ); ?>
									</span>
								<?php else : ?>
									<span style="color: #999;"><?php esc_html_e( 'Never', 'astute-seo' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								echo $row->created_at
									? esc_html( date_i18n( get_option( 'date_format' ), strtotime( $row->created_at ) ) )
									: '—';
								?>
							</td>
							<td>
								<a href="<?php echo esc_url( home_url( $row->old_slug ) ); ?>" target="_blank"
									class="button button-small" style="margin-right: 3px;"
									title="<?php esc_attr_e( 'Open old URL to test the redirect', 'astute-seo' ); ?>">
									<?php esc_html_e( 'Test', 'astute-seo' ); ?>
								</a>
								<button type="button" class="button button-small" style="margin-right: 3px;"
										onclick="astuteViewLog(<?php echo (int) $row->id; ?>, '<?php echo esc_js( $row->old_slug ); ?>')"
										title="<?php esc_attr_e( 'View visit log', 'astute-seo' ); ?>">
									<?php esc_html_e( 'Log', 'astute-seo' ); ?>
								</button>
								<button type="button" class="button button-small button-link-delete"
										onclick="astuteDeleteRedirect(<?php echo (int) $row->id; ?>)"
										title="<?php esc_attr_e( 'Delete this redirect', 'astute-seo' ); ?>">
									<?php esc_html_e( 'Delete', 'astute-seo' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<!-- Visit-log modal overlay -->
		<div id="astute-log-overlay"
			style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:99999; justify-content:center; align-items:flex-start; padding-top:60px;"
			onclick="if(event.target===this)astuteCloseLog();">
			<div style="background:#fff; border-radius:4px; max-width:860px; width:92%; max-height:78vh; overflow:hidden; display:flex; flex-direction:column; box-shadow:0 6px 28px rgba(0,0,0,.35);">
				<div style="display:flex; justify-content:space-between; align-items:center; padding:14px 20px; border-bottom:1px solid #ddd; background:#f6f7f7;">
					<div>
						<strong style="font-size:15px;"><?php esc_html_e( 'Visit Log', 'astute-seo' ); ?></strong>
						<code id="astute-log-slug" style="margin-left:8px; font-size:12px; color:#555;"></code>
					</div>
					<button type="button" onclick="astuteCloseLog()"
							style="background:none; border:none; cursor:pointer; font-size:24px; line-height:1; color:#555; padding:0 4px;"
							aria-label="<?php esc_attr_e( 'Close', 'astute-seo' ); ?>">&times;</button>
				</div>
				<div id="astute-log-body" style="overflow-y:auto; padding:16px 20px; flex:1;">
					<p><?php esc_html_e( 'Loading…', 'astute-seo' ); ?></p>
				</div>
			</div>
		</div>

		<?php
		wp_enqueue_script( 'astseo-redirects', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/redirects.js', array(), ASTSEO_VERSION, true );
		wp_add_inline_script(
			'astseo-redirects',
			'var astseoRedirects = ' . wp_json_encode(
				array(
					'nonce'         => $visit_log_nonce,
					'deleteNonce'   => $delete_nonce_val,
					'loading'       => __( 'Loading…', 'astute-seo' ),
					'errorLog'      => __( 'Error loading log.', 'astute-seo' ),
					'networkError'  => __( 'Network error.', 'astute-seo' ),
					'confirmDelete' => __( 'Are you sure you want to delete this redirect? Its visit log will also be removed.', 'astute-seo' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
		?>

		<?php astseo_redirect_export_card(); ?>
		<?php astseo_redirect_import_card(); ?>
	</div>
	<?php
}

// ── AJAX: return paginated visit log HTML for a given redirect ────────────────
add_action(
	'wp_ajax_astute_redirect_visit_log',
	function () {
		check_ajax_referer( 'astute_visit_log_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die();
		}

		$redirect_id = isset( $_POST['redirect_id'] ) ? intval( $_POST['redirect_id'] ) : 0;
		if ( ! $redirect_id ) {
			wp_send_json_error( array( 'message' => 'Invalid redirect ID' ) );
		}

		global $wpdb;
		$log_table      = $wpdb->prefix . 'astute_redirect_visit_logs';
		$redirect_table = $wpdb->prefix . 'astute_bci_category_redirects';

		// Summary row for the redirect itself.
		$redirect = $wpdb->get_row( $wpdb->prepare( "SELECT old_slug, hit_count, last_accessed FROM `{$redirect_table}` WHERE id = %d", $redirect_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// Last 100 individual visit records.
		$logs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- AJAX read from custom log table; not cached, used only for admin display
			$wpdb->prepare(
				"SELECT ip_address, referrer, user_agent, visited_at FROM `{$log_table}` WHERE redirect_id = %d ORDER BY visited_at DESC LIMIT 100", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$redirect_id
			)
		);

		ob_start();

		if ( $redirect ) {
			echo '<p style="margin-bottom:14px; color:#555;">';
			echo '<strong>' . esc_html( number_format( (int) $redirect->hit_count ) ) . '</strong> ' . esc_html__( 'total visits', 'astute-seo' );
			if ( $redirect->last_accessed ) {
				echo ' &mdash; ' . esc_html__( 'last visit', 'astute-seo' ) . ' <strong>' . esc_html( human_time_diff( strtotime( $redirect->last_accessed ) ) . ' ' . __( 'ago', 'astute-seo' ) ) . '</strong>';
			}
			echo '</p>';
		}

		if ( empty( $logs ) ) {
			echo '<p style="color:#888;">' . esc_html__( 'No individual visit records yet. Visits are recorded the next time this redirect fires.', 'astute-seo' ) . '</p>';
		} else {
			echo '<p style="color:#888; font-size:12px; margin-bottom:10px;">' . esc_html(
				sprintf(
				/* translators: %d: number of rows shown */
					__( 'Showing the %d most recent visits. IP addresses are partially anonymized.', 'astute-seo' ),
					count( $logs )
				)
			) . '</p>';

			echo '<table class="widefat striped" style="width:100%; font-size:13px;">';
			echo '<thead><tr>';
			echo '<th style="width:17%;">' . esc_html__( 'Date / Time', 'astute-seo' ) . '</th>';
			echo '<th style="width:14%;">' . esc_html__( 'IP Address', 'astute-seo' ) . '</th>';
			echo '<th style="width:35%;">' . esc_html__( 'Referrer', 'astute-seo' ) . '</th>';
			echo '<th>' . esc_html__( 'User Agent', 'astute-seo' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $logs as $log ) {
				// Partially anonymize IP — last octet for IPv4, last group for IPv6.
				$ip = $log->ip_address ?? '';
				if ( $ip ) {
					if ( strpos( $ip, ':' ) !== false ) {
						$ip = preg_replace( '/:[0-9a-fA-F]{1,4}$/', ':xxxx', $ip );
					} else {
						$parts = explode( '.', $ip );
						if ( count( $parts ) === 4 ) {
							$parts[3] = 'xxx';
							$ip       = implode( '.', $parts );
						}
					}
				}

				// Truncate user agent for display.
				$ua         = $log->user_agent ?? '';
				$ua_display = strlen( $ua ) > 80 ? substr( $ua, 0, 80 ) . '…' : $ua;

				echo '<tr>';
				echo '<td style="white-space:nowrap;">' . esc_html( $log->visited_at ) . '</td>';
				echo '<td><code style="font-size:12px;">' . esc_html( $ip ? $ip : '—' ) . '</code></td>';
				echo '<td style="word-break:break-all;">' . ( $log->referrer ? esc_html( $log->referrer ) : '<span style="color:#999;">—</span>' ) . '</td>';
				echo '<td style="word-break:break-all;" title="' . esc_attr( $ua ) . '">' . ( $ua_display ? esc_html( $ua_display ) : '<span style="color:#999;">—</span>' ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		}

		$html = ob_get_clean();
		wp_send_json_success( array( 'html' => $html ) );
	}
);
