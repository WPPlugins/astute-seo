<?php
/**
 * SEO Importer — AIOSEO data extractor.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The primary meta key used to detect AIOSEO data presence.
 *
 * @return string
 */
function astseo_seo_aioseo_detect_key() {
	return '_aioseo_title';
}

/**
 * AIOSEO 4's per-post table (wp_aioseo_posts), when it exists.
 *
 * AIOSEO 4 moved everything out of post meta into this table, so the v3 meta
 * keys above find nothing on a current install — on blogswizards.net (4.9.3)
 * the importer would have reported no data at all.
 *
 * @return string Table name, or ''.
 */
function astseo_seo_aioseo_table() {
	global $wpdb;
	$name = $wpdb->prefix . 'aioseo_posts';

	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name ? $name : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- detection
}

/**
 * Posts with AIOSEO data: legacy meta, or a v4 row holding anything to import.
 *
 * @return int
 */
function astseo_seo_aioseo_count() {
	global $wpdb;
	$table = astseo_seo_aioseo_table();
	$v3    = astseo_seo_importer_count( astseo_seo_aioseo_detect_key() );
	if ( '' === $table ) {
		return $v3;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix
	$v4 = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE COALESCE(title,'') <> '' OR COALESCE(description,'') <> '' OR COALESCE(canonical_url,'') <> '' OR (robots_default = 0 AND (robots_noindex = 1 OR robots_nofollow = 1)) OR COALESCE(og_title,'') <> '' OR COALESCE(og_description,'') <> '' OR keyphrases LIKE '%\"keyphrase\":\"_%'" );

	return max( $v3, $v4 );
}

/**
 * Converts AIOSEO smart tags to this plugin's variables, or null when the text
 * uses one with no equivalent (it is then skipped rather than copied broken).
 *
 * @param string $value Text with #tags.
 * @return string|null
 */
function astseo_seo_aioseo_convert( $value ) {
	$value = trim( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) );
	$map   = array(
		'#post_title'     => '%title%',
		'#site_title'     => '%sitename%',
		'#tagline'        => '%tagline%',
		'#separator_sa'   => '%sep%',
		'#taxonomy_title' => '%term%',
		'#page_number'    => '%page%',
	);
	if ( ! preg_match_all( '/#[a-z_]+/', $value, $found ) ) {
		return $value;
	}
	foreach ( $found[0] as $tag ) {
		if ( ! isset( $map[ $tag ] ) ) {
			return null;
		}
	}

	return trim( preg_replace( '/\s{2,}/', ' ', strtr( $value, $map ) ) );
}

/**
 * What one AIOSEO 4 row gives this plugin, as meta key => value. Pure.
 *
 * Titles keep their converted variables; descriptions are printed literally,
 * so only plain text is taken. Robots count only when the row overrides the
 * defaults (robots_default = 0), as AIOSEO itself reads them.
 *
 * @param array $row A wp_aioseo_posts row.
 * @return array<string, mixed>
 */
function astseo_seo_aioseo_row_values( array $row ) {
	$out   = array();
	$title = astseo_seo_aioseo_convert( (string) ( $row['title'] ?? '' ) );
	if ( null !== $title && '' !== $title ) {
		$out['_astute_seo_title'] = $title;
	}
	foreach ( array(
		'description'    => '_astute_seo_description',
		'og_title'       => '_astute_og_title',
		'og_description' => '_astute_og_description',
	) as $column => $key ) {
		$text = astseo_seo_aioseo_convert( (string) ( $row[ $column ] ?? '' ) );
		if ( null !== $text && '' !== $text && ! preg_match( '/%[a-z_]+%/i', $text ) ) {
			$out[ $key ] = $text;
		}
	}
	if ( '' !== trim( (string) ( $row['canonical_url'] ?? '' ) ) ) {
		$out['_astute_seo_canonical'] = trim( (string) $row['canonical_url'] );
	}
	if ( isset( $row['robots_default'] ) && 0 === (int) $row['robots_default'] ) {
		if ( 1 === (int) ( $row['robots_noindex'] ?? 0 ) ) {
			$out['_astute_seo_robots_noindex'] = true;
		}
		if ( 1 === (int) ( $row['robots_nofollow'] ?? 0 ) ) {
			$out['_astute_seo_robots_nofollow'] = true;
		}
	}
	$phrases = json_decode( (string) ( $row['keyphrases'] ?? '' ), true );
	$focus   = is_array( $phrases ) ? trim( (string) ( $phrases['focus']['keyphrase'] ?? '' ) ) : '';
	if ( '' !== $focus ) {
		$out['_astute_focus_keyword'] = $focus;
	}

	return $out;
}

/**
 * AIOSEO 4's site-wide title settings as this plugin's options. Pure.
 *
 * Only what differs from AIOSEO's defaults is stored there; a missing format
 * means AIOSEO's default, which is also this plugin's ("#post_title
 * #separator_sa #site_title"), so nothing needs writing for it.
 *
 * @param array  $options Decoded aioseo_options.
 * @param string $tagline The site's tagline, for a description that is just "#tagline".
 * @return array<string, string>
 */
function astseo_seo_aioseo_settings_map( array $options, $tagline = '' ) {
	$out    = array();
	$search = (array) ( $options['searchAppearance'] ?? array() );
	$global = (array) ( $search['global'] ?? array() );

	$sep = trim( html_entity_decode( (string) ( $global['separator'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
	if ( '' !== $sep ) {
		$out['astute_seo_title_sep'] = $sep;
	}
	foreach ( array(
		'astute_seo_title_template_home'     => $global['siteTitle'] ?? '',
		'astute_seo_title_template_post'     => $search['postTypes']['post']['title'] ?? '',
		'astute_seo_title_template_page'     => $search['postTypes']['page']['title'] ?? '',
		'astute_seo_title_template_category' => $search['taxonomies']['category']['title'] ?? '',
	) as $option => $format ) {
		$converted = '' !== trim( (string) $format ) ? astseo_seo_aioseo_convert( (string) $format ) : null;
		if ( null !== $converted && '' !== $converted ) {
			$out[ $option ] = $converted;
		}
	}

	$description = trim( (string) ( $global['metaDescription'] ?? '' ) );
	if ( '#tagline' === $description && '' !== trim( (string) $tagline ) ) {
		$out['astute_seo_home_description'] = trim( (string) $tagline );
	} elseif ( '' !== $description && ! preg_match( '/#[a-z_]+/', $description ) ) {
		$out['astute_seo_home_description'] = html_entity_decode( $description, ENT_QUOTES, 'UTF-8' );
	}

	return $out;
}

/**
 * Copy AIOSEO's site-wide title settings into this plugin.
 *
 * @return array<string, string> The options written.
 */
function astseo_seo_import_settings_from_aioseo() {
	$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
	$map     = astseo_seo_aioseo_settings_map( is_array( $options ) ? $options : array(), (string) get_option( 'blogdescription', '' ) );
	foreach ( $map as $option => $value ) {
		update_option( $option, $value );
	}

	return $map;
}

/**
 * Imports AIOSEO data for a single post into Astute SEO meta keys.
 *
 * Returns one of: 'migrated', 'skipped', 'empty', 'error'.
 *
 * @param int  $post_id   Post ID.
 * @param bool $overwrite Whether to overwrite existing Astute SEO values.
 * @return string
 */
function astseo_seo_import_post_from_aioseo( $post_id, $overwrite ) {
	$any_written = false;
	$any_source  = false;

	// ── String mappings ───────────────────────────────────────────────────────
	$string_maps = array(
		'_aioseo_title'         => '_astute_seo_title',
		'_aioseo_description'   => '_astute_seo_description',
		'_aioseo_canonical_url' => '_astute_seo_canonical',
	);

	foreach ( $string_maps as $source_key => $our_key ) {
		$source_val = get_post_meta( $post_id, $source_key, true );

		if ( '' === $source_val || false === $source_val ) {
			continue;
		}

		$any_source = true;

		if ( ! $overwrite ) {
			$existing = get_post_meta( $post_id, $our_key, true );
			if ( '' !== $existing && false !== $existing ) {
				continue;
			}
		}

		update_post_meta( $post_id, $our_key, $source_val );
		$any_written = true;
	}

	// ── Robots ────────────────────────────────────────────────────────────────
	// AIOSEO stores noindex/nofollow as '1' in separate meta keys.
	$noindex_map = array(
		'_aioseo_noindex'  => '_astute_seo_robots_noindex',
		'_aioseo_nofollow' => '_astute_seo_robots_nofollow',
	);

	foreach ( $noindex_map as $source_key => $our_key ) {
		$source_val = get_post_meta( $post_id, $source_key, true );

		if ( '1' !== (string) $source_val ) {
			continue;
		}

		$any_source = true;

		if ( ! $overwrite ) {
			$existing = get_post_meta( $post_id, $our_key, true );
			if ( '' !== $existing && false !== $existing ) {
				continue;
			}
		}

		update_post_meta( $post_id, $our_key, true );
		$any_written = true;
	}

	// AIOSEO 4: its own table.
	$table = astseo_seo_aioseo_table();
	if ( '' !== $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );
		foreach ( is_array( $row ) ? astseo_seo_aioseo_row_values( $row ) : array() as $our_key => $value ) {
			$any_source = true;
			if ( ! $overwrite ) {
				$existing = get_post_meta( $post_id, $our_key, true );
				if ( '' !== $existing && false !== $existing ) {
					continue;
				}
			}
			update_post_meta( $post_id, $our_key, $value );
			$any_written = true;
		}
	}

	if ( ! $any_source ) {
		return 'empty';
	}
	if ( $any_written ) {
		return 'migrated';
	}
	return 'skipped';
}
