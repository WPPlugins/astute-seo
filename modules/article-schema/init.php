<?php
/**
 * Article Schema — bootstrap.
 *
 * Outputs a JSON-LD Article/BlogPosting/NewsArticle block on wp_head for
 * singular posts. The schema type and enabled post types are configurable
 * from the admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin.php';

/**
 * Whether a post's own schema type already covers the Article family.
 *
 * The block-editor sidebar in modules/schema-generator lets an editor set one
 * schema type for a single post, and it prints on wp_head at priority 5 —
 * before this module, which prints the site-wide default at priority 10. When
 * that per-post choice is itself an Article, both fire and the page carries
 * two NewsArticle blocks: exactly what the Rank Math guard above exists to
 * prevent, only from our own code. The per-post choice is the more specific
 * intent, so it wins and the site-wide default stands down.
 *
 * FAQPage, HowTo, Product, Review and Event do not collide. A news article
 * with an FAQ section is legitimately both, so those keep the site-wide
 * Article alongside them.
 *
 * @param mixed $per_post_type The _astute_schema_type meta value, if any.
 * @return bool
 */
function astseo_article_schema_per_post_collides( $per_post_type ) {
	if ( ! is_string( $per_post_type ) || '' === $per_post_type ) {
		return false;
	}

	return in_array( $per_post_type, array( 'Article', 'NewsArticle', 'BlogPosting' ), true );
}

/**
 * Build an Article JSON-LD schema array for the current singular post, or
 * return null when output is not applicable (disabled, not singular, or the
 * queried post type is not in the configured list).
 *
 * @return array<string,mixed>|null
 */
function astseo_article_schema_build() {
	if ( ! (bool) get_option( 'astute_article_schema_enabled', 0 ) ) {
		return null;
	}

	// Rank Math, Yoast and AIOSEO output their own Article schema; two blocks for one page confuse search engines.
	if ( function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ) {
		return null;
	}

	if ( ! is_singular() ) {
		return null;
	}

	$allowed_types = array( 'Article', 'BlogPosting', 'NewsArticle' );
	$schema_type   = (string) get_option( 'astute_article_schema_type', 'BlogPosting' );
	if ( ! in_array( $schema_type, $allowed_types, true ) ) {
		$schema_type = 'BlogPosting';
	}

	$post_types = (array) get_option( 'astute_article_schema_post_types', array( 'post' ) );
	if ( empty( $post_types ) ) {
		$post_types = array( 'post' );
	}

	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) ) {
		return null;
	}

	if ( ! in_array( $post->post_type, $post_types, true ) ) {
		return null;
	}

	$post_id = $post->ID;

	// And the sibling module, for the same reason. See the note on
	// astseo_article_schema_per_post_collides().
	if ( astseo_article_schema_per_post_collides( get_post_meta( $post_id, '_astute_schema_type', true ) ) ) {
		return null;
	}

	// Headline — capped at 110 characters.
	$headline = get_the_title( $post_id );
	if ( mb_strlen( $headline ) > 110 ) {
		$headline = mb_substr( $headline, 0, 110 );
	}

	/*
	 * Author, read from the post itself.
	 *
	 * get_the_author() reads the global $authordata, which the_post() sets up
	 * inside The Loop — and wp_head fires before the loop runs. So every
	 * article on Tech World News carried author {"name": "", "url":
	 * ".../author/"}: no name at all, and a URL that 404s. Google requires an
	 * author on Article types, so the whole block was being published invalid.
	 *
	 * get_post_field() asks the post who wrote it, which does not depend on
	 * where in the request this runs.
	 */
	$author_id   = (int) get_post_field( 'post_author', $post_id );
	$author_name = $author_id ? (string) get_the_author_meta( 'display_name', $author_id ) : '';
	$author      = null;

	if ( '' !== trim( $author_name ) ) {
		$author = array(
			'@type' => 'Person',
			'name'  => $author_name,
			'url'   => get_author_posts_url( $author_id ),
		);
		// The author's public profiles (modules/author-profile), so the byline
		// links to a real, checkable person.
		$same_as = function_exists( 'astseo_author_profile_urls' ) ? astseo_author_profile_urls( $author_id ) : array();
		if ( array() !== $same_as ) {
			$author['sameAs'] = $same_as;
		}
	}

	// Publisher.
	$publisher = array(
		'@type' => 'Organization',
		'name'  => get_bloginfo( 'name' ),
	);
	$logo_url  = (string) get_option( 'astute_article_schema_logo', '' );
	if ( '' !== $logo_url ) {
		$publisher['logo'] = array(
			'@type' => 'ImageObject',
			'url'   => $logo_url,
		);
	}

	$schema = array(
		'@context'      => 'https://schema.org',
		'@type'         => $schema_type,
		'headline'      => $headline,
		'url'           => (string) get_permalink( $post_id ),
		'datePublished' => get_the_date( 'c', $post_id ),
		'dateModified'  => get_the_modified_date( 'c', $post_id ),
		'publisher'     => $publisher,
	);

	// Left out entirely when there is no name. An empty or null author is worse
	// than none: it makes the Article block invalid rather than merely sparse.
	if ( null !== $author ) {
		$schema['author'] = $author;
	}

	// Description: SEO meta → excerpt → content snippet (30 words).
	// For a password-protected post, use only an explicit SEO description; never
	// expose its excerpt or opening content in the public schema.
	$description = (string) get_post_meta( $post_id, '_astute_seo_description', true );
	if ( '' === $description && ! post_password_required( $post ) ) {
		$description = (string) get_the_excerpt( $post_id );
		if ( '' === $description ) {
			$description = (string) wp_trim_words( $post->post_content, 30, '' );
		}
	}
	if ( '' !== $description ) {
		$schema['description'] = $description;
	}

	// Image: OG image override (attachment ID) takes priority, then featured image.
	$image_url   = '';
	$og_image_id = (int) get_post_meta( $post_id, '_astute_og_image', true );
	if ( $og_image_id > 0 ) {
		$og_src = wp_get_attachment_image_url( $og_image_id, 'large' );
		if ( $og_src ) {
			$image_url = (string) $og_src;
		}
	}
	if ( '' === $image_url && has_post_thumbnail( $post_id ) ) {
		$thumb_url = get_the_post_thumbnail_url( $post_id, 'large' );
		if ( $thumb_url ) {
			$image_url = (string) $thumb_url;
		}
	}
	if ( '' !== $image_url ) {
		$schema['image'] = $image_url;
	}

	return $schema;
}

/**
 * Echo the Article JSON-LD block on wp_head.
 */
function astseo_article_schema_output() {
	$schema = astseo_article_schema_build();
	if ( null === $schema ) {
		return;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with JSON_HEX_TAG escapes < and > so the JSON cannot close the script element
	echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . PHP_EOL;
}
add_action( 'wp_head', 'astseo_article_schema_output' );
