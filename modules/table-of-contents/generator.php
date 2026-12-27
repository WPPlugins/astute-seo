<?php
/**
 * TOC generator — content parsing, ID injection, and HTML builder.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * In-request cache for heading data keyed by post ID.
 *
 * Call with both arguments to store; call with only $post_id to retrieve.
 * Returns false when nothing is cached for that ID.
 *
 * @param int        $post_id  Post ID.
 * @param array|null $headings Heading list to store, or null to read.
 * @return array|false Cached heading list or false.
 */
function astseo_toc_headings_cache( $post_id, $headings = null ) {
	static $store = array();
	$key          = (int) $post_id;
	if ( null !== $headings ) {
		$store[ $key ] = $headings;
	}
	return isset( $store[ $key ] ) ? $store[ $key ] : false;
}

/**
 * Parses headings from content HTML, injects id attributes into heading tags,
 * and returns the heading list alongside the modified content string.
 *
 * Headings that already carry an id attribute keep their existing id.
 * Duplicate heading texts get a numeric suffix (-2, -3, …).
 *
 * @param string $content Post content HTML.
 * @param array  $levels  Heading tag names to include, e.g. array( 'h2', 'h3' ).
 * @return array { headings: list<array{ tag, level, text, id }>, content: string }
 */
function astseo_toc_process_content( $content, $levels ) {
	$id_counts = array();
	$headings  = array();

	$modified = preg_replace_callback(
		'/<(h[2-4])([^>]*)>(.*?)<\/\1>/is',
		function ( $m ) use ( $levels, &$id_counts, &$headings ) {
			$tag   = strtolower( $m[1] );
			$attrs = $m[2];
			$inner = $m[3];
			$text  = wp_strip_all_tags( $inner );

			if ( ! in_array( $tag, $levels, true ) || '' === trim( $text ) ) {
				return $m[0];
			}

			// Re-use an existing id attribute if present.
			if ( preg_match( '/\bid=["\']([^"\']+)["\']/', $attrs, $id_m ) ) {
				$id      = $id_m[1];
				$new_tag = $m[0];
			} else {
				$base = sanitize_title( $text );
				if ( '' === $base ) {
					$base = 'toc-heading';
				}
				if ( isset( $id_counts[ $base ] ) ) {
					$id_counts[ $base ]++;
					$id = $base . '-' . $id_counts[ $base ];
				} else {
					$id_counts[ $base ] = 1;
					$id                 = $base;
				}
				$new_tag = '<' . $tag . ' id="' . esc_attr( $id ) . '"' . $attrs . '>' . $inner . '</' . $tag . '>';
			}

			$headings[] = array(
				'tag'   => $tag,
				'level' => (int) substr( $tag, 1 ),
				'text'  => $text,
				'id'    => $id,
			);

			return $new_tag;
		},
		$content
	);

	return array(
		'headings' => $headings,
		'content'  => null !== $modified ? $modified : $content,
	);
}

/**
 * Builds the TOC nav HTML from a list of headings.
 *
 * Uses a flat ordered list with depth CSS classes so skipped heading levels
 * (e.g. h2 → h4) never produce invalid nested markup.
 *
 * @param array  $headings    Heading records from astseo_toc_process_content().
 * @param string $title       Label shown above the list.
 * @param bool   $collapsible Whether to wrap the list in a <details> element.
 * @param bool   $collapsed   Whether <details> starts in the closed state.
 * @return string TOC HTML, or empty string when $headings is empty.
 */
function astseo_toc_build_html( $headings, $title, $collapsible, $collapsed ) {
	if ( empty( $headings ) ) {
		return '';
	}

	$levels    = array_column( $headings, 'level' );
	$min_level = min( $levels );

	$html = '<nav class="astute-toc" aria-label="' . esc_attr__( 'Table of Contents', 'astute-seo' ) . '">';

	if ( $collapsible ) {
		$open  = $collapsed ? '' : ' open';
		$html .= '<details' . $open . '>';
		$html .= '<summary class="astute-toc__title">' . esc_html( $title ) . '</summary>';
	} else {
		$html .= '<p class="astute-toc__title">' . esc_html( $title ) . '</p>';
	}

	// The list is flat, so each item carries its own number: sub-items restart
	// at "a" under every parent instead of continuing the parent's count.
	$counts = array();
	$html  .= '<ol class="astute-toc__list">';
	foreach ( $headings as $heading ) {
		$depth            = $heading['level'] - $min_level;
		$counts[ $depth ] = ( $counts[ $depth ] ?? 0 ) + 1;
		$counts           = array_filter( $counts, fn( $d ) => $d <= $depth, ARRAY_FILTER_USE_KEY );
		$html            .= '<li class="astute-toc__item astute-toc__item--depth-' . absint( $depth ) . '" value="' . absint( $counts[ $depth ] ) . '">';
		$html            .= '<a href="#' . esc_attr( $heading['id'] ) . '" class="astute-toc__link">' . esc_html( $heading['text'] ) . '</a>';
		$html            .= '</li>';
	}
	$html .= '</ol>';

	if ( $collapsible ) {
		$html .= '</details>';
	}

	$html .= '</nav>';

	return $html;
}

/**
 * Returns the heading level tags that should be scanned for a given post,
 * applying per-post overrides over the site-wide default for the post type.
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type Post type slug.
 * @return string[] Valid heading level strings, e.g. array( 'h2', 'h3' ).
 */
function astseo_toc_resolve_levels( $post_id, $post_type ) {
	$valid    = array( 'h2', 'h3', 'h4' );
	$override = get_post_meta( $post_id, '_astute_toc_heading_levels', true );

	if ( ! empty( $override ) ) {
		$levels = explode( ',', $override );
	} else {
		$type_key = ( 'page' === $post_type ) ? 'page' : 'post';
		$levels   = (array) get_option( 'astute_toc_heading_levels_' . $type_key, array( 'h2', 'h3' ) );
	}

	$filtered = array();
	foreach ( $levels as $l ) {
		if ( in_array( $l, $valid, true ) ) {
			$filtered[] = $l;
		}
	}

	return empty( $filtered ) ? array( 'h2', 'h3' ) : array_values( $filtered );
}

/**
 * Main entry point: decides whether a TOC should be shown for the post,
 * processes the content to inject heading IDs, and returns the results.
 *
 * Returns null when no TOC should be output (globally disabled, per-post
 * disabled, or fewer headings than the configured minimum).
 *
 * @param string $content Post content HTML (as received by the_content filter).
 * @param int    $post_id Post ID.
 * @return array|null { toc: string, content: string, headings: array } or null.
 */
function astseo_toc_maybe_generate( $content, $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return null;
	}

	if ( get_post_meta( $post_id, '_astute_toc_disabled', true ) ) {
		return null;
	}

	$levels = astseo_toc_resolve_levels( $post_id, $post->post_type );
	$result = astseo_toc_process_content( $content, $levels );

	$min = (int) get_option( 'astute_toc_min_headings', 3 );
	if ( count( $result['headings'] ) < $min ) {
		return null;
	}

	$title       = (string) get_option( 'astute_toc_title', __( 'Table of Contents', 'astute-seo' ) );
	$collapsible = (bool) get_option( 'astute_toc_collapsible', false );
	$collapsed   = (bool) get_option( 'astute_toc_collapsed_default', false );

	$toc_html = astseo_toc_build_html( $result['headings'], $title, $collapsible, $collapsed );

	return array(
		'toc'      => $toc_html,
		'content'  => $result['content'],
		'headings' => $result['headings'],
	);
}
