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

		// Narrow the rules by the last part of the address, then compare whole addresses.
		$home    = home_url( '/' );
		$uri     = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request = astseo_redirect_address_parts( $uri, $home );
		if ( null === $request || ( '' === $request['path'] && '' === $request['query'] ) || preg_match( '#(^|/)(xmlrpc|wp-cron)\.php$#', $request['path'] ) ) {
			return;
		}
		$slug = $request['path'];

		$row_cache_key = 'redirect_row_' . md5( $uri );
		$row           = wp_cache_get( $row_cache_key, $cache_group );
		if ( false === $row ) {
			$row  = null;
			$last = basename( preg_replace( '#/page/\d+$#', '', $request['path'] ) );
			if ( '' === $last ) {
				$last = $request['query'];
			}
			$plain      = '%' . $wpdb->esc_like( $last ) . '%';
			$encoded    = '%' . $wpdb->esc_like( rawurlencode( $last ) ) . '%';
			$candidates = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE old_slug LIKE %s OR old_slug LIKE %s ORDER BY id", $plain, $encoded ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery
			$best       = 0;
			foreach ( (array) $candidates as $candidate ) {
				$score = astseo_redirect_match( $candidate->old_slug, $candidate->type, $uri, $home );
				if ( $score > $best ) {
					$best = $score;
					$row  = $candidate;
				}
			}

			wp_cache_set( $row_cache_key, $row, $cache_group, MINUTE_IN_SECONDS );
		}

		if ( $row ) {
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

			if ( is_wp_error( $redirect_url ) || empty( $redirect_url ) ) {
				return;
			}
			// A rule that leads back to the same address would loop.
			$target = astseo_redirect_address_parts( $redirect_url, $home );
			if ( $target === $request ) {
				return;
			}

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

			// The site owner chose this target, so another domain is allowed for this one redirect.
			$target_host = wp_parse_url( $redirect_url, PHP_URL_HOST );
			if ( $target_host ) {
				add_filter(
					'allowed_redirect_hosts',
					static function ( $hosts ) use ( $target_host ) {
						$hosts[] = $target_host;
						return $hosts;
					}
				);
			}
			wp_safe_redirect( $redirect_url, 301 );
			exit;
		}
	}
);


/**
 * Splits an address (a full URL, a path or a bare slug) into the parts rules are compared on.
 *
 * @param string $address  Address as saved in a rule, or requested by a visitor.
 * @param string $home_url The site's home address.
 * @return array{path: string, query: string}|null Null for an address on another domain.
 */
function astseo_redirect_address_parts( $address, $home_url ) {
	$address = trim( (string) $address );
	$bare    = static function ( $host ) {
		return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
	};

	if ( preg_match( '#^(https?:)?//#i', $address ) ) {
		if ( $bare( wp_parse_url( $address, PHP_URL_HOST ) ) !== $bare( wp_parse_url( $home_url, PHP_URL_HOST ) ) ) {
			return null;
		}
		$address = (string) wp_parse_url( $address, PHP_URL_PATH ) . '?' . (string) wp_parse_url( $address, PHP_URL_QUERY );
	}

	$address = explode( '#', $address )[0];
	$pieces  = explode( '?', $address, 2 );
	$path    = trim( rawurldecode( $pieces[0] ), '/' );

	// A site installed in a folder: rules may be saved with or without it.
	$folder = trim( (string) wp_parse_url( $home_url, PHP_URL_PATH ), '/' );
	if ( '' !== $folder && 0 === strpos( $path . '/', $folder . '/' ) ) {
		$path = trim( substr( $path, strlen( $folder ) ), '/' );
	}

	return array(
		'path'  => strtolower( $path ),
		'query' => isset( $pieces[1] ) ? $pieces[1] : '',
	);
}

/**
 * How well a saved rule matches a requested address. The whole address has to
 * match: a rule never applies to an address it only contains.
 *
 * @param string $rule     The rule's old address.
 * @param string $type     The rule's type (post, page, category, other).
 * @param string $request  Requested address, path and query.
 * @param string $home_url The site's home address.
 * @return int 0 for no match, 1 for the same path, 2 for the same path and query.
 */
function astseo_redirect_match( $rule, $type, $request, $home_url ) {
	$old = astseo_redirect_address_parts( $rule, $home_url );
	$new = astseo_redirect_address_parts( $request, $home_url );

	if ( null === $old || null === $new || ( '' === $old['path'] && '' === $old['query'] ) ) {
		return 0;
	}

	if ( '' !== $old['query'] ) {
		return ( $old['path'] === $new['path'] && $old['query'] === $new['query'] ) ? 2 : 0;
	}

	if ( $old['path'] === $new['path'] ) {
		return 1;
	}

	// A category saved by its slug also covers its archive address and later pages.
	if ( 'category' === $type && false === strpos( $old['path'], '/' )
		&& preg_match( '#^category/' . preg_quote( $old['path'], '#' ) . '(/page/\d+)?$#', $new['path'] ) ) {
		return 1;
	}

	return 0;
}
