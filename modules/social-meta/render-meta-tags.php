<?php
/**
 * Social Meta — front-end Open Graph and Twitter Card output.
 *
 * Reads site-wide settings from astute_social_media_options. Per-post overrides
 * stored in _astute_og_title, _astute_og_description, and _astute_og_image
 * (attachment ID) take priority when set.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Social tag settings, each on unless switched off. A fresh install stored no
 * settings, so every tag was off and a site with no other SEO plugin printed no
 * Open Graph or Twitter tags at all (blogswizards.net, once AIOSEO was off).
 *
 * @return array<string, mixed>
 */
function astseo_social_meta_options() {
	$defaults = array_fill_keys( array( 'og_title', 'og_description', 'og_image', 'og_type', 'og_url', 'twitter_card', 'twitter_title', 'twitter_description', 'twitter_image' ), 1 );

	return wp_parse_args( (array) get_option( 'astute_social_media_options', array() ), $defaults + array( 'defer_to_other_plugin' => 0 ) );
}

if ( ! function_exists( 'astseo_social_image_url' ) ) {

	/**
	 * The address of an image for a shared link: the "large" size, unless that
	 * is a WebP (the performance module saves resized copies as WebP), then the
	 * original upload, which keeps its JPEG or PNG. LinkedIn and some chat apps
	 * show no preview for a WebP.
	 *
	 * @param int $attachment_id Image attachment ID.
	 * @return string URL, or '' when there is none.
	 */
	function astseo_social_image_url( $attachment_id ) {
		if ( $attachment_id <= 0 ) {
			return '';
		}
		$large = (string) wp_get_attachment_image_url( $attachment_id, 'large' );
		if ( '' === $large || ! preg_match( '/\.webp(\?|$)/i', $large ) ) {
			return $large;
		}
		$full = (string) wp_get_attachment_image_url( $attachment_id, 'full' );

		return '' !== $full ? $full : $large;
	}
}

if ( ! function_exists( 'astseo_output_social_meta_tags' ) ) {

	/**
	 * Output Open Graph and Twitter Card meta tags on singular pages.
	 */
	function astseo_output_social_meta_tags() {
		$opts = astseo_social_meta_options();

		if ( ! is_singular() ) {
			astseo_output_archive_social_meta_tags( (array) $opts );
			return;
		}
		if ( ! empty( $opts['defer_to_other_plugin'] ) ) {
			return;
		}
		// Rank Math, Yoast and AIOSEO print their own social tags; don't duplicate them
		// (same conflict setting as the SEO Meta module).
		if ( function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ) {
			return;
		}

		$post = get_post();
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}

		// ── Base values (fallback chain) ──────────────────────────────────────────

		$title = get_the_title( $post );
		if ( '' === $title ) {
			$title = get_bloginfo( 'name' );
		}

		// A custom SEO title may hold variables ("%title% %sep% %sitename%") — use it as printed in <title>.
		if ( '' !== (string) get_post_meta( $post->ID, '_astute_seo_title', true ) && function_exists( 'astseo_seo_post_title' ) ) {
			$title = astseo_seo_post_title( $post->ID );
		}

		// SEO description first (with its excerpt / opening-text fallback), then the tagline.
		// Never derive the description from the body of a password-protected post:
		// astseo_seo_post_description() already guards that; the direct fallback below
		// (used only if the SEO Meta module is absent) must guard it too.
		if ( function_exists( 'astseo_seo_post_description' ) ) {
			$desc = astseo_seo_post_description( $post->ID );
		} elseif ( post_password_required( $post ) ) {
			$desc = '';
		} else {
			$desc = wp_trim_words( wp_strip_all_tags( $post->post_content ), 30 );
		}
		if ( '' === $desc ) {
			$desc = get_bloginfo( 'description' );
		}

		$url = (string) get_permalink( $post );

		$image = '';
		if ( has_post_thumbnail( $post->ID ) ) {
			$image = astseo_social_image_url( (int) get_post_thumbnail_id( $post->ID ) );
		}
		if ( '' === $image ) {
			$custom_logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $custom_logo_id > 0 ) {
				$logo_url = astseo_social_image_url( $custom_logo_id );
				if ( $logo_url ) {
					$image = $logo_url;
				}
			}
		}

		// ── Per-post overrides ────────────────────────────────────────────────────

		$og_title_override = (string) get_post_meta( $post->ID, '_astute_og_title', true );
		$og_desc_override  = (string) get_post_meta( $post->ID, '_astute_og_description', true );
		$og_image_id       = (int) get_post_meta( $post->ID, '_astute_og_image', true );

		if ( '' !== $og_title_override ) {
			$title = $og_title_override;
		}
		if ( '' !== $og_desc_override ) {
			$desc = $og_desc_override;
		}
		if ( $og_image_id > 0 ) {
			$override_url = astseo_social_image_url( $og_image_id );
			if ( $override_url ) {
				$image = $override_url;
			}
		}

		// ── Twitter / X Card ──────────────────────────────────────────────────────

		if ( ! empty( $opts['twitter_card'] ) ) {
			echo '<meta name="twitter:card" content="summary_large_image" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_title'] ) && '' !== $title ) {
			echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_description'] ) && '' !== $desc ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_image'] ) && '' !== $image ) {
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . PHP_EOL;
		}

		// ── Open Graph ────────────────────────────────────────────────────────────

		if ( ! empty( $opts['og_title'] ) && '' !== $title ) {
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_description'] ) && '' !== $desc ) {
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_image'] ) && '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_type'] ) ) {
			// A static homepage is the site, not an article about it.
			echo '<meta property="og:type" content="' . ( is_front_page() ? 'website' : 'article' ) . '" />' . PHP_EOL;
			if ( 'post' === $post->post_type ) {
				echo '<meta property="article:published_time" content="' . esc_attr( get_post_time( 'c', true, $post ) ) . '" />' . PHP_EOL;
				echo '<meta property="article:modified_time" content="' . esc_attr( get_post_modified_time( 'c', true, $post ) ) . '" />' . PHP_EOL;
			}
		}
		if ( ! empty( $opts['og_url'] ) && '' !== $url ) {
			echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_title'] ) || ! empty( $opts['og_description'] ) || ! empty( $opts['og_image'] ) ) {
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . PHP_EOL;
		}
	}

	add_action( 'wp_head', 'astseo_output_social_meta_tags' );

	/**
	 * Basic Open Graph / X tags for category, tag and posts-home archives.
	 *
	 * @param array $opts Social Meta settings.
	 * @return void
	 */
	function astseo_output_archive_social_meta_tags( array $opts ) {
		if ( ! empty( $opts['defer_to_other_plugin'] ) || ( function_exists( 'astseo_seo_is_suppressed' ) && astseo_seo_is_suppressed() ) ) {
			return;
		}
		if ( ! ( is_category() || is_tag() || is_tax() || is_home() ) ) {
			return;
		}

		$title = wp_get_document_title();
		$url   = function_exists( 'astseo_seo_archive_canonical' ) ? astseo_seo_archive_canonical() : '';
		$desc  = ( is_category() || is_tag() || is_tax() ) ? wp_strip_all_tags( (string) term_description() ) : (string) get_option( 'astute_seo_home_description', '' );
		$desc  = trim( preg_replace( '/\s+/', ' ', $desc ) );

		if ( ! empty( $opts['og_title'] ) && '' !== $title ) {
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_description'] ) && '' !== $desc ) {
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_type'] ) ) {
			echo '<meta property="og:type" content="website" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_url'] ) && '' !== $url ) {
			echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['og_title'] ) ) {
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . PHP_EOL;
		}
		$image = astseo_social_archive_image();
		if ( ! empty( $opts['og_image'] ) && '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_card'] ) ) {
			echo '<meta name="twitter:card" content="' . ( '' !== $image ? 'summary_large_image' : 'summary' ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_title'] ) && '' !== $title ) {
			echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . PHP_EOL;
		}
		if ( ! empty( $opts['twitter_image'] ) && '' !== $image ) {
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '" />' . PHP_EOL;
		}
	}

	/**
	 * The picture a shared category, tag or blog page shows: the newest post's
	 * featured image there, else the site logo, else the site icon. Archives
	 * had none, so a shared category link showed no picture (all 22 categories
	 * on tech-world-news.com, which has no logo set in WordPress).
	 *
	 * @return string URL, or '' when the site has none of them.
	 */
	function astseo_social_archive_image() {
		global $wp_query;
		foreach ( (array) ( $wp_query->posts ?? array() ) as $listed ) {
			if ( $listed instanceof WP_Post && has_post_thumbnail( $listed ) ) {
				return astseo_social_image_url( (int) get_post_thumbnail_id( $listed ) );
			}
		}
		$logo = (int) get_theme_mod( 'custom_logo' );
		$url  = $logo > 0 ? astseo_social_image_url( $logo ) : '';
		if ( $url ) {
			return (string) $url;
		}

		return (string) get_site_icon_url( 512 );
	}
}
