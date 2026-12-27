<?php
/**
 * Organization Schema — bootstrap.
 *
 * Outputs Organization (or Person) and WebSite JSON-LD on every page via
 * wp_head. Powers Google's Knowledge Panel and the sitelinks searchbox.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin.php';

/**
 * Default option values for astute_organization_schema.
 *
 * @return array<string,mixed>
 */
function astseo_org_schema_defaults() {
	return array(
		'enabled'          => 0,
		'website_schema'   => 1,
		'org_type'         => 'Organization',
		'name'             => '',
		'url'              => '',
		'logo_url'         => '',
		'description'      => '',
		'social_facebook'  => '',
		'social_twitter'   => '',
		'social_instagram' => '',
		'social_linkedin'  => '',
		'social_youtube'   => '',
		'social_pinterest' => '',
	);
}

/**
 * Build the list of JSON-LD schema blocks to output for this module.
 *
 * Returns an empty array when the module is disabled or no organisation name
 * has been set. Otherwise returns up to two blocks: an optional WebSite block
 * (with SearchAction) and the Organisation/Person block.
 *
 * @return list<array<string,mixed>>
 */
function astseo_org_schema_build() {
	$opts = wp_parse_args(
		(array) get_option( 'astute_organization_schema', array() ),
		astseo_org_schema_defaults()
	);

	if ( empty( $opts['enabled'] ) || '' === trim( (string) $opts['name'] ) ) {
		return array();
	}

	$out = array();

	// WebSite block with SearchAction (sitelinks searchbox).
	if ( ! empty( $opts['website_schema'] ) ) {
		$out[] = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'WebSite',
			'url'             => home_url( '/' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/' ) . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	// Organisation / Person block.
	$org_type = in_array( $opts['org_type'], array( 'Organization', 'Person' ), true )
		? $opts['org_type']
		: 'Organization';

	$block = array(
		'@context' => 'https://schema.org',
		'@type'    => $org_type,
		'name'     => $opts['name'],
		'url'      => ! empty( $opts['url'] ) ? $opts['url'] : home_url( '/' ),
	);

	if ( ! empty( $opts['description'] ) ) {
		$block['description'] = $opts['description'];
	}

	if ( ! empty( $opts['logo_url'] ) ) {
		$block['logo'] = array(
			'@type' => 'ImageObject',
			'url'   => $opts['logo_url'],
		);
	}

	$social_keys = array(
		'social_facebook',
		'social_twitter',
		'social_instagram',
		'social_linkedin',
		'social_youtube',
		'social_pinterest',
	);
	$same_as     = array();
	foreach ( $social_keys as $key ) {
		if ( ! empty( $opts[ $key ] ) ) {
			$same_as[] = $opts[ $key ];
		}
	}
	if ( ! empty( $same_as ) ) {
		$block['sameAs'] = $same_as;
	}

	$out[] = $block;

	return $out;
}

/**
 * Output all Organisation schema blocks as JSON-LD <script> tags on wp_head.
 */
function astseo_org_schema_output() {
	$blocks = astseo_org_schema_build();
	foreach ( $blocks as $block ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with JSON_HEX_TAG escapes < and > so the JSON cannot close the script element
		echo '<script type="application/ld+json">' . wp_json_encode( $block, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . PHP_EOL;
	}
}
add_action( 'wp_head', 'astseo_org_schema_output' );
