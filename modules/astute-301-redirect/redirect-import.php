<?php
/**
 * 301 Redirect Manager — CSV import handlers and UI card.
 *
 * Flow: upload → preview (stored in transient) → confirm → commit.
 * The confirm step reads the transient; the file is never re-parsed.
 *
 * Supported source formats: Astute export, Redirection plugin, Yoast Premium.
 *
 * Note: the native `type` column stores content-category values
 * (post / page / category / other), not HTTP status codes.
 * Third-party HTTP-code type values are mapped to `other`.
 * 410 rules belong to the Bulk URL Removal module and are skipped on import.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects the CSV source format from the header row.
 *
 * @param string[] $headers Raw header values from the first CSV row.
 * @return array|false Column-index map on success, false if format unrecognised.
 */
function astseo_redirect_detect_csv_format( array $headers ) {
	$h    = array_map( 'strtolower', array_map( 'trim', $headers ) );
	$flip = array_flip( $h );

	// Astute native: old_url, new_url, type (+ optional read-only columns).
	if ( isset( $flip['old_url'], $flip['new_url'] ) ) {
		return array(
			'format'  => 'astute',
			'old_url' => $flip['old_url'],
			'new_url' => $flip['new_url'],
			'type'    => isset( $flip['type'] ) ? $flip['type'] : false,
		);
	}

	// Redirection plugin: url, action_data (JSON), action_code.
	if ( isset( $flip['url'], $flip['action_data'] ) ) {
		return array(
			'format'      => 'redirection',
			'old_url'     => $flip['url'],
			'action_data' => $flip['action_data'],
			'type'        => isset( $flip['action_code'] ) ? $flip['action_code'] : false,
		);
	}

	// Yoast Premium: origin, destination, type.
	if ( isset( $flip['origin'], $flip['destination'] ) ) {
		return array(
			'format'  => 'yoast',
			'old_url' => $flip['origin'],
			'new_url' => $flip['destination'],
			'type'    => isset( $flip['type'] ) ? $flip['type'] : false,
		);
	}

	return false;
}

/**
 * Normalises a raw type value to a DB-native content-category type.
 *
 * Returns the string '410' as a sentinel so the caller can skip the row
 * (410 rules belong to the Bulk URL Removal / 410-page module).
 *
 * @param string $raw    Raw type value from the CSV cell.
 * @param string $format Detected source format.
 * @return string One of: post, page, category, other, or '410' (skip sentinel).
 */
function astseo_redirect_normalize_type( $raw, $format ) {
	$raw          = strtolower( trim( (string) $raw ) );
	$native_types = array( 'post', 'page', 'category', 'other' );

	if ( 'astute' === $format ) {
		return in_array( $raw, $native_types, true ) ? $raw : 'other';
	}

	if ( 'redirection' === $format ) {
		return '410' === $raw ? '410' : 'other';
	}

	if ( 'yoast' === $format ) {
		return ( false !== strpos( $raw, '410' ) ) ? '410' : 'other';
	}

	return 'other';
}

/**
 * Strips the home-URL prefix from a URL so it becomes a relative path.
 *
 * @param string $url Raw URL from a CSV cell.
 * @return string Relative path (may or may not start with /).
 */
function astseo_redirect_normalize_url( $url ) {
	$url  = trim( (string) $url );
	$home = rtrim( home_url(), '/' );
	if ( '' !== $home && 0 === strpos( $url, $home ) ) {
		$url = substr( $url, strlen( $home ) );
	}
	return $url;
}

/**
 * Parses one CSV data row into validated fields.
 *
 * @param array  $line   Raw field values from fgetcsv().
 * @param array  $map    Column-index map from astseo_redirect_detect_csv_format().
 * @param string $format Detected source format.
 * @return array Keys: old_url, new_url, type (strings), valid (bool), error (string).
 */
function astseo_redirect_parse_csv_row( array $line, array $map, $format ) {
	$result = array(
		'old_url' => '',
		'new_url' => '',
		'type'    => 'other',
		'valid'   => false,
		'error'   => '',
	);

	// Extract old_url.
	$old_url = isset( $line[ $map['old_url'] ] ) ? trim( (string) $line[ $map['old_url'] ] ) : '';
	$old_url = astseo_redirect_normalize_url( $old_url );

	// Extract new_url (Redirection plugin stores it as JSON in action_data).
	if ( 'redirection' === $format ) {
		$raw_data = isset( $line[ $map['action_data'] ] ) ? (string) $line[ $map['action_data'] ] : '';
		$json     = json_decode( $raw_data, true );
		$new_url  = ( is_array( $json ) && isset( $json['url'] ) ) ? trim( (string) $json['url'] ) : '';
		$new_url  = astseo_redirect_normalize_url( $new_url );
	} else {
		$new_url_idx = isset( $map['new_url'] ) ? $map['new_url'] : false;
		$new_url     = ( false !== $new_url_idx && isset( $line[ $new_url_idx ] ) )
			? trim( (string) $line[ $new_url_idx ] )
			: '';
		$new_url     = astseo_redirect_normalize_url( $new_url );
	}

	// Extract and normalise type.
	$raw_type = ( false !== $map['type'] && isset( $line[ $map['type'] ] ) )
		? (string) $line[ $map['type'] ]
		: '';
	$type     = astseo_redirect_normalize_type( $raw_type, $format );

	$result['old_url'] = $old_url;
	$result['new_url'] = $new_url;
	$result['type']    = $type;

	// Validate.
	if ( '' === $old_url ) {
		$result['error'] = __( 'Empty old URL.', 'astute-seo' );
		return $result;
	}

	if ( '410' === $type ) {
		$result['error'] = __( '410 rows belong to the Bulk URL Removal module — skipped.', 'astute-seo' );
		return $result;
	}

	if ( '' === $new_url ) {
		$result['error'] = __( 'Empty new URL (required for non-410 redirects).', 'astute-seo' );
		return $result;
	}

	if ( $old_url === $new_url ) {
		$result['error'] = __( 'Old URL and new URL are identical — redirect loop.', 'astute-seo' );
		return $result;
	}

	$result['valid'] = true;
	return $result;
}

/**
 * Admin-post handler: validates the uploaded file, parses the CSV, stores a
 * preview in a transient, then redirects back to the admin page.
 */
function astseo_redirect_import_preview_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'astute-seo' ) );
	}
	check_admin_referer( 'astute_redirect_import_preview' );

	$redirect_base = admin_url( 'admin.php?page=astute-301-redirect' );

	// ── Validate upload ───────────────────────────────────────────────────────

	$upload_error = isset( $_FILES['astute_import_file']['error'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int on next line
		? (int) $_FILES['astute_import_file']['error']
		: UPLOAD_ERR_NO_FILE;

	if ( UPLOAD_ERR_OK !== $upload_error ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'no_file', $redirect_base ) );
		exit;
	}

	$file_size = isset( $_FILES['astute_import_file']['size'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to int
		? (int) $_FILES['astute_import_file']['size']
		: 0;
	$max_size  = (int) apply_filters( 'astute_ilc_csv_max_size', 2 * MB_IN_BYTES );

	if ( $file_size > $max_size ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'too_large', $redirect_base ) );
		exit;
	}

	$file_name = isset( $_FILES['astute_import_file']['name'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized on next line
		? sanitize_file_name( wp_unslash( $_FILES['astute_import_file']['name'] ) )
		: '';

	$allowed   = array(
		'csv' => 'text/csv',
		'txt' => 'text/plain',
	);
	$file_type = wp_check_filetype( $file_name, $allowed );
	if ( ! $file_type['ext'] ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'bad_type', $redirect_base ) );
		exit;
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- server-set path; not user-controlled; validated immediately below by is_uploaded_file()
	$tmp_path = isset( $_FILES['astute_import_file']['tmp_name'] )
		? (string) wp_unslash( $_FILES['astute_import_file']['tmp_name'] )
		: '';
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( '' === $tmp_path || ! is_uploaded_file( $tmp_path ) ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'no_file', $redirect_base ) );
		exit;
	}

	// ── Build transient key ───────────────────────────────────────────────────

	$file_hash     = (string) md5_file( $tmp_path );
	$transient_key = 'astute_redir_import_' . md5( (string) get_current_user_id() . $file_hash );

	// ── Open file and read header row ─────────────────────────────────────────

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- fgetcsv() requires a file handle; no WP_Filesystem equivalent
	$handle = fopen( $tmp_path, 'r' );
	if ( ! $handle ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'read_fail', $redirect_base ) );
		exit;
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv
	$raw_headers = fgetcsv( $handle, 0, ',' );
	if ( ! is_array( $raw_headers ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );
		wp_safe_redirect( add_query_arg( 'import_error', 'empty_file', $redirect_base ) );
		exit;
	}

	$col_map = astseo_redirect_detect_csv_format( $raw_headers );
	if ( ! $col_map ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );
		wp_safe_redirect(
			add_query_arg(
				array(
					'import_error' => 'bad_headers',
					'import_cols'  => implode( ', ', array_map( 'sanitize_text_field', $raw_headers ) ),
				),
				$redirect_base
			)
		);
		exit;
	}

	$format    = $col_map['format'];
	$overwrite = isset( $_POST['astute_import_overwrite'] )
		&& '1' === sanitize_text_field( wp_unslash( $_POST['astute_import_overwrite'] ) );

	// ── Load existing slugs for duplicate detection ───────────────────────────

	global $wpdb;
	$table = $wpdb->prefix . 'astute_bci_category_redirects';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read all slugs for bulk comparison; $table safe from $wpdb->prefix
	$existing_slugs = (array) $wpdb->get_col( "SELECT old_slug FROM `{$table}`" );
	$existing_map   = array_flip( $existing_slugs );

	// ── Parse rows ────────────────────────────────────────────────────────────

	$display_rows    = array();
	$valid_rows      = array();
	$duplicate_count = 0;
	$invalid_count   = 0;

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fgetcsv
	while ( false !== ( $line = fgetcsv( $handle, 0, ',' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- standard fgetcsv streaming pattern
		if ( ! is_array( $line ) || ( 1 === count( $line ) && null === $line[0] ) ) {
			continue;
		}

		$parsed = astseo_redirect_parse_csv_row( $line, $col_map, $format );

		// Skip re-imported header rows (user forgot to remove the header).
		$old_lower = strtolower( $parsed['old_url'] );
		if ( 'old_url' === $old_lower || 'url' === $old_lower || 'origin' === $old_lower ) {
			continue;
		}

		if ( ! $parsed['valid'] ) {
			$display_rows[] = array_merge( $parsed, array( 'row_action' => 'invalid' ) );
			++$invalid_count;
			continue;
		}

		$is_duplicate = isset( $existing_map[ $parsed['old_url'] ] );

		if ( $is_duplicate ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single-row lookup; $table safe
			$existing_dest = (string) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT new_slug FROM `{$table}` WHERE old_slug = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$parsed['old_url']
				)
			);

			if ( $overwrite ) {
				$display_rows[] = array_merge(
					$parsed,
					array(
						'row_action'    => 'update',
						'existing_dest' => $existing_dest,
					)
				);
				$valid_rows[]   = array_merge( $parsed, array( 'row_action' => 'update' ) );
			} else {
				$display_rows[] = array_merge(
					$parsed,
					array(
						'row_action'    => 'duplicate',
						'existing_dest' => $existing_dest,
					)
				);
				++$duplicate_count;
			}
			continue;
		}

		$display_rows[] = array_merge(
			$parsed,
			array(
				'row_action'    => 'insert',
				'existing_dest' => '',
			)
		);
		$valid_rows[]   = array_merge( $parsed, array( 'row_action' => 'insert' ) );
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( $handle );

	$insert_count = 0;
	$update_count = 0;
	foreach ( $valid_rows as $vr ) {
		if ( 'insert' === $vr['row_action'] ) {
			++$insert_count;
		} else {
			++$update_count;
		}
	}

	set_transient(
		$transient_key,
		array(
			'display_rows' => $display_rows,
			'valid_rows'   => $valid_rows,
			'overwrite'    => $overwrite,
			'summary'      => array(
				'insert'    => $insert_count,
				'update'    => $update_count,
				'duplicate' => $duplicate_count,
				'invalid'   => $invalid_count,
			),
		),
		10 * MINUTE_IN_SECONDS
	);

	// Pointer transient keyed by user ID alone so the confirm handler can
	// re-derive the data key entirely server-side — the key never travels
	// in the request.
	set_transient( 'astute_redir_ptr_' . get_current_user_id(), $transient_key, 600 );

	wp_safe_redirect( add_query_arg( 'astute_import_pending', '1', $redirect_base ) );
	exit;
}

/**
 * Admin-post handler: reads the preview transient and commits rows to the DB.
 *
 * The transient key is re-derived entirely server-side from the pointer
 * transient keyed by get_current_user_id(). No key is accepted from the
 * request, preventing one admin from triggering another admin's pending import.
 */
function astseo_redirect_import_confirm_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'astute-seo' ) );
	}
	check_admin_referer( 'astute_redirect_import_confirm' );

	$redirect_base = admin_url( 'admin.php?page=astute-301-redirect' );

	// Re-derive the data key entirely from the server-side pointer transient.
	$pointer_key   = 'astute_redir_ptr_' . get_current_user_id();
	$transient_key = get_transient( $pointer_key );
	$data          = $transient_key ? get_transient( $transient_key ) : false;

	if ( ! is_array( $data ) ) {
		wp_safe_redirect( add_query_arg( 'import_error', 'expired', $redirect_base ) );
		exit;
	}

	// Delete both transients so this import cannot be committed a second time.
	delete_transient( $pointer_key );
	delete_transient( $transient_key );

	global $wpdb;
	$table      = $wpdb->prefix . 'astute_bci_category_redirects';
	$admin_user = wp_get_current_user()->user_login;
	$now        = current_time( 'mysql' );
	$inserted   = 0;
	$updated    = 0;

	foreach ( (array) $data['valid_rows'] as $row ) {
		$old_url = sanitize_text_field( (string) $row['old_url'] );
		$new_url = sanitize_text_field( (string) $row['new_url'] );
		$type    = sanitize_key( (string) $row['type'] );

		if ( 'update' === $row['row_action'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- confirmed import update
			$result = $wpdb->update(
				$table,
				array(
					'new_slug'   => $new_url,
					'type'       => $type,
					'admin_user' => $admin_user,
				),
				array( 'old_slug' => $old_url ),
				array( '%s', '%s', '%s' ),
				array( '%s' )
			);
			if ( false !== $result ) {
				++$updated;
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- confirmed import insert to custom table
			$result = $wpdb->insert(
				$table,
				array(
					'old_slug'      => $old_url,
					'new_slug'      => $new_url,
					'type'          => $type,
					'admin_user'    => $admin_user,
					'created_at'    => $now,
					'hit_count'     => 0,
					'last_accessed' => null,
				)
			);
			if ( false !== $result ) {
				++$inserted;
			}
		}
	}

	astseo_clear_301_redirect_cache();

	$summary = isset( $data['summary'] ) ? $data['summary'] : array();
	wp_safe_redirect(
		add_query_arg(
			array(
				'import_done'     => '1',
				'import_inserted' => $inserted,
				'import_updated'  => $updated,
				'import_skipped'  => (int) ( isset( $summary['duplicate'] ) ? $summary['duplicate'] : 0 )
					+ (int) ( isset( $summary['invalid'] ) ? $summary['invalid'] : 0 ),
			),
			$redirect_base
		)
	);
	exit;
}

/**
 * Renders the Import Redirects card inside the 301 Redirect Manager page.
 *
 * Displays a preview table when the current user has a pending import
 * transient (set by the preview handler); otherwise displays the upload form.
 * No token parameter is read from the request.
 */
function astseo_redirect_import_card() {
	$redirect_base = admin_url( 'admin.php?page=astute-301-redirect' );

	// All $_GET reads in this function are read-only status/token params written
	// by wp_safe_redirect() after nonce-verified admin-post handlers — no form
	// data is processed here and no nonce verification is needed or applicable.
	// phpcs:disable WordPress.Security.NonceVerification.Recommended

	// ── Success notice ────────────────────────────────────────────────────────

	if ( isset( $_GET['import_done'] ) && '1' === $_GET['import_done'] ) {
		$ins = isset( $_GET['import_inserted'] ) ? (int) $_GET['import_inserted'] : 0;
		$upd = isset( $_GET['import_updated'] ) ? (int) $_GET['import_updated'] : 0;
		$skp = isset( $_GET['import_skipped'] ) ? (int) $_GET['import_skipped'] : 0;
		$msg = sprintf(
			/* translators: 1: inserted count, 2: updated count, 3: skipped count */
			__( 'Import complete. Inserted: %1$d. Updated: %2$d. Skipped: %3$d.', 'astute-seo' ),
			$ins,
			$upd,
			$skp
		);
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}

	// ── Error notices ─────────────────────────────────────────────────────────

	$import_error = isset( $_GET['import_error'] )
		? sanitize_key( wp_unslash( $_GET['import_error'] ) )
		: '';

	if ( $import_error ) {
		$error_messages = array(
			'no_file'    => __( 'No file was uploaded or an upload error occurred.', 'astute-seo' ),
			'too_large'  => __( 'The uploaded file exceeds the 2 MB size limit.', 'astute-seo' ),
			'bad_type'   => __( 'Only .csv and .txt files are accepted.', 'astute-seo' ),
			'read_fail'  => __( 'Could not read the uploaded file.', 'astute-seo' ),
			'empty_file' => __( 'The uploaded file is empty.', 'astute-seo' ),
			'expired'    => __( 'The import preview expired (10-minute limit). Please upload the file again.', 'astute-seo' ),
		);

		if ( 'bad_headers' === $import_error ) {
			$cols = isset( $_GET['import_cols'] )
				? sanitize_text_field( wp_unslash( $_GET['import_cols'] ) )
				: '';
			$msg  = sprintf(
				/* translators: %s: comma-separated list of column headers found in the file */
				__( 'Unrecognised CSV column headers. Found: %s. Expected headers — Astute: old_url, new_url, type; Redirection plugin: url, action_data, action_code; Yoast Premium: origin, destination, type.', 'astute-seo' ),
				$cols
			);
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		} elseif ( isset( $error_messages[ $import_error ] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error_messages[ $import_error ] ) . '</p></div>';
		}
	}

	// ── Preview mode ──────────────────────────────────────────────────────────

	// Re-derive entirely server-side — no token from the request.
	$pointer_key   = 'astute_redir_ptr_' . get_current_user_id();
	$transient_key = get_transient( $pointer_key );
	$preview       = $transient_key ? get_transient( $transient_key ) : false;

	if ( is_array( $preview ) ) {
		$summary      = $preview['summary'];
		$display_rows = $preview['display_rows'];

		echo '<div class="notice notice-info" style="margin: 20px 0;">';
		echo '<h3>' . esc_html__( 'Import Preview', 'astute-seo' ) . '</h3>';
		echo '<div style="overflow-x:auto;">';
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Old URL', 'astute-seo' ) . '</th>';
		echo '<th>' . esc_html__( 'New URL', 'astute-seo' ) . '</th>';
		echo '<th>' . esc_html__( 'Type', 'astute-seo' )
			. '<br><small>' . esc_html__( 'content type: post / page / category / other', 'astute-seo' ) . '</small></th>';
		echo '<th>' . esc_html__( 'Action', 'astute-seo' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $display_rows as $dr ) {
			$row_action = isset( $dr['row_action'] ) ? $dr['row_action'] : 'invalid';

			echo '<tr>';
			echo '<td>' . esc_html( $dr['old_url'] ) . '</td>';
			echo '<td>' . esc_html( $dr['new_url'] ) . '</td>';
			echo '<td>' . esc_html( $dr['type'] ) . '</td>';
			echo '<td>';

			if ( 'insert' === $row_action ) {
				echo esc_html__( 'Will insert', 'astute-seo' );
			} elseif ( 'update' === $row_action ) {
				echo esc_html__( 'Will overwrite', 'astute-seo' );
				if ( ! empty( $dr['existing_dest'] ) ) {
					echo ' ' . esc_html(
						sprintf(
							/* translators: %s: existing destination URL */
							__( '(existing: %s)', 'astute-seo' ),
							$dr['existing_dest']
						)
					);
				}
			} elseif ( 'duplicate' === $row_action ) {
				echo esc_html__( 'Duplicate — will skip', 'astute-seo' );
				if ( ! empty( $dr['existing_dest'] ) ) {
					echo ' ' . esc_html(
						sprintf(
							/* translators: %s: existing destination URL */
							__( '(existing: %s)', 'astute-seo' ),
							$dr['existing_dest']
						)
					);
				}
			} else {
				echo esc_html__( 'Invalid — will skip', 'astute-seo' );
				if ( ! empty( $dr['error'] ) ) {
					echo ': ' . esc_html( $dr['error'] );
				}
			}

			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';

		// Summary line.
		$parts = array();
		if ( $summary['insert'] > 0 ) {
			$parts[] = esc_html(
				sprintf(
					/* translators: %d: number of rows */
					_n( '%d row to insert', '%d rows to insert', $summary['insert'], 'astute-seo' ),
					$summary['insert']
				)
			);
		}
		if ( $summary['update'] > 0 ) {
			$parts[] = esc_html(
				sprintf(
					/* translators: %d: number of rows */
					_n( '%d row to overwrite', '%d rows to overwrite', $summary['update'], 'astute-seo' ),
					$summary['update']
				)
			);
		}
		if ( $summary['duplicate'] > 0 ) {
			$parts[] = esc_html(
				sprintf(
					/* translators: %d: number of rows */
					_n( '%d duplicate skipped', '%d duplicates skipped', $summary['duplicate'], 'astute-seo' ),
					$summary['duplicate']
				)
			);
		}
		if ( $summary['invalid'] > 0 ) {
			$parts[] = esc_html(
				sprintf(
					/* translators: %d: number of rows */
					_n( '%d invalid row skipped', '%d invalid rows skipped', $summary['invalid'], 'astute-seo' ),
					$summary['invalid']
				)
			);
		}
		if ( ! empty( $parts ) ) {
			echo '<p><strong>' . implode( ' &nbsp;|&nbsp; ', $parts ) . '</strong></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part already escaped above via esc_html()
		}

		$has_valid = ( (int) $summary['insert'] + (int) $summary['update'] ) > 0;

		if ( $has_valid ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block; margin-right:8px;">';
			echo '<input type="hidden" name="action" value="astute_redirect_import_confirm">';
			wp_nonce_field( 'astute_redirect_import_confirm' );
			submit_button( esc_html__( 'Confirm Import', 'astute-seo' ), 'primary', 'submit', false );
			echo '</form>';
		}

		echo '<a href="' . esc_url( $redirect_base ) . '" class="button button-secondary">'
			. esc_html__( 'Cancel', 'astute-seo' ) . '</a>';

		echo '</div>';
		return;
	}

	// ── Upload form ───────────────────────────────────────────────────────────

	echo '<div class="notice notice-info" style="margin: 20px 0;">';
	echo '<h3>' . esc_html__( 'Import Redirects', 'astute-seo' ) . '</h3>';
	echo '<p>' . esc_html__( 'Upload a CSV file to bulk-import redirect rules. Accepted formats: Astute export, Redirection plugin, Yoast Premium.', 'astute-seo' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
	echo '<input type="hidden" name="action" value="astute_redirect_import_preview">';
	wp_nonce_field( 'astute_redirect_import_preview' );
	echo '<p>';
	echo '<label for="astute_import_file"><strong>' . esc_html__( 'CSV file (.csv or .txt, max 2 MB)', 'astute-seo' ) . '</strong></label><br>';
	echo '<input type="file" id="astute_import_file" name="astute_import_file" accept=".csv,.txt" style="margin-top:4px;">';
	echo '</p>';
	echo '<p>';
	echo '<label>';
	echo '<input type="checkbox" name="astute_import_overwrite" value="1"> ';
	echo esc_html__( 'Overwrite existing rules (update destination if old URL already exists)', 'astute-seo' );
	echo '</label>';
	echo '</p>';
	submit_button( esc_html__( 'Preview Import', 'astute-seo' ), 'secondary', 'submit', false );
	echo '</form>';
	echo '</div>';

	// phpcs:enable WordPress.Security.NonceVerification.Recommended
}
