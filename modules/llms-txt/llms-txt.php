<?php
/**
 * AI Visibility — llms.txt generation and serving.
 *
 * Serves a generated /llms.txt: a plain-text, markdown-flavoured index of the
 * site's content, following the llmstxt.org convention.
 *
 * Worth being clear-eyed about: no major AI vendor has committed to reading
 * llms.txt, so this is positioning for a convention that may or may not be
 * adopted rather than a lever with measurable effect today. It costs one
 * cached file to publish, which is why it is worth having.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ASTSEO_LLMS_CACHE_KEY = 'astute_llms_txt_cache';

/** The md5 of a site-root llms.txt that a development build wrote; see astseo_llms_remove_legacy_file(). */
const ASTSEO_LLMS_FILE_OPTION = 'astute_llms_static_file';

/**
 * Register the /llms.txt rewrite rule.
 *
 * @return void
 */
function astseo_llms_add_rewrite() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?astute_llms_txt=1', 'top' );
}
add_action( 'init', 'astseo_llms_add_rewrite' );

/**
 * Register the llms.txt query var.
 *
 * @param string[] $vars Registered query vars.
 * @return string[]
 */
function astseo_llms_query_vars( $vars ) {
	$vars[] = 'astute_llms_txt';
	return $vars;
}
add_filter( 'query_vars', 'astseo_llms_query_vars' );

/**
 * Post types offered for inclusion in llms.txt.
 *
 * @return string[]
 */
function astseo_llms_included_post_types() {
	$saved = get_option( 'astute_llms_post_types', array( 'post', 'page' ) );
	if ( ! is_array( $saved ) || empty( $saved ) ) {
		$saved = array( 'post', 'page' );
	}
	$public = get_post_types( array( 'public' => true ), 'names' );
	$types  = array_values( array_intersect( $saved, $public ) );

	return empty( $types ) ? array( 'post' ) : $types;
}

/**
 * Build a one-line description for an entry.
 *
 * @param WP_Post $post Post object.
 * @return string
 */
function astseo_llms_entry_description( $post ) {
	// Never expose the excerpt or body of a password-protected post in the
	// public llms.txt. The entry keeps its (public) title and URL, no snippet.
	if ( post_password_required( $post ) ) {
		return '';
	}

	$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
	$text = wp_strip_all_tags( strip_shortcodes( $text ) );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );

	if ( '' === $text ) {
		return '';
	}

	return wp_trim_words( $text, 25, '…' );
}

/**
 * Generate the llms.txt body.
 *
 * @return string
 */
function astseo_llms_generate() {
	$lines = array();

	$lines[] = '# ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$lines[] = '';

	$tagline = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );
	if ( '' !== trim( $tagline ) ) {
		$lines[] = '> ' . $tagline;
		$lines[] = '';
	}

	$intro = trim( (string) get_option( 'astute_llms_intro', '' ) );
	if ( '' !== $intro ) {
		$lines[] = $intro;
		$lines[] = '';
	}

	$max = max( 1, min( 2000, (int) get_option( 'astute_llms_max_items', 100 ) ) );

	foreach ( astseo_llms_included_post_types() as $type ) {
		$object = get_post_type_object( $type );
		if ( ! $object ) {
			continue;
		}

		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'has_password'     => false, // never list password-protected posts.
				'numberposts'      => $max,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);

		if ( empty( $posts ) ) {
			continue;
		}

		$lines[] = '## ' . $object->labels->name;
		$lines[] = '';

		foreach ( $posts as $post ) {
			// html_entity_decode, not wp_specialchars_decode: texturized quotes
			// arrive as numeric entities ("Editor&#8217;s") that it leaves alone.
			$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$title = str_replace( array( '[', ']' ), array( '(', ')' ), $title );
			$url   = get_permalink( $post );
			$desc  = astseo_llms_entry_description( $post );

			$lines[] = '' !== $desc
				? sprintf( '- [%s](%s): %s', $title, $url, $desc )
				: sprintf( '- [%s](%s)', $title, $url );
		}

		$lines[] = '';
	}

	return implode( "\n", $lines ) . "\n";
}

/**
 * Cached llms.txt body.
 *
 * @param bool $force Rebuild even when a cached copy exists.
 * @return string
 */
function astseo_llms_get( $force = false ) {
	if ( ! $force ) {
		$cached = get_transient( ASTSEO_LLMS_CACHE_KEY );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
	}

	$body = astseo_llms_generate();
	set_transient( ASTSEO_LLMS_CACHE_KEY, $body, 12 * HOUR_IN_SECONDS );

	return $body;
}

/**
 * Remove the static llms.txt that development builds wrote to the site root.
 *
 * The plugin now only serves /llms.txt through WordPress and writes no files
 * outside uploads. A file is removed only while its contents still match what
 * the plugin wrote, so one someone made or edited by hand is kept.
 *
 * @return void
 */
function astseo_llms_remove_legacy_file() {
	$hash = (string) get_option( ASTSEO_LLMS_FILE_OPTION, '' );
	if ( '' === $hash ) {
		return;
	}
	$path = ABSPATH . 'llms.txt';
	if ( is_file( $path ) && md5_file( $path ) === $hash ) {
		wp_delete_file( $path );
	}
	delete_option( ASTSEO_LLMS_FILE_OPTION );
}
add_action( 'admin_init', 'astseo_llms_remove_legacy_file' );

/**
 * Drop the cached llms.txt so the next request regenerates it.
 *
 * @return void
 */
function astseo_llms_flush_cache() {
	delete_transient( ASTSEO_LLMS_CACHE_KEY );
}
add_action( 'save_post', 'astseo_llms_flush_cache' );
add_action( 'deleted_post', 'astseo_llms_flush_cache' );
add_action( 'astute_llms_rebuild_cron', 'astseo_llms_flush_cache' );

/**
 * Stop WordPress redirecting /llms.txt to /llms.txt/.
 *
 * WordPress's redirect_canonical treats the request as a page and
 * appends a trailing slash, so the canonical URL every service fetches would
 * answer with a 301 before serving. Found by serving the file from a real
 * install; no unit test could have caught it.
 *
 * @param string|false $redirect_url Proposed redirect.
 * @return string|false
 */
function astseo_llms_block_canonical_redirect( $redirect_url ) {
	if ( get_query_var( 'astute_llms_txt' ) ) {
		return false;
	}
	return $redirect_url;
}
add_filter( 'redirect_canonical', 'astseo_llms_block_canonical_redirect' );

/**
 * Serve /llms.txt when the rewrite rule matched.
 *
 * @return void
 */
function astseo_llms_maybe_serve() {
	if ( ! get_query_var( 'astute_llms_txt' ) ) {
		return;
	}

	if ( ! get_option( 'astute_llms_enabled', 0 ) ) {
		status_header( 404 );
		return;
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	// Lets page caches and CDNs answer repeat requests without starting WordPress.
	header( 'Cache-Control: public, max-age=3600' );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text document; HTML escaping would corrupt the markdown.
	echo astseo_llms_get();
	exit;
}
add_action( 'template_redirect', 'astseo_llms_maybe_serve', 0 );

/**
 * Ensure the weekly llms.txt rebuild is scheduled.
 *
 * @return void
 */
function astseo_llms_maybe_schedule_rebuild() {
	if ( ! wp_next_scheduled( 'astute_llms_rebuild_cron' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'astute_llms_rebuild_cron' );
	}
}
add_action( 'admin_init', 'astseo_llms_maybe_schedule_rebuild' );

/**
 * Render the llms.txt admin page.
 *
 * @return void
 */
function astseo_llms_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$page_url = menu_page_url( 'astute-llms-txt', false );

	if ( isset( $_POST['astute_llms_save'] ) ) {
		check_admin_referer( 'astute_llms_settings' );

		$was_enabled = (bool) get_option( 'astute_llms_enabled', 0 );
		$now_enabled = isset( $_POST['astute_llms_enabled'] ) ? 1 : 0;

		update_option( 'astute_llms_enabled', $now_enabled );
		update_option( 'astute_llms_intro', sanitize_textarea_field( wp_unslash( $_POST['astute_llms_intro'] ?? '' ) ) );
		update_option( 'astute_llms_max_items', max( 1, min( 2000, absint( wp_unslash( $_POST['astute_llms_max_items'] ?? 100 ) ) ) ) );

		$types  = isset( $_POST['astute_llms_post_types'] ) && is_array( $_POST['astute_llms_post_types'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['astute_llms_post_types'] ) )
			: array();
		$public = get_post_types( array( 'public' => true ), 'names' );
		$types  = array_values( array_intersect( $types, $public ) );
		update_option( 'astute_llms_post_types', empty( $types ) ? array( 'post', 'page' ) : $types );

		astseo_llms_flush_cache();

		// The rewrite rule only takes effect once rules are rebuilt.
		if ( $was_enabled !== (bool) $now_enabled ) {
			astseo_llms_add_rewrite();
			flush_rewrite_rules( false );
		}

		wp_safe_redirect( add_query_arg( 'saved', '1', $page_url ) );
		exit;
	}

	if ( isset( $_POST['astute_llms_rebuild'] ) ) {
		check_admin_referer( 'astute_llms_settings' );
		astseo_llms_get( true );
		wp_safe_redirect( add_query_arg( 'rebuilt', '1', $page_url ) );
		exit;
	}

	$enabled   = (bool) get_option( 'astute_llms_enabled', 0 );
	$intro     = (string) get_option( 'astute_llms_intro', '' );
	$max_items = (int) get_option( 'astute_llms_max_items', 100 );
	$sel_types = astseo_llms_included_post_types();

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only status flags after redirect.
	$saved   = isset( $_GET['saved'] );
	$rebuilt = isset( $_GET['rebuilt'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	echo '<div class="wrap">';

	echo '<div class="astute-page-head">';
	echo '<div>';
	echo '<h1>' . esc_html__( 'llms.txt', 'astute-seo' ) . '</h1>';
	echo '<p class="astute-page-head-sub">'
		. esc_html__( 'Publish a plain-text index of this site’s content for AI systems that look for one.', 'astute-seo' )
		. '</p>';
	echo '</div>';
	echo '</div>';

	if ( $saved ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'astute-seo' ) . '</p></div>';
	}
	if ( $rebuilt ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'llms.txt rebuilt.', 'astute-seo' ) . '</p></div>';
	}

	echo '<div class="astute-info-note">';
	echo '<i class="ti ti-info-circle"></i>';
	echo '<div>'
		. esc_html__( 'No major AI vendor has publicly committed to reading llms.txt. Treat this as low-cost positioning for a convention that may be adopted, not as a ranking factor with measurable effect today.', 'astute-seo' )
		. '</div>';
	echo '</div>';

	echo '<form method="post">';
	wp_nonce_field( 'astute_llms_settings' );

	echo '<div class="astute-panel">';
	echo '<div class="astute-panel-head"><span>' . esc_html__( 'Settings', 'astute-seo' ) . '</span></div>';
	echo '<div class="astute-panel-body">';

	echo '<div class="astute-toggle-row">';
	echo '<div class="astute-toggle-row__label">';
	echo '<strong>' . esc_html__( 'Serve /llms.txt', 'astute-seo' ) . '</strong>';
	echo '<p class="description">';
	printf(
		/* translators: %s: the site's llms.txt URL. */
		esc_html__( 'When active the file is served at %s, generated from published content and cached for 12 hours.', 'astute-seo' ),
		'<code>' . esc_html( home_url( '/llms.txt' ) ) . '</code>'
	);
	echo '</p>';
	echo '</div>';
	echo '<label class="astute-switch">';
	echo '<input type="checkbox" name="astute_llms_enabled" value="1"' . checked( $enabled, true, false ) . '>';
	echo '<span class="astute-slider"></span>';
	echo '</label>';
	echo '</div>';

	echo '<div class="astute-field-row"><label class="astute-field"><strong>'
		. esc_html__( 'Introduction', 'astute-seo' ) . '</strong><br>';
	echo '<textarea name="astute_llms_intro" rows="4" class="large-text" placeholder="'
		. esc_attr__( 'Optional paragraph describing what this site covers.', 'astute-seo' ) . '">'
		. esc_textarea( $intro ) . '</textarea>';
	echo '</label></div>';

	echo '<div class="astute-field-row"><label class="astute-field"><strong>'
		. esc_html__( 'Maximum entries per section', 'astute-seo' ) . '</strong><br>';
	echo '<input type="number" name="astute_llms_max_items" min="1" max="2000" value="' . esc_attr( $max_items ) . '"> ';
	echo '<span class="astute-muted">' . esc_html__( 'Most recently modified entries are listed first.', 'astute-seo' ) . '</span>';
	echo '</label></div>';

	echo '<div class="astute-field-row"><strong>' . esc_html__( 'Content to include', 'astute-seo' ) . '</strong><br>';
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
		if ( 'attachment' === $type->name ) {
			continue;
		}
		echo '<label style="margin-right:14px;"><input type="checkbox" name="astute_llms_post_types[]" value="'
			. esc_attr( $type->name ) . '"' . checked( in_array( $type->name, $sel_types, true ), true, false ) . '> '
			. esc_html( $type->label ) . '</label>';
	}
	echo '</div>';

	echo '</div>';

	echo '<div class="astute-panel-footer">';
	echo '<button type="submit" name="astute_llms_save" value="1" class="astute-btn primary">'
		. esc_html__( 'Save settings', 'astute-seo' ) . '</button> ';
	echo '<button type="submit" name="astute_llms_rebuild" value="1" class="astute-btn">'
		. esc_html__( 'Rebuild now', 'astute-seo' ) . '</button> ';
	if ( $enabled ) {
		echo '<a class="astute-btn" href="' . esc_url( home_url( '/llms.txt' ) ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'View llms.txt', 'astute-seo' ) . '</a>';
	}
	echo '</div>';

	echo '</div>';
	echo '</form>';

	// ── Preview ────────────────────────────────────────────────────────────────

	echo '<div class="astute-section-head"><h2>' . esc_html__( 'Preview', 'astute-seo' ) . '</h2></div>';
	echo '<div class="astute-panel"><div class="astute-panel-body">';
	echo '<pre class="astute-mono" style="max-height:420px;overflow:auto;white-space:pre-wrap;">'
		. esc_html( astseo_llms_get() ) . '</pre>';
	echo '</div></div>';

	echo '</div>';
}
