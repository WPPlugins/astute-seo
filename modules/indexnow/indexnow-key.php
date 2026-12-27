<?php
/**
 * IndexNow key file.
 *
 * IndexNow proves site ownership by fetching https://example.com/<key>.txt
 * and expecting the key as its body. Instead of asking users to upload that
 * file by hand, the plugin answers the request itself — the same way it
 * serves llms.txt — and passes the location explicitly (keyLocation) when
 * submitting URLs.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a string is a valid IndexNow key: 8–128 characters of a-z, A-Z, 0-9 and dashes.
 *
 * @param string $key Candidate key.
 * @return bool
 */
function astseo_indexnow_key_is_valid( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^[a-zA-Z0-9-]{8,128}$/', $key );
}

/**
 * A new random key: 32 lowercase hex characters.
 *
 * @return string
 */
function astseo_indexnow_generate_key() {
	return bin2hex( random_bytes( 16 ) );
}

/**
 * The key to store when the settings form is saved.
 *
 * Blank generates a fresh key (IndexNow should never be left without one);
 * an invalid key is rejected and the current key kept. Pure so it can be
 * unit-tested.
 *
 * @param string $submitted Key typed in the settings form.
 * @param string $current   Key currently stored.
 * @return array{key: string, error: bool}
 */
function astseo_indexnow_resolve_submitted_key( $submitted, $current ) {
	$submitted = trim( (string) $submitted );

	if ( '' === $submitted ) {
		return array(
			'key'   => astseo_indexnow_key_is_valid( $current ) ? $current : astseo_indexnow_generate_key(),
			'error' => false,
		);
	}

	if ( ! astseo_indexnow_key_is_valid( $submitted ) ) {
		return array(
			'key'   => astseo_indexnow_key_is_valid( $current ) ? $current : astseo_indexnow_generate_key(),
			'error' => true,
		);
	}

	return array(
		'key'   => $submitted,
		'error' => false,
	);
}

/**
 * Give the site an IndexNow key if it has none, so submission works with no setup.
 *
 * Runs on init rather than only on activation because replacing the plugin
 * with an uploaded zip does not fire the activation hook. Costs one
 * autoloaded option read once a key exists.
 *
 * @return void
 */
function astseo_indexnow_ensure_key() {
	if ( astseo_indexnow_key_is_valid( (string) get_option( 'astute_indexnow_key', '' ) ) ) {
		return;
	}
	update_option( 'astute_indexnow_key', astseo_indexnow_generate_key() );
}
add_action( 'init', 'astseo_indexnow_ensure_key' );

/**
 * Whether URLs should be sent to IndexNow: switched on and holding a valid key.
 *
 * @return bool
 */
function astseo_indexnow_is_active() {
	return (bool) get_option( 'astute_indexnow_enabled', 0 )
		&& astseo_indexnow_key_is_valid( (string) get_option( 'astute_indexnow_key', '' ) );
}

/**
 * The body to serve for a request path, or null when the path is not the key file.
 *
 * Matches "/<key>.txt" at the site root, allowing for WordPress installed in a
 * subdirectory (the home path is stripped first). Pure so it can be unit-tested.
 *
 * @param string $request_path Path from the request URI (no query string).
 * @param string $key          Configured IndexNow key.
 * @param string $home_path    Path part of home_url(), e.g. '' or '/blog'.
 * @return string|null
 */
function astseo_indexnow_key_file_body( $request_path, $key, $home_path = '' ) {
	if ( ! astseo_indexnow_key_is_valid( $key ) ) {
		return null;
	}

	$home_path = rtrim( (string) $home_path, '/' );
	$path      = (string) $request_path;

	if ( '' !== $home_path ) {
		if ( 0 !== strpos( $path, $home_path . '/' ) ) {
			return null;
		}
		$path = substr( $path, strlen( $home_path ) );
	}

	return '/' . $key . '.txt' === $path ? $key : null;
}

/**
 * Public URL of the key file, sent to IndexNow as keyLocation.
 *
 * @param string $key IndexNow key.
 * @return string
 */
function astseo_indexnow_key_location( $key ) {
	return home_url( '/' . $key . '.txt' );
}

/**
 * Serve the key file. Runs on template_redirect before any template loads; a
 * real file with the same name in the site root is still served by the web
 * server first, so a manually uploaded key keeps working.
 *
 * @return void
 */
function astseo_indexnow_maybe_serve_key_file() {
	$key = (string) get_option( 'astute_indexnow_key', '' );
	if ( '' === $key || ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$request_path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$home_path    = (string) wp_parse_url( home_url(), PHP_URL_PATH );
	$body         = astseo_indexnow_key_file_body( $request_path, $key, $home_path );

	if ( null === $body ) {
		return;
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	header( 'Cache-Control: public, max-age=86400' );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated key (a-z, 0-9, dashes) served as plain text.
	echo $body;
	exit;
}
add_action( 'template_redirect', 'astseo_indexnow_maybe_serve_key_file', 0 );
