<?php
/**
 * Site Verification — service registry, code extraction and validation.
 *
 * Pure functions with no WordPress calls.
 *
 * The logic worth having here is extraction: every one of these services hands
 * you a complete <meta> tag to copy, and people paste the whole thing. Storing
 * that verbatim emits a nested tag that verifies nothing, and the failure is
 * invisible until verification quietly never completes.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verification services and the meta name each one expects.
 *
 * @return array<string, array{name: string, label: string, help: string}>
 */
function astseo_verify_services() {
	return array(
		'google'    => array(
			'name'  => 'google-site-verification',
			'label' => __( 'Google Search Console', 'astute-seo' ),
			'help'  => __( 'Search Console → Settings → Ownership verification → HTML tag.', 'astute-seo' ),
		),
		'bing'      => array(
			'name'  => 'msvalidate.01',
			'label' => __( 'Bing Webmaster Tools', 'astute-seo' ),
			'help'  => __( 'Bing Webmaster Tools → Site verification → Option 1, HTML meta tag.', 'astute-seo' ),
		),
		'yandex'    => array(
			'name'  => 'yandex-verification',
			'label' => __( 'Yandex Webmaster', 'astute-seo' ),
			'help'  => __( 'Yandex Webmaster → Site settings → Verification → Meta tag.', 'astute-seo' ),
		),
		'baidu'     => array(
			'name'  => 'baidu-site-verification',
			'label' => __( 'Baidu Webmaster', 'astute-seo' ),
			'help'  => __( 'Baidu Ziyuan → Site verification → HTML tag.', 'astute-seo' ),
		),
		'pinterest' => array(
			'name'  => 'p:domain_verify',
			'label' => __( 'Pinterest', 'astute-seo' ),
			'help'  => __( 'Pinterest Business → Claim → Add HTML tag.', 'astute-seo' ),
		),
		'facebook'  => array(
			'name'  => 'facebook-domain-verification',
			'label' => __( 'Meta / Facebook domain', 'astute-seo' ),
			'help'  => __( 'Meta Business Suite → Brand safety → Domains → Meta-tag verification.', 'astute-seo' ),
		),
		'norton'    => array(
			'name'  => 'norton-safeweb-site-verification',
			'label' => __( 'Norton Safe Web', 'astute-seo' ),
			'help'  => __( 'Norton Safe Web → Site owners → Validate with meta tag.', 'astute-seo' ),
		),
	);
}

/**
 * Maximum length any verification code is allowed to be.
 *
 * Comfortably above every real code; a value longer than this is paste
 * accident, not a token.
 */
const ASTSEO_VERIFY_MAX_LENGTH = 255;

/**
 * Pull the verification code out of whatever was pasted.
 *
 * Accepts a bare code, or a full `<meta>` tag in any attribute order and with
 * either quote style. Returns an empty string when nothing usable is found.
 *
 * @param string $raw Pasted value.
 * @return string
 */
function astseo_verify_extract_code( $raw ) {
	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return '';
	}

	// A pasted tag may arrive HTML-encoded, from a textarea round trip.
	if ( false !== strpos( $raw, '&lt;' ) || false !== strpos( $raw, '&quot;' ) ) {
		$raw = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
		$raw = trim( $raw );
	}

	// Not a tag at all: treat the whole thing as the code.
	if ( false === strpos( $raw, '<' ) ) {
		return trim( $raw );
	}

	// content="..." in either quote style, regardless of attribute order.
	if ( preg_match( '#\bcontent\s*=\s*(["\'])(.*?)\1#is', $raw, $matches ) ) {
		return trim( $matches[2] );
	}

	// Unquoted attribute value, which some consoles emit.
	if ( preg_match( '#\bcontent\s*=\s*([^\s"\'>]+)#is', $raw, $matches ) ) {
		return trim( $matches[1] );
	}

	return '';
}

/**
 * Whether an extracted code is plausibly a verification token.
 *
 * Deliberately permissive about the alphabet, because these differ per
 * service, but strict about the characters that would break out of an
 * attribute or signal that a whole tag was stored by mistake.
 *
 * @param string $code Extracted code.
 * @return bool
 */
function astseo_verify_is_valid_code( $code ) {
	$code = (string) $code;

	if ( '' === $code ) {
		return false;
	}
	if ( strlen( $code ) > ASTSEO_VERIFY_MAX_LENGTH ) {
		return false;
	}

	return 1 === preg_match( '#^[A-Za-z0-9_\-\.:=+/]+$#', $code );
}

/**
 * Normalise a pasted value into a storable code.
 *
 * @param string $raw Pasted value.
 * @return array{code: string, error: string} Error is empty when the code is usable.
 */
function astseo_verify_normalize( $raw ) {
	$raw = trim( (string) $raw );

	if ( '' === $raw ) {
		return array(
			'code'  => '',
			'error' => '',
		);
	}

	$code = astseo_verify_extract_code( $raw );

	if ( '' === $code ) {
		return array(
			'code'  => '',
			'error' => __( 'Could not find a verification code in that. Paste either the code itself or the whole meta tag.', 'astute-seo' ),
		);
	}

	if ( ! astseo_verify_is_valid_code( $code ) ) {
		return array(
			'code'  => '',
			'error' => __( 'That does not look like a verification code. Check for stray characters or extra text.', 'astute-seo' ),
		);
	}

	return array(
		'code'  => $code,
		'error' => '',
	);
}

/**
 * Build the meta tags for a set of stored codes.
 *
 * @param array<string, string> $codes Codes keyed by service.
 * @return array<int, array{name: string, content: string}> Tags to emit, in registry order.
 */
function astseo_verify_build_tags( $codes ) {
	$services = astseo_verify_services();
	$tags     = array();

	foreach ( $services as $key => $service ) {
		$code = isset( $codes[ $key ] ) ? trim( (string) $codes[ $key ] ) : '';

		if ( '' === $code || ! astseo_verify_is_valid_code( $code ) ) {
			continue;
		}

		$tags[] = array(
			'name'    => $service['name'],
			'content' => $code,
		);
	}

	return $tags;
}
