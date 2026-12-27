<?php
/**
 * Internal Link Checker — batch scanner.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes one batch of published posts, extracting and resolving same-domain
 * anchor href values, then upserts results into wp_astute_internal_link_issues.
 */
/**
 * Whether an internal URL resolves to something this site actually serves.
 *
 * url_to_postid() answers only for posts and pages, so every other kind of
 * internal link fell through to the HTTP check — which is off by default, so
 * in practice it fell through to "broken". A single link to /news/ was being
 * reported as a broken link on a site where /news/ returns 200, and every
 * category, tag, author and date archive link would have been reported the
 * same way.
 *
 * Resolving them here rather than over HTTP keeps the scan free and makes the
 * answer exact: this asks WordPress what it would serve, instead of guessing.
 *
 * @param string $href Absolute same-domain URL.
 * @return bool
 */
function astseo_ilc_resolves_internally( $href ) {
	$path = trim( (string) wp_parse_url( $href, PHP_URL_PATH ), '/' );

	// The home page.
	if ( '' === $path ) {
		return true;
	}

	// Pagination and feeds do not change what is being linked to.
	// Anchored on the start as well, so /page/2/ and /feed/ — where the whole
	// path is the suffix — reduce to the home page rather than being missed.
	$path = (string) preg_replace( '#(^|/)page/\d+$#', '', $path );
	$path = (string) preg_replace( '#(^|/)(feed|embed|amp)$#', '', $path );
	$path = trim( $path, '/' );

	if ( '' === $path ) {
		return true;
	}

	$url     = home_url( '/' . $path . '/' );
	$post_id = url_to_postid( $url );

	if ( $post_id > 0 ) {
		return 'publish' === get_post_status( $post_id );
	}

	// Term archives, compared against the taxonomy's own permalink so a site
	// that rewrites them — this plugin can strip /category/ — still matches.
	$slug = basename( $path );

	foreach ( get_taxonomies( array( 'public' => true ), 'names' ) as $taxonomy ) {
		$term = get_term_by( 'slug', $slug, $taxonomy );

		if ( ! $term || is_wp_error( $term ) ) {
			continue;
		}

		$link = get_term_link( $term );

		if ( ! is_wp_error( $link ) && trim( (string) wp_parse_url( $link, PHP_URL_PATH ), '/' ) === $path ) {
			return true;
		}
	}

	// Author archives.
	if ( 0 === strpos( $path, 'author/' ) && get_user_by( 'slug', $slug ) ) {
		return true;
	}

	// Post type archives.
	foreach ( get_post_types( array( 'public' => true, 'has_archive' => true ), 'names' ) as $type ) {
		$link = get_post_type_archive_link( $type );

		if ( $link && trim( (string) wp_parse_url( $link, PHP_URL_PATH ), '/' ) === $path ) {
			return true;
		}
	}

	// Date archives: /2025/, /2025/09/, /2025/09/26/.
	if ( preg_match( '#^\d{4}(/\d{2}){0,2}$#', $path ) ) {
		return true;
	}

	return false;
}

function astseo_ilc_scan_batch() {
	global $wpdb;

	$table       = $wpdb->prefix . 'astute_internal_link_issues';
	$del_table   = $wpdb->prefix . 'astute_deleted_content';
	$redir_table = $wpdb->prefix . 'astute_bci_category_redirects';

	$batch_size        = (int) get_option( 'astute_ilc_batch_size', 50 );
	$offset            = (int) get_option( 'astute_ilc_scan_offset', 0 );
	$http_head_enabled = (bool) get_option( 'astute_ilc_http_head_fallback', false );
	$max_head_reqs     = (int) get_option( 'astute_ilc_max_head_requests', 10 );
	$ignore_raw        = (string) get_option( 'astute_ilc_ignore_patterns', '' );
	$ignore_patterns   = array_filter( array_map( 'trim', explode( "\n", $ignore_raw ) ) );

	$home_host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$head_count = 0;

	// Fetch one batch of published posts/pages, stable cursor order by ID ASC.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron batch read; caching would cause stale cursor reads
	$posts = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_content FROM {$wpdb->posts}
			 WHERE post_status = 'publish'
			   AND post_type IN ('post','page')
			 ORDER BY ID ASC
			 LIMIT %d OFFSET %d",
			$batch_size,
			$offset
		)
	);

	if ( empty( $posts ) ) {
		update_option( 'astute_ilc_scan_offset', 0 );
		update_option( 'astute_ilc_last_scan', current_time( 'mysql' ) );
		return;
	}

	foreach ( $posts as $post ) {
		if ( false === strpos( $post->post_content, '<a ' ) ) {
			continue;
		}

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $post->post_content );
		libxml_clear_errors();

		foreach ( $doc->getElementsByTagName( 'a' ) as $a ) {
			$href = trim( $a->getAttribute( 'href' ) );

			if ( ! $href
				|| '#' === $href[0]
				|| 0 === strpos( $href, 'mailto:' )
				|| 0 === strpos( $href, 'tel:' )
				|| 0 === strpos( $href, 'javascript:' )
			) {
				continue;
			}

			// Normalize relative URLs to absolute.
			if ( ! wp_parse_url( $href, PHP_URL_HOST ) ) {
				$href = trailingslashit( home_url() ) . ltrim( $href, '/' );
			}

			$parsed = wp_parse_url( $href );

			// Keep only same-domain links.
			if ( empty( $parsed['host'] ) || $parsed['host'] !== $home_host ) {
				continue;
			}

			// Skip links matching configured ignore patterns.
			$skip = false;
			foreach ( $ignore_patterns as $pattern ) {
				if ( fnmatch( $pattern, $href ) || false !== strpos( $href, $pattern ) ) {
					$skip = true;
					break;
				}
			}
			if ( $skip ) {
				continue;
			}

			$link_text          = trim( $a->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMElement property
			$status             = 'broken';
			$resolution_method  = null;
			$deleted_content_id = null;

			// 1. Ask WordPress what it would serve — posts, pages, and the archives
			//    url_to_postid() knows nothing about. No HTTP request.
			if ( astseo_ilc_resolves_internally( $href ) ) {
				$status            = 'ok';
				$resolution_method = 'url_to_postid';
			}

			// 2. Cross-check wp_astute_deleted_content by slug.
			if ( 'ok' !== $status ) {
				$link_path = isset( $parsed['path'] ) ? rtrim( $parsed['path'], '/' ) : '';
				$link_slug = basename( $link_path );

				if ( $link_slug ) {
					$slug_match = '%/' . $wpdb->esc_like( $link_slug ) . '%';

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron write; no caching applicable
					$deleted = $wpdb->get_row(
						$wpdb->prepare(
							"SELECT id, old_slug FROM `{$del_table}` WHERE old_slug LIKE %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $del_table built from $wpdb->prefix
							$slug_match
						)
					);

					if ( $deleted ) {
						$deleted_content_id = (int) $deleted->id;
						$resolution_method  = 'deleted_content';

						// Mark as 410 if the slug appears in the permanent-removal list.
						$permanent_urls = (array) get_option( 'astute_permanent_urls', array() );
						$is_410         = in_array( $link_path, $permanent_urls, true )
										|| in_array( $link_path . '/', $permanent_urls, true );
						$status         = $is_410 ? '410' : 'broken';

						// If a category redirect rule exists, check whether its target resolves.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron write; no caching applicable
						$redir = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT new_slug FROM `{$redir_table}` WHERE old_slug = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $redir_table built from $wpdb->prefix
								$deleted->old_slug
							)
						);
						if ( $redir && ! url_to_postid( home_url( $redir->new_slug ) ) ) {
							$status = 'redirect_target_missing';
						}
					}
				}
			}

			// 3. HTTP-HEAD fallback (rate-limited per run).
			if ( 'ok' !== $status && $http_head_enabled && $head_count < $max_head_reqs ) {
				$response = wp_remote_head(
					$href,
					array(
						'timeout'     => 5,
						'redirection' => 0,
						'user-agent'  => 'AstuteInternalLinkChecker/1.0',
					)
				);
				++$head_count;

				if ( ! is_wp_error( $response ) ) {
					$code = wp_remote_retrieve_response_code( $response );
					if ( $code >= 200 && $code < 400 ) {
						$status            = 'ok';
						$resolution_method = 'http_head';
					} elseif ( 410 === (int) $code ) {
						$status            = '410';
						$resolution_method = 'http_head';
					}
				}
			}

			// 4. Upsert keyed on (source_post_id, link_url).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron read; no caching applicable
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, status, resolved_at FROM `{$table}` WHERE source_post_id = %d AND link_url = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table built from $wpdb->prefix
					$post->ID,
					$href
				)
			);

			$now = current_time( 'mysql' );

			if ( $existing ) {
				$resolved_at = $existing->resolved_at;
				if ( 'ok' === $status && 'ok' !== $existing->status ) {
					$resolved_at = $now;
				} elseif ( 'ok' !== $status ) {
					$resolved_at = null;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cron write
				$wpdb->update(
					$table,
					array(
						'link_text'          => $link_text,
						'status'             => $status,
						'resolution_method'  => $resolution_method,
						'deleted_content_id' => $deleted_content_id,
						'last_checked'       => $now,
						'resolved_at'        => $resolved_at,
					),
					array( 'id' => (int) $existing->id )
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cron write to custom table
				$wpdb->insert(
					$table,
					array(
						'source_post_id'     => $post->ID,
						'link_url'           => $href,
						'link_text'          => $link_text,
						'status'             => $status,
						'resolution_method'  => $resolution_method,
						'deleted_content_id' => $deleted_content_id,
						'first_detected'     => $now,
						'last_checked'       => $now,
						'resolved_at'        => ( 'ok' === $status ) ? $now : null,
					)
				);
			}
		}
	}

	update_option( 'astute_ilc_scan_offset', $offset + $batch_size );
}
