<?php
/**
 * XML Sitemap — conflict detection.
 *
 * Two sitemaps advertising the same URLs is worse than none: the robots.txt
 * Sitemap: line can only usefully point at one, Search Console reports the
 * loser as a duplicate, and the site owner cannot tell which file a crawler
 * actually read. So the default is to stand down when another plugin is
 * already serving sitemaps, and to say so plainly in the settings screen
 * rather than silently doing nothing.
 *
 * The decision is separated from the detection so the rule can be tested
 * without installing Rank Math.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Valid values for the sitemap mode setting.
 *
 * @return string[]
 */
function astseo_sitemap_modes() {
	return array( 'auto', 'force', 'off' );
}

/**
 * Decide whether to serve sitemaps.
 *
 * @param string   $mode      auto|force|off.
 * @param string[] $conflicts Labels of plugins already serving sitemaps.
 * @return array{serve: bool, reason: string}
 */
function astseo_sitemap_resolve_mode( $mode, $conflicts = array() ) {
	$mode      = in_array( $mode, astseo_sitemap_modes(), true ) ? $mode : 'auto';
	$conflicts = array_values( array_filter( array_map( 'strval', (array) $conflicts ) ) );

	if ( 'off' === $mode ) {
		return array(
			'serve'  => false,
			'reason' => 'disabled',
		);
	}

	if ( 'force' === $mode ) {
		return array(
			'serve'  => true,
			'reason' => empty( $conflicts ) ? 'enabled' : 'forced_despite_conflict',
		);
	}

	if ( ! empty( $conflicts ) ) {
		return array(
			'serve'  => false,
			'reason' => 'conflict',
		);
	}

	return array(
		'serve'  => true,
		'reason' => 'enabled',
	);
}

/**
 * Whether Rank Math is serving sitemaps.
 *
 * Rank Math keeps its enabled modules in a flat option, so the check is for
 * the sitemap module specifically rather than the plugin as a whole — Rank
 * Math with sitemaps switched off is not a conflict.
 *
 * @return bool
 */
function astseo_sitemap_rank_math_active() {
	if ( ! defined( 'RANK_MATH_VERSION' ) && ! class_exists( 'RankMath' ) ) {
		return false;
	}

	$modules = get_option( 'rank_math_modules', array() );

	if ( ! is_array( $modules ) ) {
		return false;
	}

	return in_array( 'sitemap', $modules, true );
}

/**
 * Whether Yoast SEO is serving sitemaps.
 *
 * @return bool
 */
function astseo_sitemap_yoast_active() {
	if ( ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'WPSEO_Options' ) ) {
		return false;
	}

	$options = get_option( 'wpseo', array() );

	if ( ! is_array( $options ) ) {
		return true; // Yoast present, options unreadable: assume it serves.
	}

	// Yoast enables sitemaps by default and only stores the flag when changed.
	return ! isset( $options['enable_xml_sitemap'] ) || ! empty( $options['enable_xml_sitemap'] );
}

/**
 * Whether All in One SEO's sitemap is on.
 *
 * AIOSEO keeps every setting in one JSON option; its sitemap is on unless
 * sitemap.general.enable is false. On blogswizards.net it served
 * /sitemap.xml, so both plugins would have answered the same address.
 *
 * @return bool
 */
function astseo_sitemap_aioseo_active() {
	if ( ! defined( 'AIOSEO_VERSION' ) && ! function_exists( 'aioseo' ) ) {
		return false;
	}

	return astseo_sitemap_aioseo_serves( get_option( 'aioseo_options', '' ) );
}

/**
 * Whether AIOSEO's stored options leave its sitemap on.
 *
 * @param mixed $raw The aioseo_options value (JSON).
 * @return bool
 */
function astseo_sitemap_aioseo_serves( $raw ) {
	$options = is_string( $raw ) ? json_decode( $raw, true ) : $raw;

	if ( ! is_array( $options ) ) {
		return true; // AIOSEO present, options unreadable: assume it serves.
	}

	return ! isset( $options['sitemap']['general']['enable'] ) || ! empty( $options['sitemap']['general']['enable'] );
}

/**
 * Plugins currently serving sitemaps alongside this one.
 *
 * @return string[] Human-readable labels.
 */
function astseo_sitemap_detect_conflicts() {
	$conflicts = array();

	if ( astseo_sitemap_rank_math_active() ) {
		$conflicts[] = 'Rank Math';
	}

	if ( astseo_sitemap_yoast_active() ) {
		$conflicts[] = 'Yoast SEO';
	}

	if ( astseo_sitemap_aioseo_active() ) {
		$conflicts[] = 'All in One SEO';
	}

	/**
	 * Filters the list of conflicting sitemap providers.
	 *
	 * @param string[] $conflicts Plugin labels.
	 */
	return (array) apply_filters( 'astute_sitemap_conflicts', $conflicts );
}

/**
 * Whether this plugin should serve sitemaps right now.
 *
 * @return bool
 */
function astseo_sitemap_is_serving() {
	static $resolved = null;

	if ( null !== $resolved ) {
		return $resolved;
	}

	$decision = astseo_sitemap_resolve_mode(
		(string) get_option( 'astute_sitemap_mode', 'auto' ),
		astseo_sitemap_detect_conflicts()
	);

	$resolved = (bool) $decision['serve'];

	return $resolved;
}
