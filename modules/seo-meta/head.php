<?php
/**
 * SEO Meta — front-end head output.
 *
 * Outputs <title>, meta description, canonical URL, and robots meta.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns true when a known third-party SEO plugin is currently active.
 *
 * @return bool
 */
function astseo_seo_other_plugin_active() {
	return class_exists( 'WPSEO_Options' )           // Yoast SEO.
		|| class_exists( 'RankMath' )                 // Rank Math.
		|| class_exists( 'AIOSEO\Plugin\AIOSEO' );    // AIOSEO.
}

/**
 * Returns true when output should be skipped due to another active SEO plugin
 * and the conflict mode is set to "skip".
 *
 * Modes: "skip" (the other plugin is in charge; this one stands down), "force"
 * (both print), and "astute" (this one is in charge: it prints, and the other
 * plugin's head output is detached — see astseo_seo_take_charge()). "astute"
 * is what a site that has moved to this plugin uses, so switching the old
 * plugin back on doesn't quietly hand SEO back to it.
 *
 * @return bool
 */
function astseo_seo_is_suppressed() {
	return 'skip' === get_option( 'astute_seo_conflict_mode', 'skip' )
		&& astseo_seo_other_plugin_active();
}

/**
 * Whether a hook callback belongs to Yoast, Rank Math or AIOSEO, judged by its
 * class (or a closure's class) or function name. Pure.
 *
 * @param mixed $callback A callback as stored in $wp_filter.
 * @return bool
 */
function astseo_seo_is_foreign_callback( $callback ) {
	$name = '';
	if ( is_string( $callback ) ) {
		$name = $callback;
	} elseif ( is_array( $callback ) && isset( $callback[0] ) ) {
		$name = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
	} elseif ( $callback instanceof Closure ) {
		$scope = ( new ReflectionFunction( $callback ) )->getClosureScopeClass();
		$name  = $scope ? $scope->getName() : '';
	} elseif ( is_object( $callback ) ) {
		$name = get_class( $callback );
	}

	// Namespace separators as slashes, so the pattern needs no escaped backslashes.
	$name = ltrim( str_replace( '\\', '/', $name ), '/' );

	return (bool) preg_match( '#^(AIOSEO/|RankMath(/|$)|Yoast/|WPSEO_|wpseo_|rank_math_|aioseo_)#i', $name );
}

/**
 * Detaches the other SEO plugins' callbacks from one hook.
 *
 * @param string $hook Hook name.
 * @return int Callbacks removed.
 */
function astseo_seo_detach_foreign( $hook ) {
	global $wp_filter;
	if ( empty( $wp_filter[ $hook ] ) || ! ( $wp_filter[ $hook ] instanceof WP_Hook ) ) {
		return 0;
	}
	$removed = 0;
	foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
		foreach ( $callbacks as $entry ) {
			if ( astseo_seo_is_foreign_callback( $entry['function'] ) ) {
				remove_filter( $hook, $entry['function'], $priority );
				++$removed;
			}
		}
	}

	return $removed;
}

/**
 * In "astute" mode with another SEO plugin active, keeps that plugin's tags off
 * the page: its title, meta, robots, canonical, social and schema output all
 * hang off these hooks. Runs after it has registered them (on "wp") and before
 * anything is printed.
 *
 * @return void
 */
function astseo_seo_take_charge() {
	if ( is_admin() || 'astute' !== get_option( 'astute_seo_conflict_mode', 'skip' ) || ! get_option( 'astute_seo_enabled', 0 ) || ! astseo_seo_other_plugin_active() ) {
		return;
	}
	add_filter( 'aioseo_disable', '__return_true' ); // AIOSEO's own off switch, for what it checks itself.
	foreach ( array( 'wp_head', 'pre_get_document_title', 'document_title_parts', 'wp_title', 'wp_robots', 'get_canonical_url', 'language_attributes' ) as $hook ) {
		astseo_seo_detach_foreign( $hook );
	}
}
add_action( 'template_redirect', 'astseo_seo_take_charge', 1 );

/**
 * Processes a title template string, replacing placeholder variables with real values.
 *
 * Supported variables: %title%, %sitename%, %tagline%, %sep%, %term%, %page%.
 *
 * @param string $template Template string.
 * @param int    $post_id  Post ID (0 for archive/home contexts).
 * @return string
 */
function astseo_seo_process_title_template( $template, $post_id = 0 ) {
	$sep      = (string) get_option( 'astute_seo_title_sep', '|' );
	$sitename = get_bloginfo( 'name' );
	$tagline  = get_bloginfo( 'description' );
	$title    = $post_id ? (string) get_the_title( $post_id ) : '';

	$page_num = (int) get_query_var( 'paged' );
	$page_str = ( $page_num > 1 )
		/* translators: %d: page number */
		? ' — ' . sprintf( __( 'Page %d', 'astute-seo' ), $page_num )
		: '';

	$term_name = '';
	if ( is_category() || is_tag() || is_tax() ) {
		$queried = get_queried_object();
		if ( $queried instanceof WP_Term ) {
			$term_name = $queried->name;
		}
	}

	$search  = array( '%title%', '%sitename%', '%tagline%', '%sep%', '%term%', '%page%' );
	$replace = array( $title, $sitename, $tagline, $sep, $term_name, $page_str );

	// Empty variables (e.g. %page% on page 1) must not leave double spaces.
	return trim( preg_replace( '/\s{2,}/', ' ', str_replace( $search, $replace, $template ) ) );
}

/**
 * The SEO title for a post, as printed in <title> (custom title or the post-type template).
 *
 * @param int $post_id Post ID.
 * @return string
 */
function astseo_seo_post_title( $post_id ) {
	$custom = (string) get_post_meta( $post_id, '_astute_seo_title', true );
	if ( '' !== $custom ) {
		return astseo_seo_process_title_template( $custom, $post_id );
	}
	$post     = get_post( $post_id );
	$type_key = ( $post && 'page' === $post->post_type ) ? 'page' : 'post';

	return astseo_seo_process_title_template( (string) get_option( 'astute_seo_title_template_' . $type_key, '%title% %sep% %sitename%' ), $post_id );
}

/**
 * Canonical URL of the current archive (category, tag, taxonomy, posts home), or ''.
 *
 * @return string
 */
function astseo_seo_archive_canonical() {
	$url = '';
	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$link = get_term_link( $term );
			$url  = is_wp_error( $link ) ? '' : (string) $link;
		}
	} elseif ( is_front_page() || is_home() ) {
		$url = is_home() && ! is_front_page() ? (string) get_permalink( (int) get_option( 'page_for_posts' ) ) : home_url( '/' );
	}

	$paged = (int) get_query_var( 'paged' );
	if ( '' !== $url && $paged > 1 ) {
		$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
	}

	return $url;
}

/**
 * Whether this module writes the head tags for the current request.
 *
 * @return bool
 */
function astseo_seo_is_active() {
	return (bool) get_option( 'astute_seo_enabled', 0 ) && ! astseo_seo_is_suppressed();
}

/**
 * Meta description for a post: the SEO description when set, otherwise the
 * excerpt, otherwise the opening text — trimmed to about 155 characters on a
 * word boundary. Pure so it can be unit-tested.
 *
 * @param string $custom  Saved SEO description.
 * @param string $excerpt Hand-written excerpt.
 * @param string $content Post content (HTML).
 * @return string
 */
function astseo_seo_description_from( $custom, $excerpt, $content ) {
	foreach ( array( $custom, $excerpt, $content ) as $source ) {
		// Page-builder shortcodes ([vc_row], [et_pb_section]) aren't always registered
		// when this runs, so strip_shortcodes() leaves them; any [tag …] or [/tag] goes,
		// keeping the text between. Tags become spaces first so adjacent blocks
		// ("<h2>Intro</h2><p>Hello") don't run together.
		$html = preg_replace( '/\[\/?[a-z][a-z0-9_-]*(?:\s[^\]]*)?\]/i', ' ', strip_shortcodes( (string) $source ) );
		// Inline scripts and styles in the content (an ad unit's push() call) aren't text.
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html );
		$html = preg_replace( '/<[^>]*>/', ' ', $html );
		$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
		$text = preg_replace( '/\s+([,.;:!?)])/u', '$1', $text ); // "<b>News</b>," must not read "News ,".
		if ( '' === $text ) {
			continue;
		}
		if ( $source === $custom || mb_strlen( $text ) <= 155 ) {
			return $text; // An editor's own description is used as written.
		}
		$cut = mb_substr( $text, 0, 155 );
		$end = mb_strrpos( $cut, ' ' );

		return rtrim( false !== $end && $end > 100 ? mb_substr( $cut, 0, $end ) : $cut, ' ,;:-' ) . '…';
	}

	return '';
}

/**
 * The meta description for a post (see astseo_seo_description_from()).
 *
 * @param int $post_id Post ID.
 * @return string
 */
function astseo_seo_post_description( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return '';
	}

	$custom = (string) get_post_meta( $post_id, '_astute_seo_description', true );

	// A password-protected post hides its body and excerpt from anyone who has
	// not entered the password. Never leak that text through the meta
	// description: use only an explicit, author-written SEO description (which is
	// meant for public search snippets), never the excerpt or opening content.
	if ( post_password_required( $post ) ) {
		return astseo_seo_description_from( $custom, '', '' );
	}

	return astseo_seo_description_from( $custom, (string) $post->post_excerpt, (string) $post->post_content );
}

// WordPress prints its own canonical link on singular pages; this module prints
// one too (honouring a per-post override), so remove core's to avoid two.
add_action(
	'wp',
	function () {
		if ( astseo_seo_is_active() && is_singular() ) {
			remove_action( 'wp_head', 'rel_canonical' );
		}
	}
);

// ── Title ─────────────────────────────────────────────────────────────────────

add_filter(
	'pre_get_document_title',
	function ( $title ) {
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return $title;
		}
		if ( astseo_seo_is_suppressed() ) {
			return $title;
		}

		if ( is_singular() ) {
			$post_id = get_the_ID();
			if ( $post_id ) {
				// Custom titles may use the template variables (e.g. imported "%title% %sep% %sitename%").
				return astseo_seo_post_title( $post_id );
			}
		}

		if ( is_front_page() || is_home() ) {
			$template = (string) get_option( 'astute_seo_title_template_home', '%sitename% %sep% %tagline%' );
			return astseo_seo_process_title_template( $template );
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$template = (string) get_option( 'astute_seo_title_template_category', '%term% %sep% %sitename%' );
			return astseo_seo_process_title_template( $template );
		}

		return $title;
	},
	10
);

// ── Meta description + canonical ──────────────────────────────────────────────

add_action(
	'wp_head',
	function () {
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return;
		}
		if ( astseo_seo_is_suppressed() ) {
			return;
		}
		if ( ! is_singular() ) {
			// A "latest posts" home page and taxonomy archives get a description too.
			$desc = '';
			if ( is_front_page() || is_home() ) {
				$desc = trim( (string) get_option( 'astute_seo_home_description', '' ) );
			} elseif ( is_category() || is_tag() || is_tax() ) {
				$desc = astseo_seo_description_from( '', '', (string) term_description() );
			}
			if ( '' !== $desc ) {
				echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
			}
			$canonical = astseo_seo_archive_canonical();
			if ( '' !== $canonical ) {
				echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
			}
			return;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$desc = astseo_seo_post_description( $post_id );
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}

		$canonical = (string) get_post_meta( $post_id, '_astute_seo_canonical', true );
		if ( '' === $canonical ) {
			$canonical = (string) get_permalink( $post_id );
		}
		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		}
	},
	1
);

// ── Robots ────────────────────────────────────────────────────────────────────

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return $robots;
		}
		if ( astseo_seo_is_suppressed() ) {
			return $robots;
		}
		// Let Google show full snippets and previews unless a post says otherwise.
		if ( empty( $robots['noindex'] ) ) {
			// wp_robots() only prints "key:value" for string values — an int would print a bare "max-snippet".
			$robots['max-snippet']       = '-1';
			$robots['max-video-preview'] = '-1';
			$robots['max-image-preview'] = 'large';
		}

		if ( ! is_singular() ) {
			return $robots;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return $robots;
		}

		$noindex  = (bool) get_post_meta( $post_id, '_astute_seo_robots_noindex', true );
		$nofollow = (bool) get_post_meta( $post_id, '_astute_seo_robots_nofollow', true );

		if ( $noindex ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
			// Remove Google extended snippet directives when noindex.
			unset( $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );
		}

		if ( $nofollow ) {
			$robots['nofollow'] = true;
			unset( $robots['follow'] );
		}

		// Advanced robots directives (only meaningful when page is indexed).
		if ( ! $noindex ) {
			$nosnippet         = (bool) get_post_meta( $post_id, '_astute_seo_robots_nosnippet', true );
			$max_snippet       = (string) get_post_meta( $post_id, '_astute_seo_robots_max_snippet', true );
			$max_image_preview = (string) get_post_meta( $post_id, '_astute_seo_robots_max_image_preview', true );
			$max_video_preview = (string) get_post_meta( $post_id, '_astute_seo_robots_max_video_preview', true );

			if ( $nosnippet ) {
				$robots['nosnippet'] = true;
			}
			if ( '' !== $max_snippet && is_numeric( $max_snippet ) ) {
				$robots['max-snippet'] = (string) (int) $max_snippet;
			}
			$allowed_image_preview = array( 'none', 'standard', 'large' );
			if ( in_array( $max_image_preview, $allowed_image_preview, true ) ) {
				$robots['max-image-preview'] = $max_image_preview;
			}
			if ( '' !== $max_video_preview && is_numeric( $max_video_preview ) ) {
				$robots['max-video-preview'] = (string) (int) $max_video_preview;
			}
		}

		return $robots;
	}
);
