<?php
/**
 * Breadcrumb Schema — bootstrap.
 *
 * Outputs a JSON-LD BreadcrumbList on wp_head for posts, pages, archives,
 * and search results. Stands down when another SEO plugin is active (see
 * astseo_seo_is_suppressed()), so a page never carries two breadcrumb trails.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin.php';

/**
 * Build a BreadcrumbList schema array for the current page, or null when
 * breadcrumbs are not applicable (front page, disabled, fewer than two items).
 *
 * @return array<string,mixed>|null
 */
function astseo_breadcrumb_schema_build() {
	if ( ! (bool) get_option( 'astute_breadcrumb_schema_enabled', 1 ) ) {
		return null;
	}

	// Rank Math, Yoast and AIOSEO output their own BreadcrumbList; two on one page
	// is a duplicate (same conflict setting as SEO Meta).
	if ( function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ) {
		return null;
	}

	// No breadcrumbs on the site's front page. A separate posts page (/blog/)
	// is is_home() too, but it sits under Home: it was left without any
	// (tech-world-news.com, 2026-10-31).
	if ( is_front_page() ) {
		return null;
	}

	$home_label = (string) get_option( 'astute_breadcrumb_home_label', __( 'Home', 'astute-seo' ) );
	if ( '' === $home_label ) {
		$home_label = __( 'Home', 'astute-seo' );
	}

	$items = array();
	$pos   = 1;

	$items[] = array(
		'@type'    => 'ListItem',
		'position' => $pos++,
		'name'     => $home_label,
		'item'     => home_url( '/' ),
	);

	if ( is_home() ) {
		$blog = (int) get_option( 'page_for_posts' );
		if ( $blog <= 0 ) {
			return null;
		}
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos,
			'name'     => get_the_title( $blog ),
			'item'     => (string) get_permalink( $blog ),
		);

	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) ) {
			return null;
		}

		if ( 'post' === $post->post_type ) {
			$cats = get_the_category( $post->ID );
			if ( ! empty( $cats ) ) {
				$cat       = $cats[0];
				$ancestors = array_reverse( get_ancestors( $cat->term_id, 'category' ) );
				foreach ( $ancestors as $anc_id ) {
					$anc = get_term( $anc_id, 'category' );
					if ( $anc instanceof WP_Term ) {
						$items[] = array(
							'@type'    => 'ListItem',
							'position' => $pos++,
							'name'     => $anc->name,
							'item'     => get_term_link( $anc ),
						);
					}
				}
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => $cat->name,
					'item'     => get_term_link( $cat ),
				);
			}
		} elseif ( 'page' === $post->post_type && $post->post_parent ) {
			$ancestors = array_reverse( get_ancestors( $post->ID, 'page' ) );
			foreach ( $ancestors as $anc_id ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => get_the_title( $anc_id ),
					'item'     => (string) get_permalink( $anc_id ),
				);
			}
		}

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos,
			'name'     => get_the_title( $post->ID ),
			'item'     => (string) get_permalink( $post->ID ),
		);

	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( ! ( $term instanceof WP_Term ) ) {
			return null;
		}

		$taxonomy  = $term->taxonomy;
		$ancestors = array_reverse( get_ancestors( $term->term_id, $taxonomy ) );
		foreach ( $ancestors as $anc_id ) {
			$anc = get_term( $anc_id, $taxonomy );
			if ( $anc instanceof WP_Term ) {
				$items[] = array(
					'@type'    => 'ListItem',
					'position' => $pos++,
					'name'     => $anc->name,
					'item'     => get_term_link( $anc ),
				);
			}
		}

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos,
			'name'     => $term->name,
			'item'     => get_term_link( $term ),
		);

	} elseif ( is_author() ) {
		$author = get_queried_object();
		if ( ! ( $author instanceof WP_User ) ) {
			return null;
		}
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos,
			'name'     => $author->display_name,
			'item'     => get_author_posts_url( $author->ID ),
		);

	} elseif ( is_date() ) {
		$year  = (int) get_query_var( 'year' );
		$month = (int) get_query_var( 'monthnum' );
		$day   = (int) get_query_var( 'day' );

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos++,
			'name'     => (string) $year,
			'item'     => get_year_link( $year ),
		);

		if ( is_month() || is_day() ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos++,
				// translators: Month name formatted for breadcrumb, e.g. "March".
				'name'     => date_i18n( 'F', mktime( 0, 0, 0, $month, 1, $year ) ),
				'item'     => get_month_link( $year, $month ),
			);
		}

		if ( is_day() ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $pos,
				'name'     => (string) $day,
				'item'     => get_day_link( $year, $month, $day ),
			);
		}
	} elseif ( is_search() ) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => $pos,
			/* translators: %s: search query string */
			'name'     => sprintf( __( 'Search results for "%s"', 'astute-seo' ), get_search_query() ),
			'item'     => get_search_link(),
		);

	} else {
		return null;
	}

	if ( count( $items ) < 2 ) {
		return null;
	}

	return array(
		'@context'        => 'https://schema.org',
		'@type'           => 'BreadcrumbList',
		'itemListElement' => $items,
	);
}

/**
 * Echo the BreadcrumbList JSON-LD block on wp_head.
 */
function astseo_breadcrumb_schema_output() {
	$schema = astseo_breadcrumb_schema_build();
	if ( null === $schema ) {
		return;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with JSON_HEX_TAG escapes < and > so the JSON cannot close the script element
	echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . PHP_EOL;
}
add_action( 'wp_head', 'astseo_breadcrumb_schema_output' );
