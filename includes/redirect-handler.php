<?php
/**
 * Front-end redirect handler — resolves slug matches against custom redirect rules.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'template_redirect',
	function () {
		global $wpdb;

		// Skip if we're in admin area or AJAX requests.
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		// Skip if this is an admin page request.
		if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/wp-admin/' ) !== false ) {
			return;
		}

		// Skip if this is a login/register page.
		if ( isset( $_SERVER['REQUEST_URI'] ) && ( strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/wp-login.php' ) !== false || strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/wp-register.php' ) !== false ) ) {
			return;
		}

		// Skip if we're in the admin area (double check).
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen && $screen->in_admin() ) {
				return;
			}
		}

		$info = astseo_parse_type_and_slug_from_uri();
		$type = $info['type'];
		$slug = $info['slug'];

		if ( ! $slug ) {
			return;
		}

		// Every redirect this plugin serves lives here, whatever its type —
		// categories, posts and arbitrary paths alike. The name is historical: it
		// began as a category-only feature. A table called `astute_redirects` also
		// exists on sites upgraded from an older version; nothing reads it, and a
		// redirect written there will silently never fire.
		$table     = $wpdb->prefix . 'astute_bci_category_redirects';
		$log_table = $wpdb->prefix . 'astute_bci_redirect_logs';

		// Check if tables exist.
		$cache_group            = 'astute_redirects'; // cache group, not the table name
		$table_exists_cache_key = 'astute_redirect_table_exists';
		$table_exists           = wp_cache_get( $table_exists_cache_key, $cache_group );
		if ( false === $table_exists ) {
			$like = $wpdb->esc_like( $table );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table existence check for redirect module; result is cached
			$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) === $table;
			wp_cache_set( $table_exists_cache_key, $table_exists ? 1 : 0, $cache_group, MINUTE_IN_SECONDS );
		} else {
			$table_exists = (bool) $table_exists;
		}
		if ( ! $table_exists ) {
			return;
		}

		// Try multiple matching strategies.
		$row_cache_key = 'redirect_row_' . md5( $type . '|' . $slug );
		$row           = wp_cache_get( $row_cache_key, $cache_group );
		if ( false === $row ) {
			$row = null;

			// Strategy 1: Exact match with type and slug.
			if ( $type ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE type = %s AND old_slug = %s", $type, $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
			}

			// Strategy 2: Exact match without type.
			if ( ! $row ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE old_slug = %s", $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
			}

			// Strategy 3: Match full URL path (for 301 redirects with full URLs).
			if ( ! $row ) {
				$full_path = '/' . ( $type ? $type . '/' : '' ) . $slug . '/';
				$row       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE old_slug LIKE %s", '%' . $full_path . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
			}

			// Strategy 4: Match any part of the URL (for complex 301 redirects).
			if ( ! $row ) {
				$current_url = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				$row         = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE old_slug LIKE %s", '%' . $current_url . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
			}

			wp_cache_set( $row_cache_key, $row, $cache_group, MINUTE_IN_SECONDS );
		}

		if ( $row ) {
			// Update metadata and invalidate cache to keep future lookups fresh.
			$wpdb->update( $table, array( 'last_accessed' => current_time( 'mysql' ) ), array( 'id' => $row->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Updating custom redirect metadata
			$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET hit_count = hit_count + 1 WHERE id = %d", $row->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Incrementing cached redirect hit counter
			wp_cache_delete( $row_cache_key, $cache_group );

			// Log redirection.
			$log_exists_cache_key = 'astute_redirect_log_table_exists';
			$log_table_exists     = wp_cache_get( $log_exists_cache_key, $cache_group );
			if ( false === $log_table_exists ) {
				$log_like = $wpdb->esc_like( $log_table );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table existence check for redirect logs; result is cached
				$log_table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $log_like ) ) === $log_table;
				wp_cache_set( $log_exists_cache_key, $log_table_exists ? 1 : 0, $cache_group, MINUTE_IN_SECONDS );
			} else {
				$log_table_exists = (bool) $log_table_exists;
			}
			$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
			$referrer   = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_textarea_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

			if ( $log_table_exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom redirect log table
				$wpdb->insert(
					$log_table,
					array(
						'slug'        => $slug,
						'ip_address'  => $ip_address,
						'referrer'    => $referrer,
						'user_agent'  => $user_agent,
						'accessed_at' => current_time( 'mysql' ),
					)
				);
			}

			// Write per-redirect visit log for the admin UI log viewer.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom visit log table
			$wpdb->insert(
				$wpdb->prefix . 'astute_redirect_visit_logs',
				array(
					'redirect_id' => $row->id,
					'ip_address'  => $ip_address,
					'referrer'    => $referrer,
					'user_agent'  => $user_agent,
					'visited_at'  => current_time( 'mysql' ),
				)
			);

			// Use get_term_link or get_permalink based on type.
			if ( 'category' === $row->type || 'post_tag' === $row->type ) {
				// Get term by slug to get the proper term link.
				$term = get_term_by( 'slug', $row->new_slug, $row->type );
				if ( $term && ! is_wp_error( $term ) ) {
					$redirect_url = get_term_link( $term );
				} elseif ( 'category' === $row->type ) {
					$redirect_url = home_url( '/category/' . $row->new_slug . '/' );
				} else {
					$redirect_url = home_url( '/' . $row->type . '/' . $row->new_slug . '/' );
				}
			} else {
				// Handle 301 redirects (post, page, other).
				$new_slug = $row->new_slug;

				// If it's a full URL, use it directly.
				if ( filter_var( $new_slug, FILTER_VALIDATE_URL ) ) {
					$redirect_url = $new_slug;
				} elseif ( 0 === strpos( $new_slug, '/' ) ) {
					$redirect_url = home_url( $new_slug );
				} else {
					// Try to find a post/page by slug.
					$post = get_page_by_path( $new_slug, OBJECT, array( 'post', 'page' ) );
					if ( $post ) {
						$redirect_url = get_permalink( $post->ID );
					} else {
						// Fallback: construct URL.
						$redirect_url = home_url( '/' . $new_slug . '/' );
					}
				}
			}

			if ( ! is_wp_error( $redirect_url ) && ! empty( $redirect_url ) ) {
				wp_safe_redirect( $redirect_url, 301 );
				exit;
			}
		}
	}
);


/**
 * Parses the content type and slug from the current request URI.
 *
 * @since 1.0.0
 * @return array{type: string, slug: string}
 */
function astseo_parse_type_and_slug_from_uri() {
	$site_path       = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	$request_uri_raw = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$request_uri     = trim( (string) wp_parse_url( $request_uri_raw, PHP_URL_PATH ), '/' );

	// Remove base path if site is in subdirectory.
	if ( ! empty( $site_path ) && strpos( $request_uri, $site_path ) === 0 ) {
		$request_uri = trim( substr( $request_uri, strlen( $site_path ) ), '/' );
	}

	// Skip if this looks like an admin or system URL.
	if ( strpos( $request_uri, 'wp-admin' ) !== false ||
		strpos( $request_uri, 'wp-login' ) !== false ||
		strpos( $request_uri, 'wp-cron' ) !== false ||
		strpos( $request_uri, 'xmlrpc' ) !== false ) {
		return array(
			'type' => '',
			'slug' => '',
		);
	}

	$parts = explode( '/', $request_uri );

	// Handle category URLs like /category/slug/.
	if ( count( $parts ) >= 2 && 'category' === $parts[0] ) {
		$slug = $parts[1] ?? '';
		// Only process if slug is not empty and doesn't contain special characters.
		if ( ! empty( $slug ) && preg_match( '/^[a-zA-Z0-9-_]+$/', $slug ) ) {
			return array(
				'type' => 'category',
				'slug' => $slug,
			);
		}
	}

	// Handle single slug (could be category or other) — but be more restrictive.
	if ( count( $parts ) === 1 ) {
		$slug = $parts[0] ?? '';
		// Only process if slug looks like a valid slug.
		if ( ! empty( $slug ) && preg_match( '/^[a-zA-Z0-9-_]+$/', $slug ) && strlen( $slug ) > 1 ) {
			return array(
				'type' => '',
				'slug' => $slug,
			);
		}
	}

	// Handle multi-part URLs for 301 redirects (e.g., /old-page/subpage).
	if ( count( $parts ) > 1 ) {
		$slug = implode( '/', $parts );
		// Check if this looks like a valid path.
		if ( ! empty( $slug ) && preg_match( '/^[a-zA-Z0-9-_\/]+$/', $slug ) ) {
			return array(
				'type' => 'other',
				'slug' => $slug,
			);
		}
	}

	return array(
		'type' => '',
		'slug' => '',
	);
}
