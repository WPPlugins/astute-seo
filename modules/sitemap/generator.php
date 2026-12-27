<?php
/**
 * XML Sitemap — XML generation, SQL queries, and request dispatch.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Slug mapping ──────────────────────────────────────────────────────────────

/**
 * Map an internal taxonomy name to its URL slug.
 *
 * WordPress's 'post_tag' taxonomy uses the URL slug 'tag'. All other
 * post types and taxonomies use their own name as the URL slug.
 *
 * @param string $name Internal post-type or taxonomy name.
 * @return string URL slug.
 */
function astseo_sitemap_type_to_slug( $name ) {
	$map = array( 'post_tag' => 'tag' );
	return isset( $map[ $name ] ) ? $map[ $name ] : $name;
}

/**
 * Map a URL slug back to its internal post-type or taxonomy name.
 *
 * @param string $slug URL slug from the rewrite match.
 * @return string Internal name.
 */
function astseo_sitemap_slug_to_type( $slug ) {
	$map = array( 'tag' => 'post_tag' );
	return isset( $map[ $slug ] ) ? $map[ $slug ] : $slug;
}

// ── Request dispatch ──────────────────────────────────────────────────────────

/**
 * Serve a sitemap request when the astute_sitemap_type query var is present.
 *
 * Called from template_redirect. Outputs XML and exits on a valid request.
 */
function astseo_sitemap_serve_request() {
	$slug = get_query_var( 'astute_sitemap_type', '' );
	if ( '' === $slug ) {
		return;
	}

	if ( ! get_option( 'astute_sitemap_enabled', 0 ) || ! astseo_sitemap_is_serving() ) {
		status_header( 404 );
		return;
	}

	astseo_sitemap_redirect_to_home_host();

	$page = max( 1, (int) get_query_var( 'astute_sitemap_page', 1 ) );
	$type = astseo_sitemap_slug_to_type( $slug );

	$post_types = (array) get_option( 'astute_sitemap_post_types', array( 'post', 'page' ) );
	$taxonomies = (array) get_option( 'astute_sitemap_taxonomies', array( 'category', 'post_tag' ) );

	astseo_sitemap_send_headers();

	if ( 'index' === $type ) {
		astseo_sitemap_output_index( $post_types, $taxonomies );
	} elseif ( in_array( $type, $post_types, true ) && post_type_exists( $type ) ) {
		astseo_sitemap_output_post_type( $type, $page );
	} elseif ( in_array( $type, $taxonomies, true ) && taxonomy_exists( $type ) ) {
		astseo_sitemap_output_taxonomy( $type, $page );
	} else {
		status_header( 404 );
	}

	exit;
}

// ── Canonical host ──────────────────────────────────────────────────────────

/**
 * Whether a request arrived on a different host than the site's home URL.
 *
 * Sitemaps are answered before redirect_canonical(), so without this a
 * www./non-www. alias would serve the XML itself — with a stylesheet on the
 * other origin, which browsers refuse, showing a blank page — and search
 * engines would see the sitemap on a host the site redirects away from.
 * Pure so it can be unit-tested.
 *
 * @param string $request_host Host header of the request (may include a port).
 * @param string $home_url     Site home URL.
 * @return bool
 */
function astseo_sitemap_is_foreign_host( $request_host, $home_url ) {
	$home_host = strtolower( (string) wp_parse_url( $home_url, PHP_URL_HOST ) );
	$request   = strtolower( preg_replace( '/:\d+$/', '', trim( (string) $request_host ) ) );

	return '' !== $request && '' !== $home_host && $request !== $home_host;
}

/**
 * Send a sitemap request on an alias host (e.g. www.) to the same path on the home host.
 *
 * @return void
 */
function astseo_sitemap_redirect_to_home_host() {
	if ( ! isset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	if ( ! astseo_sitemap_is_foreign_host( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ), home_url() ) ) {
		return;
	}

	$path      = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$home_path = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) );
	}

	wp_safe_redirect( home_url( $path ), 301, 'Astute SEO Toolkit' );
	exit;
}

// ── HTTP headers ──────────────────────────────────────────────────────────────

/**
 * Send XML headers before any output.
 */
function astseo_sitemap_send_headers() {
	if ( ob_get_level() ) {
		ob_end_clean();
	}
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, follow' );
	header( 'Cache-Control: public, max-age=3600' );
}

// ── XSL processing instruction ────────────────────────────────────────────────

/**
 * Return the <?xml-stylesheet ?> processing instruction line.
 *
 * @return string
 */
function astseo_sitemap_xsl_pi() {
	$xsl = plugins_url( 'sitemap.xsl', __FILE__ );
	return '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl ) . '"?>' . "\n";
}

// ── Index sitemap ─────────────────────────────────────────────────────────────

/**
 * Output the sitemap index XML.
 *
 * @param array $post_types Enabled post type names.
 * @param array $taxonomies Enabled taxonomy names.
 */
function astseo_sitemap_output_index( $post_types, $taxonomies ) {
	$max_urls = (int) get_option( 'astute_sitemap_max_urls', 1000 );

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo astseo_sitemap_xsl_pi(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	foreach ( $post_types as $post_type ) {
		if ( ! post_type_exists( $post_type ) ) {
			continue;
		}
		$count = astseo_sitemap_get_post_count( $post_type );
		if ( ! $count ) {
			continue;
		}
		$pages   = max( 1, (int) ceil( $count / $max_urls ) );
		$slug    = astseo_sitemap_type_to_slug( $post_type );
		$lastmod = astseo_sitemap_post_type_lastmod( $post_type );

		for ( $i = 1; $i <= $pages; $i++ ) {
			$loc = ( 1 === $i )
				? home_url( '/sitemap-' . $slug . '.xml' )
				: home_url( '/sitemap-' . $slug . '-' . $i . '.xml' );

			echo "\t<sitemap>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo "\t\t<loc>" . esc_url( $loc ) . "</loc>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo "\t\t<lastmod>" . esc_xml( $lastmod ) . "</lastmod>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo "\t</sitemap>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	foreach ( $taxonomies as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}
		$count = astseo_sitemap_get_term_count( $taxonomy );
		if ( ! $count ) {
			continue;
		}
		$pages   = max( 1, (int) ceil( $count / $max_urls ) );
		$slug    = astseo_sitemap_type_to_slug( $taxonomy );
		$lastmod = astseo_sitemap_taxonomy_lastmod( $taxonomy );

		for ( $i = 1; $i <= $pages; $i++ ) {
			$loc = ( 1 === $i )
				? home_url( '/sitemap-' . $slug . '.xml' )
				: home_url( '/sitemap-' . $slug . '-' . $i . '.xml' );

			echo "\t<sitemap>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo "\t\t<loc>" . esc_url( $loc ) . "</loc>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( '' !== $lastmod ) {
				echo "\t\t<lastmod>" . esc_xml( $lastmod ) . "</lastmod>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo "\t</sitemap>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	echo '</sitemapindex>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

// ── Post-type sub-sitemap ─────────────────────────────────────────────────────

/**
 * Output a post-type sub-sitemap.
 *
 * @param string $post_type Post type name.
 * @param int    $page      1-based page number.
 */
function astseo_sitemap_output_post_type( $post_type, $page ) {
	$max_urls       = (int) get_option( 'astute_sitemap_max_urls', 1000 );
	$include_images = (bool) get_option( 'astute_sitemap_include_images', 1 );

	$rows = astseo_sitemap_get_posts_for_page( $post_type, $page, $max_urls );

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo astseo_sitemap_xsl_pi(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	$urlset = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
	if ( $include_images ) {
		$urlset .= "\n\t" . 'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';
	}
	$urlset .= '>' . "\n";
	echo $urlset; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	$priority = 'post' === $post_type ? '0.8' : '0.7';

	foreach ( $rows as $row ) {
		$permalink = get_permalink( (int) $row->ID );
		if ( ! $permalink ) {
			continue;
		}
		$lastmod = astseo_sitemap_format_lastmod( $row->post_modified_gmt );
		$images  = $include_images ? astseo_sitemap_extract_images( (int) $row->ID, $row->post_content ) : array();

		astseo_sitemap_echo_url_node( $permalink, $lastmod, 'monthly', $priority, $images );
	}

	echo '</urlset>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

// ── Taxonomy sub-sitemap ──────────────────────────────────────────────────────

/**
 * Output a taxonomy sub-sitemap.
 *
 * @param string $taxonomy Taxonomy name.
 * @param int    $page     1-based page number.
 */
function astseo_sitemap_output_taxonomy( $taxonomy, $page ) {
	$max_urls = (int) get_option( 'astute_sitemap_max_urls', 1000 );
	$rows     = astseo_sitemap_get_terms_for_page( $taxonomy, $page, $max_urls );

	echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo astseo_sitemap_xsl_pi(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	foreach ( $rows as $row ) {
		$link = get_term_link( (int) $row->term_id, $taxonomy );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$lastmod = $row->lastmod ? astseo_sitemap_format_lastmod( $row->lastmod ) : '';

		astseo_sitemap_echo_url_node( $link, $lastmod, 'weekly', '0.6', array() );
	}

	echo '</urlset>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

// ── URL node output ───────────────────────────────────────────────────────────

/**
 * Echo a single <url> node.
 *
 * @param string $loc        Full URL.
 * @param string $lastmod    W3C datetime string, or '' when unknown (the tag is then omitted).
 * @param string $changefreq Changefreq value.
 * @param string $priority   Priority (0.0–1.0).
 * @param array  $images     Array of image data: [['loc','title','caption']].
 */
function astseo_sitemap_echo_url_node( $loc, $lastmod, $changefreq, $priority, $images ) {
	echo "\t<url>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "\t\t<loc>" . esc_url( $loc ) . "</loc>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	if ( '' !== $lastmod ) {
		echo "\t\t<lastmod>" . esc_xml( $lastmod ) . "</lastmod>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo "\t\t<changefreq>" . esc_xml( $changefreq ) . "</changefreq>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "\t\t<priority>" . esc_xml( $priority ) . "</priority>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	foreach ( $images as $image ) {
		echo "\t\t<image:image>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "\t\t\t<image:loc>" . esc_url( $image['loc'] ) . "</image:loc>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( ! empty( $image['title'] ) ) {
			echo "\t\t\t<image:title>" . esc_xml( $image['title'] ) . "</image:title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! empty( $image['caption'] ) ) {
			echo "\t\t\t<image:caption>" . esc_xml( $image['caption'] ) . "</image:caption>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo "\t\t</image:image>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	echo "\t</url>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

// ── SQL queries ───────────────────────────────────────────────────────────────

/**
 * SQL condition excluding posts marked noindex by this plugin, Rank Math or Yoast.
 *
 * Expects the posts table aliased as p. A fixed fragment with no user input and
 * no % characters, so it is safe to interpolate into a prepare()d query.
 *
 * @return string
 */
function astseo_sitemap_not_noindex_sql() {
	global $wpdb;

	// All in One SEO keeps its noindex in its own table, not in post meta.
	$aioseo = astseo_sitemap_aioseo_table();
	$also   = $aioseo ? " AND NOT EXISTS (SELECT 1 FROM {$aioseo} ap WHERE ap.post_id = p.ID AND ap.robots_default = 0 AND ap.robots_noindex = 1)" : '';

	return "NOT EXISTS (
	        SELECT 1 FROM {$wpdb->postmeta} pm
	         WHERE pm.post_id = p.ID
	           AND (
	                ( pm.meta_key = '_astute_seo_robots_noindex' AND pm.meta_value = '1' )
	             OR ( pm.meta_key = 'rank_math_robots' AND LOCATE( 'noindex', pm.meta_value ) > 0 )
	             OR ( pm.meta_key = '_yoast_wpseo_meta-robots-noindex' AND pm.meta_value = '1' )
	           )
	    ){$also}";
}

/**
 * All in One SEO's per-post table, when it exists.
 *
 * @return string Table name, or '' without AIOSEO.
 */
function astseo_sitemap_aioseo_table() {
	static $table = null;

	if ( null === $table ) {
		global $wpdb;
		$name  = $wpdb->prefix . 'aioseo_posts';
		$table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name ? $name : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per request
	}

	return $table;
}

/**
 * Return the total count of indexable published posts for a post type.
 *
 * Result is cached in a transient for 12 hours and invalidated on save/delete.
 *
 * @param string $post_type Post type name.
 * @return int
 */
function astseo_sitemap_get_post_count( $post_type ) {
	$transient_key = 'astute_sitemap_count_' . sanitize_key( $post_type );
	$cached        = get_transient( $transient_key );
	if ( false !== $cached ) {
		return (int) $cached;
	}

	global $wpdb;
	$noindex = astseo_sitemap_not_noindex_sql();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $noindex is a fixed SQL fragment.
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*)
			   FROM {$wpdb->posts} p
			  WHERE p.post_type   = %s
			    AND p.post_status = 'publish'
			    AND p.post_password = ''
			    AND {$noindex}",
			$post_type
		)
	);
	// phpcs:enable

	set_transient( $transient_key, $count, 12 * HOUR_IN_SECONDS );
	return $count;
}

/**
 * Fetch post rows for a given page of a post-type sub-sitemap.
 *
 * @param string $post_type Post type name.
 * @param int    $page      1-based page number.
 * @param int    $per_page  URLs per page.
 * @return array Array of objects with ID, post_modified_gmt, post_content.
 */
function astseo_sitemap_get_posts_for_page( $post_type, $page, $per_page ) {
	global $wpdb;

	$offset  = ( $page - 1 ) * $per_page;
	$noindex = astseo_sitemap_not_noindex_sql();

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $noindex is a fixed SQL fragment.
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_modified_gmt, p.post_content
			   FROM {$wpdb->posts} p
			  WHERE p.post_type   = %s
			    AND p.post_status = 'publish'
			    AND p.post_password = ''
			    AND {$noindex}
			  ORDER BY p.post_modified DESC
			  LIMIT %d OFFSET %d",
			$post_type,
			$per_page,
			$offset
		)
	);
	// phpcs:enable
}

/**
 * Return the most-recent post_modified_gmt for a post type (W3C datetime).
 *
 * @param string $post_type Post type name.
 * @return string
 */
function astseo_sitemap_post_type_lastmod( $post_type ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$raw = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MAX(post_modified_gmt)
			   FROM {$wpdb->posts}
			  WHERE post_type = %s AND post_status = 'publish'",
			$post_type
		)
	);

	return $raw ? astseo_sitemap_format_lastmod( $raw ) : gmdate( 'Y-m-d\TH:i:s+00:00' );
}

/**
 * Most recent change to a published post in a taxonomy (W3C datetime), or ''.
 *
 * @param string $taxonomy Taxonomy name.
 * @return string
 */
function astseo_sitemap_taxonomy_lastmod( $taxonomy ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$raw = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MAX(p.post_modified_gmt)
			   FROM {$wpdb->term_taxonomy} tt
			   JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			   JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_status = 'publish'
			  WHERE tt.taxonomy = %s AND tt.count > 0",
			$taxonomy
		)
	);

	return $raw ? astseo_sitemap_format_lastmod( $raw ) : '';
}

/**
 * Return the total count of non-empty terms for a taxonomy.
 *
 * @param string $taxonomy Taxonomy name.
 * @return int
 */
function astseo_sitemap_get_term_count( $taxonomy ) {
	$transient_key = 'astute_sitemap_count_' . sanitize_key( $taxonomy );
	$cached        = get_transient( $transient_key );
	if ( false !== $cached ) {
		return (int) $cached;
	}

	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*)
			   FROM {$wpdb->term_taxonomy}
			  WHERE taxonomy = %s AND count > 0",
			$taxonomy
		)
	);

	set_transient( $transient_key, $count, 12 * HOUR_IN_SECONDS );
	return $count;
}

/**
 * Fetch term rows for a given page of a taxonomy sub-sitemap.
 *
 * @param string $taxonomy Taxonomy name.
 * @param int    $page     1-based page number.
 * @param int    $per_page URLs per page.
 * @return array Array of objects with term_id, lastmod.
 */
function astseo_sitemap_get_terms_for_page( $taxonomy, $page, $per_page ) {
	global $wpdb;

	$offset = ( $page - 1 ) * $per_page;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT t.term_id,
			        MAX(p.post_modified_gmt) AS lastmod
			   FROM {$wpdb->terms} t
			   JOIN {$wpdb->term_taxonomy} tt  ON tt.term_id  = t.term_id
			   JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			   JOIN {$wpdb->posts} p            ON p.ID       = tr.object_id
			                                   AND p.post_status = 'publish'
			  WHERE tt.taxonomy = %s
			    AND tt.count    > 0
			  GROUP BY t.term_id
			  ORDER BY lastmod DESC
			  LIMIT %d OFFSET %d",
			$taxonomy,
			$per_page,
			$offset
		)
	);
}

// ── Image extraction ──────────────────────────────────────────────────────────

/**
 * Extract images from a post (featured image + content <img> tags).
 *
 * @param int    $post_id      Post ID.
 * @param string $post_content Raw post_content value.
 * @return array Array of ['loc', 'title', 'caption'] arrays.
 */
function astseo_sitemap_extract_images( $post_id, $post_content ) {
	$images    = array();
	$seen      = array();
	$home_host = wp_parse_url( home_url(), PHP_URL_HOST );

	// Featured image first.
	$thumb_id = (int) get_post_thumbnail_id( $post_id );
	if ( $thumb_id ) {
		$src = wp_get_attachment_image_url( $thumb_id, 'full' );
		if ( $src ) {
			$seen[ $src ] = true;
			$images[]     = array(
				'loc'     => $src,
				'title'   => get_post_field( 'post_title', $thumb_id ),
				'caption' => wp_get_attachment_caption( $thumb_id ),
			);
		}
	}

	// Content images.
	if ( preg_match_all( '/<img[^>]+>/i', $post_content, $img_matches ) ) {
		foreach ( $img_matches[0] as $img_tag ) {
			if ( count( $images ) >= 20 ) {
				break;
			}
			if ( ! preg_match( '/src=["\']([^"\']+)["\']/', $img_tag, $src_m ) ) {
				continue;
			}
			// Absolute, on this site, and not a data URI.
			$src = astseo_sitemap_absolute_image_url( html_entity_decode( $src_m[1], ENT_QUOTES ), home_url( '/' ) );
			if ( '' === $src || wp_parse_url( $src, PHP_URL_HOST ) !== $home_host ) {
				continue;
			}

			if ( isset( $seen[ $src ] ) ) {
				continue;
			}
			$seen[ $src ] = true;

			$alt = '';
			if ( preg_match( '/alt=["\']([^"\']*)["\']/', $img_tag, $alt_m ) ) {
				$alt = $alt_m[1];
			}

			$images[] = array(
				'loc'     => $src,
				'title'   => $alt,
				'caption' => '',
			);
		}
	}

	return $images;
}

/**
 * Make an image src absolute against the site's home URL.
 *
 * Sitemap <image:loc> must be a full URL, but post content can hold relative
 * paths. Returns '' for data URIs and anything that cannot be resolved.
 * Pure so it can be unit-tested.
 *
 * @param string $src      Image src as written in the content.
 * @param string $home_url Site home URL, e.g. https://example.com/.
 * @return string
 */
function astseo_sitemap_absolute_image_url( $src, $home_url ) {
	$src = trim( (string) $src );

	if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
		return '';
	}

	if ( preg_match( '#^https?://#i', $src ) ) {
		return $src;
	}

	$home   = wp_parse_url( $home_url );
	$scheme = isset( $home['scheme'] ) ? $home['scheme'] : 'https';
	$host   = isset( $home['host'] ) ? $home['host'] : '';

	if ( '' === $host ) {
		return '';
	}

	if ( 0 === strpos( $src, '//' ) ) {
		return $scheme . ':' . $src;
	}

	$origin = $scheme . '://' . $host . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

	if ( 0 === strpos( $src, '/' ) ) {
		return $origin . $src;
	}

	// Relative to the home path (WordPress in a subdirectory).
	$path = isset( $home['path'] ) ? rtrim( $home['path'], '/' ) : '';

	return $origin . $path . '/' . preg_replace( '#^(\./)+#', '', $src );
}

// ── Datetime formatting ───────────────────────────────────────────────────────

/**
 * Convert a MySQL UTC datetime string to W3C/ISO 8601 format.
 *
 * @param string $mysql_gmt MySQL datetime in UTC (Y-m-d H:i:s).
 * @return string ISO 8601 datetime with +00:00 timezone suffix.
 */
function astseo_sitemap_format_lastmod( $mysql_gmt ) {
	$ts = strtotime( $mysql_gmt );
	return $ts ? gmdate( 'Y-m-d\TH:i:s+00:00', $ts ) : gmdate( 'Y-m-d\TH:i:s+00:00' );
}

// ── Cache invalidation ────────────────────────────────────────────────────────

/**
 * Delete all cached sitemap counts (called after any post or term change).
 */
function astseo_sitemap_invalidate_count_caches() {
	$post_types = (array) get_option( 'astute_sitemap_post_types', array( 'post', 'page' ) );
	$taxonomies = (array) get_option( 'astute_sitemap_taxonomies', array( 'category', 'post_tag' ) );

	foreach ( array_merge( $post_types, $taxonomies ) as $type ) {
		delete_transient( 'astute_sitemap_count_' . sanitize_key( $type ) );
	}
}

/**
 * Invalidate the noindex-aware count transient when _astute_seo_robots_noindex meta changes.
 *
 * @param int    $meta_id   Meta ID.
 * @param int    $post_id   Post ID.
 * @param string $meta_key  Meta key.
 * @param mixed  $meta_value Meta value.
 */
function astseo_sitemap_invalidate_noindex_caches( $meta_id, $post_id, $meta_key, $meta_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- required by hook signature
	if ( '_astute_seo_robots_noindex' !== $meta_key ) {
		return;
	}
	$post_type = get_post_type( (int) $post_id );
	if ( $post_type ) {
		delete_transient( 'astute_sitemap_count_' . sanitize_key( $post_type ) );
	}
}
