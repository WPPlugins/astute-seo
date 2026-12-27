<?php
/**
 * SEO Importer — Yoast SEO data extractor.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the Yoast SEO meta key definitions used for detection and mapping.
 *
 * @return array { source_key: string, our_key: string, type: 'string'|'robots_noindex'|'robots_nofollow' }[]
 */
function astseo_seo_yoast_mappings() {
	return array(
		array(
			'source_key' => '_yoast_wpseo_title',
			'our_key'    => '_astute_seo_title',
			'type'       => 'string',
		),
		array(
			'source_key' => '_yoast_wpseo_metadesc',
			'our_key'    => '_astute_seo_description',
			'type'       => 'string',
		),
		array(
			'source_key' => '_yoast_wpseo_canonical',
			'our_key'    => '_astute_seo_canonical',
			'type'       => 'string',
		),
		array(
			'source_key' => '_yoast_wpseo_meta-robots-noindex',
			'our_key'    => '_astute_seo_robots_noindex',
			'type'       => 'robots_noindex',
		),
		array(
			'source_key' => '_yoast_wpseo_meta-robots-nofollow',
			'our_key'    => '_astute_seo_robots_nofollow',
			'type'       => 'robots_nofollow',
		),
	);
}

/**
 * The primary meta key used to detect Yoast SEO data presence.
 *
 * @return string
 */
function astseo_seo_yoast_detect_key() {
	return '_yoast_wpseo_title';
}

/**
 * Imports Yoast SEO data for a single post into Astute SEO meta keys.
 *
 * Returns one of: 'migrated', 'skipped', 'empty', 'error'.
 *
 * @param int  $post_id   Post ID.
 * @param bool $overwrite Whether to overwrite existing Astute SEO values.
 * @return string
 */
function astseo_seo_import_post_from_yoast( $post_id, $overwrite ) {
	$any_written = false;
	$any_source  = false;

	foreach ( astseo_seo_yoast_mappings() as $mapping ) {
		$source_val = get_post_meta( $post_id, $mapping['source_key'], true );

		if ( '' === $source_val || false === $source_val ) {
			continue;
		}

		$any_source = true;

		// Skip if destination already set and we're not overwriting.
		if ( ! $overwrite ) {
			$existing = get_post_meta( $post_id, $mapping['our_key'], true );
			if ( '' !== $existing && false !== $existing ) {
				continue;
			}
		}

		switch ( $mapping['type'] ) {
			case 'robots_noindex':
				// Yoast: '1' = noindex, '2' = force-index, '' = default.
				update_post_meta( $post_id, $mapping['our_key'], '1' === $source_val );
				$any_written = true;
				break;

			case 'robots_nofollow':
				// Yoast: '1' = nofollow.
				update_post_meta( $post_id, $mapping['our_key'], '1' === $source_val );
				$any_written = true;
				break;

			default:
				update_post_meta( $post_id, $mapping['our_key'], $source_val );
				$any_written = true;
				break;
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
