<?php
/**
 * 404 Monitor — noise filtering.
 *
 * Pure functions with no WordPress calls (aside from the ABSPATH guard), so
 * the rules that decide what counts as a real 404 worth logging can be
 * tested directly.
 *
 * Ported from the github/main line's modules/redirect-404-monitor/detect.php.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Patterns ignored unless the site owner says otherwise.
 *
 * Scanners and browser chrome generate a constant drizzle of 404s that no one
 * will ever create a redirect for. Logging them buries the handful of URLs
 * that actually matter, which is the whole point of the screen.
 *
 * @return string[] Glob-ish patterns, matched case-insensitively.
 */
function astseo_404_default_ignore_patterns() {
	return array(
		'wp-admin*',
		'wp-login*',
		'wp-cron*',
		'xmlrpc*',
		'wp-content/*',
		'wp-includes/*',
		'favicon.ico',
		'apple-touch-icon*',
		'robots.txt',
		'ads.txt',
		'sitemap*.xml',
		'*.php',
		'*.env',
		'.git/*',
		'.well-known/*',
	);
}

/**
 * Ignore patterns in force: defaults plus anything the site owner added.
 *
 * @return string[]
 */
function astseo_404_ignore_patterns() {
	$custom = (string) get_option( 'astute_404_ignore_patterns', '' );
	$lines  = preg_split( '/\r\n|\r|\n/', $custom );
	$extra  = array();

	foreach ( (array) $lines as $line ) {
		$line = trim( $line );
		if ( '' !== $line ) {
			$extra[] = $line;
		}
	}

	return array_merge( astseo_404_default_ignore_patterns(), $extra );
}

/**
 * Match a path against one glob-ish pattern.
 *
 * Supports `*` as a wildcard; everything else is literal.
 *
 * @param string $path    Path to check, without a leading slash.
 * @param string $pattern Pattern.
 * @return bool
 */
function astseo_404_matches_pattern( $path, $pattern ) {
	$pattern = trim( (string) $pattern );
	if ( '' === $pattern ) {
		return false;
	}

	$pattern = trim( $pattern, '/' );
	$regex   = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';

	return 1 === preg_match( $regex, (string) $path );
}

/**
 * The requested path relative to the site's home, without slashes at either end.
 *
 * On a site installed in a subfolder (example.com/blog/) the request path
 * starts with that folder, so it is removed before the ignore patterns are
 * matched and before the path is logged. Redirects are matched the same way.
 *
 * @param string $path      Request path, e.g. /blog/old-post/.
 * @param string $home_path Path of the home URL, e.g. /blog. Empty at the domain root.
 * @return string
 */
function astseo_404_relative_path( $path, $home_path ) {
	$path      = trim( (string) $path, '/' );
	$home_path = trim( (string) $home_path, '/' );

	if ( '' === $home_path ) {
		return $path;
	}

	// Whole folder names only, so /blog does not swallow the start of /blogging-tips.
	if ( 0 === strcasecmp( $path, $home_path ) ) {
		return '';
	}
	if ( 0 === stripos( $path, $home_path . '/' ) ) {
		return trim( substr( $path, strlen( $home_path ) + 1 ), '/' );
	}

	return $path;
}

/**
 * Whether a 404 should be ignored rather than logged.
 *
 * @param string   $path     Path to check, without a leading slash.
 * @param string[] $patterns Ignore patterns.
 * @return bool
 */
function astseo_404_should_ignore( $path, $patterns ) {
	$path = (string) $path;

	// The site root 404ing is a theme problem, not a redirect candidate.
	if ( '' === $path ) {
		return true;
	}

	foreach ( (array) $patterns as $pattern ) {
		if ( astseo_404_matches_pattern( $path, $pattern ) ) {
			return true;
		}
	}

	return false;
}
