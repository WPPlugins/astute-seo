<?php
/**
 * SEO Importer — Rank Math data extractor.
 *
 * Copies per-post SEO data (title, description, focus keyword, canonical,
 * robots, social title/description/image) and the site-wide title settings.
 * Rank Math titles and descriptions may contain variables; those this plugin
 * understands are converted, and a value using any other variable is skipped
 * so the post falls back to the title template / description fallback instead
 * of showing "%variable%" text.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rank Math meta keys whose presence means a post has Rank Math data.
 *
 * @return string[]
 */
function astseo_seo_rankmath_detect_keys() {
	return array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_facebook_image_id' );
}

/**
 * The primary meta key used to detect Rank Math data presence (kept for callers of the old API).
 *
 * @return string
 */
function astseo_seo_rankmath_detect_key() {
	return 'rank_math_focus_keyword';
}

/**
 * Convert a Rank Math title/description to this plugin's variables.
 *
 * Returns the converted string, or null when it uses a variable this plugin
 * does not support. Text with a bare percent sign ("up 45%") is not a variable.
 * Pure so it can be unit-tested.
 *
 * @param string $value Rank Math value.
 * @return string|null
 */
function astseo_seo_rankmath_convert( $value ) {
	$value = trim( (string) $value );
	$map   = array(
		'%title%'    => '%title%',
		'%sitename%' => '%sitename%',
		'%sitedesc%' => '%tagline%',
		'%sep%'      => '%sep%',
		'%page%'     => '%page%',
		'%term%'     => '%term%',
	);

	if ( ! preg_match_all( '/%[a-z_]+%/i', $value, $found ) ) {
		return $value;
	}
	foreach ( $found[0] as $variable ) {
		if ( ! isset( $map[ strtolower( $variable ) ] ) ) {
			return null;
		}
	}

	$out = strtr( $value, $map );

	return trim( preg_replace( '/\s{2,}/', ' ', $out ) );
}

/**
 * The first keyword of a Rank Math focus keyword list ("a,b,c" → "a").
 *
 * @param string $value Comma-separated keywords.
 * @return string
 */
function astseo_seo_rankmath_primary_keyword( $value ) {
	$parts = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );

	return empty( $parts ) ? '' : (string) reset( $parts );
}

/**
 * Rank Math's robots directives as a list of lower-case strings.
 *
 * Pure. Accepts the array Rank Math saves, a serialized or comma-separated
 * string, or nothing.
 *
 * @param mixed $raw Value of the 'rank_math_robots' post meta.
 * @return string[]
 */
function astseo_seo_rankmath_robots( $raw ) {
	if ( is_string( $raw ) ) {
		$raw = maybe_unserialize( $raw );
	}
	if ( is_string( $raw ) ) {
		$raw = explode( ',', $raw );
	}
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $directive ) {
		if ( is_scalar( $directive ) && '' !== trim( (string) $directive ) ) {
			$out[] = strtolower( trim( (string) $directive ) );
		}
	}

	return $out;
}

/**
 * Imports Rank Math SEO data for a single post into Astute SEO meta keys.
 *
 * Returns one of: 'migrated', 'skipped', 'empty', 'error'.
 *
 * @param int  $post_id   Post ID.
 * @param bool $overwrite Whether to overwrite existing Astute SEO values.
 * @return string
 */
function astseo_seo_import_post_from_rankmath( $post_id, $overwrite ) {
	$any_written = false;
	$any_source  = false;

	$write = function ( $our_key, $value ) use ( $post_id, $overwrite, &$any_written ) {
		if ( '' === $value || null === $value ) {
			return;
		}
		if ( ! $overwrite ) {
			$existing = get_post_meta( $post_id, $our_key, true );
			if ( '' !== $existing && false !== $existing ) {
				return;
			}
		}
		update_post_meta( $post_id, $our_key, $value );
		$any_written = true;
	};

	$get = function ( $key ) use ( $post_id, &$any_source ) {
		$value = get_post_meta( $post_id, $key, true );
		// Only plain values are read this way; arrays have their own readers.
		if ( '' === $value || false === $value || ! is_scalar( $value ) ) {
			return '';
		}
		$any_source = true;

		return (string) $value;
	};

	// Texts that may hold variables: converted, or skipped when unsupported.
	$title = $get( 'rank_math_title' );
	if ( '' !== $title ) {
		$write( '_astute_seo_title', astseo_seo_rankmath_convert( $title ) );
	}
	foreach ( array(
		'rank_math_description'          => '_astute_seo_description',
		'rank_math_facebook_title'       => '_astute_og_title',
		'rank_math_facebook_description' => '_astute_og_description',
	) as $source_key => $our_key ) {
		$value = $get( $source_key );
		if ( '' === $value ) {
			continue;
		}
		$converted = astseo_seo_rankmath_convert( $value );
		// Descriptions are output literally, so only plain text is copied.
		if ( null !== $converted && ! preg_match( '/%[a-z_]+%/i', $converted ) ) {
			$write( $our_key, $converted );
		}
	}

	$write( '_astute_seo_canonical', esc_url_raw( $get( 'rank_math_canonical_url' ) ) );
	$write( '_astute_focus_keyword', astseo_seo_rankmath_primary_keyword( $get( 'rank_math_focus_keyword' ) ) );

	$image_id = absint( $get( 'rank_math_facebook_image_id' ) );
	if ( $image_id > 0 ) {
		$write( '_astute_og_image', $image_id );
	}

	// Robots: Rank Math stores an array, which get_post_meta() returns already
	// unserialized; an older or hand-edited value may still be a string.
	$robots = astseo_seo_rankmath_robots( get_post_meta( $post_id, 'rank_math_robots', true ) );
	if ( ! empty( $robots ) ) {
		$any_source = true;
	}

	if ( in_array( 'noindex', $robots, true ) ) {
		$write( '_astute_seo_robots_noindex', true );
	}
	if ( in_array( 'nofollow', $robots, true ) ) {
		$write( '_astute_seo_robots_nofollow', true );
	}

	if ( ! $any_source ) {
		return 'empty';
	}

	return $any_written ? 'migrated' : 'skipped';
}

/**
 * Map Rank Math's site-wide title settings to this plugin's options.
 *
 * Pure: takes the 'rank-math-options-titles' array, returns option => value
 * for the settings that convert cleanly (unsupported variables are left out).
 *
 * @param array $titles Rank Math titles options.
 * @return array<string, string>
 */
function astseo_seo_rankmath_settings_map( array $titles ) {
	$out = array();

	if ( isset( $titles['title_separator'] ) && '' !== trim( (string) $titles['title_separator'] ) ) {
		$out['astute_seo_title_sep'] = trim( (string) $titles['title_separator'] );
	}

	foreach ( array(
		'pt_post_title'      => 'astute_seo_title_template_post',
		'pt_page_title'      => 'astute_seo_title_template_page',
		'tax_category_title' => 'astute_seo_title_template_category',
		'homepage_title'     => 'astute_seo_title_template_home',
	) as $source => $target ) {
		if ( empty( $titles[ $source ] ) ) {
			continue;
		}
		$converted = astseo_seo_rankmath_convert( (string) $titles[ $source ] );
		if ( null !== $converted && '' !== $converted ) {
			$out[ $target ] = $converted;
		}
	}

	if ( ! empty( $titles['homepage_description'] ) && ! preg_match( '/%[a-z_]+%/i', (string) $titles['homepage_description'] ) ) {
		$out['astute_seo_home_description'] = trim( (string) $titles['homepage_description'] );
	}

	return $out;
}

/**
 * Copy Rank Math's site-wide title settings into this plugin.
 *
 * @return array<string, string> The options written.
 */
function astseo_seo_import_settings_from_rankmath() {
	$titles = get_option( 'rank-math-options-titles', array() );
	$map    = astseo_seo_rankmath_settings_map( is_array( $titles ) ? $titles : array() );

	// "Strip category base": keep category URLs exactly as Rank Math served them.
	$general = get_option( 'rank-math-options-general', array() );
	if ( is_array( $general ) && 'on' === ( $general['strip_category_base'] ?? '' ) ) {
		$map['astute_strip_category_base'] = 1;
	}

	foreach ( $map as $option => $value ) {
		update_option( $option, $value );
	}

	return $map;
}
