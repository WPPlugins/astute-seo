<?php
/**
 * Google News sitemap — /sitemap-news.xml.
 *
 * Lists posts published in the last 48 hours with their publication name,
 * language, date and title, in the format Google News reads
 * (https://developers.google.com/search/docs/crawling-indexing/sitemaps/news-sitemap).
 * It is how Google finds fresh articles quickly.
 *
 * Unlike the main sitemap it does not stand down for Rank Math or Yoast:
 * their free versions have no news sitemap, so the two sit side by side
 * without advertising the same file. It only stands down when Rank Math Pro's
 * or Yoast News SEO's own news sitemap is switched on.
 *
 * The URL is answered on template_redirect rather than through a rewrite rule,
 * so it works straight after the plugin is replaced, without flushing
 * permalinks, and is not caught by Rank Math's or Yoast's "*-sitemap.xml" rules.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google News only lists articles from the last two days.
 */
const ASTSEO_NEWS_SITEMAP_WINDOW = 2 * DAY_IN_SECONDS;

/**
 * Google News sitemaps hold at most 1,000 URLs.
 */
const ASTSEO_NEWS_SITEMAP_MAX_URLS = 1000;

/**
 * Path of the news sitemap, relative to the home URL.
 *
 * @return string
 */
function astseo_news_sitemap_path() {
	return '/sitemap-news.xml';
}

/**
 * Public URL of the news sitemap.
 *
 * @return string
 */
function astseo_news_sitemap_url() {
	return home_url( astseo_news_sitemap_path() );
}

/**
 * Whether a request path is the news sitemap, allowing for WordPress in a subdirectory.
 *
 * Pure so it can be unit-tested.
 *
 * @param string $request_path Path from the request URI (no query string).
 * @param string $home_path    Path part of home_url(), e.g. '' or '/blog'.
 * @return bool
 */
function astseo_news_sitemap_is_request( $request_path, $home_path = '' ) {
	$home_path = rtrim( (string) $home_path, '/' );

	return $home_path . astseo_news_sitemap_path() === (string) $request_path;
}

/**
 * Google News language code for a WordPress locale.
 *
 * Google wants an ISO 639 code, except Chinese, which must be zh-cn or zh-tw.
 * Pure so it can be unit-tested.
 *
 * @param string $locale WordPress locale, e.g. en_US.
 * @return string
 */
function astseo_news_sitemap_language( $locale ) {
	$locale = strtolower( str_replace( '-', '_', (string) $locale ) );

	if ( 0 === strpos( $locale, 'zh' ) ) {
		return in_array( $locale, array( 'zh_tw', 'zh_hk', 'zh_mo' ), true ) ? 'zh-tw' : 'zh-cn';
	}

	$code = strtok( $locale, '_' );

	return ( false === $code || '' === $code ) ? 'en' : $code;
}

/**
 * Decide whether to serve the news sitemap.
 *
 * @param bool     $enabled   Setting.
 * @param string[] $conflicts Labels of plugins already serving a news sitemap.
 * @return bool
 */
function astseo_news_sitemap_resolve( $enabled, $conflicts = array() ) {
	return (bool) $enabled && empty( array_filter( (array) $conflicts ) );
}

/**
 * Plugins already serving a news sitemap.
 *
 * @return string[] Human-readable labels.
 */
function astseo_news_sitemap_detect_conflicts() {
	$conflicts = array();

	if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
		$modules = get_option( 'rank_math_modules', array() );
		if ( is_array( $modules ) && in_array( 'news-sitemap', $modules, true ) ) {
			$conflicts[] = 'Rank Math (News Sitemap)';
		}
	}

	if ( defined( 'WPSEO_NEWS_VERSION' ) || class_exists( 'WPSEO_News' ) ) {
		$conflicts[] = 'Yoast News SEO';
	}

	/**
	 * Filters the list of plugins already serving a news sitemap.
	 *
	 * @param string[] $conflicts Plugin labels.
	 */
	return (array) apply_filters( 'astute_news_sitemap_conflicts', $conflicts );
}

/**
 * Whether the news sitemap is being served right now.
 *
 * @return bool
 */
function astseo_news_sitemap_is_serving() {
	return astseo_news_sitemap_resolve(
		get_option( 'astute_news_sitemap_enabled', 1 ),
		astseo_news_sitemap_detect_conflicts()
	);
}

/**
 * Publication name, which must match the name the site uses in Google News.
 *
 * @return string
 */
function astseo_news_sitemap_publication_name() {
	$name = trim( (string) get_option( 'astute_news_sitemap_name', '' ) );

	return '' !== $name ? $name : html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Post types listed in the news sitemap.
 *
 * @return string[]
 */
function astseo_news_sitemap_post_types() {
	/**
	 * Filters the post types listed in the Google News sitemap.
	 *
	 * @param string[] $post_types Post type names.
	 */
	return array_values( array_filter( (array) apply_filters( 'astute_news_sitemap_post_types', array( 'post' ) ), 'post_type_exists' ) );
}

/**
 * Recent articles for the news sitemap, newest first.
 *
 * @return array<int, array{loc: string, title: string, date: string}>
 */
function astseo_news_sitemap_items() {
	global $wpdb;

	$post_types = astseo_news_sitemap_post_types();
	if ( empty( $post_types ) ) {
		return array();
	}

	$since        = gmdate( 'Y-m-d H:i:s', time() - ASTSEO_NEWS_SITEMAP_WINDOW );
	$noindex      = astseo_sitemap_not_noindex_sql();
	$placeholders = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fixed SQL fragments; one %s per post type.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.ID, p.post_date_gmt
			   FROM {$wpdb->posts} p
			  WHERE p.post_type IN ( {$placeholders} )
			    AND p.post_status   = 'publish'
			    AND p.post_password = ''
			    AND p.post_date_gmt >= %s
			    AND {$noindex}
			  ORDER BY p.post_date_gmt DESC
			  LIMIT %d",
			array_merge( $post_types, array( $since, ASTSEO_NEWS_SITEMAP_MAX_URLS ) )
		)
	);
	// phpcs:enable

	$items = array();
	foreach ( (array) $rows as $row ) {
		$loc = get_permalink( (int) $row->ID );
		if ( ! $loc ) {
			continue;
		}
		$items[] = array(
			'loc'   => esc_url_raw( $loc ),
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( (int) $row->ID ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'date'  => astseo_sitemap_format_lastmod( $row->post_date_gmt ),
		);
	}

	return $items;
}

/**
 * Build the news sitemap XML.
 *
 * Pure so it can be unit-tested.
 *
 * @param array  $items    Items from astseo_news_sitemap_items().
 * @param string $name     Publication name.
 * @param string $language Google News language code.
 * @return string
 */
function astseo_news_sitemap_render( array $items, $name, $language ) {
	$x = static function ( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	};

	$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";

	foreach ( $items as $item ) {
		$xml .= "\t<url>\n";
		$xml .= "\t\t<loc>" . $x( $item['loc'] ) . "</loc>\n";
		$xml .= "\t\t<news:news>\n";
		$xml .= "\t\t\t<news:publication>\n";
		$xml .= "\t\t\t\t<news:name>" . $x( $name ) . "</news:name>\n";
		$xml .= "\t\t\t\t<news:language>" . $x( $language ) . "</news:language>\n";
		$xml .= "\t\t\t</news:publication>\n";
		$xml .= "\t\t\t<news:publication_date>" . $x( $item['date'] ) . "</news:publication_date>\n";
		$xml .= "\t\t\t<news:title>" . $x( $item['title'] ) . "</news:title>\n";
		$xml .= "\t\t</news:news>\n";
		$xml .= "\t</url>\n";
	}

	return $xml . '</urlset>';
}

/**
 * Serve the news sitemap. Runs before canonical redirects and templates.
 *
 * @return void
 */
function astseo_news_sitemap_maybe_serve() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$request_path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	$home_path    = (string) wp_parse_url( home_url(), PHP_URL_PATH );

	if ( ! astseo_news_sitemap_is_request( $request_path, $home_path ) || ! astseo_news_sitemap_is_serving() ) {
		return;
	}

	astseo_sitemap_redirect_to_home_host();

	if ( ob_get_level() ) {
		ob_end_clean();
	}
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'X-Robots-Tag: noindex, follow' );
	header( 'Cache-Control: public, max-age=300' );

	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is XML-escaped in astseo_news_sitemap_render().
	echo astseo_news_sitemap_render( astseo_news_sitemap_items(), astseo_news_sitemap_publication_name(), astseo_news_sitemap_language( get_locale() ) );
	exit;
}
add_action( 'template_redirect', 'astseo_news_sitemap_maybe_serve', 0 );

/**
 * Advertise the news sitemap in the virtual robots.txt.
 *
 * A physical robots.txt in the site root bypasses this; add the line there by hand.
 *
 * @param string $output    Existing robots.txt content.
 * @param int    $is_public Whether the site is set to public.
 * @return string
 */
function astseo_news_sitemap_robots_txt( $output, $is_public ) {
	if ( ! $is_public || ! astseo_news_sitemap_is_serving() ) {
		return $output;
	}
	return rtrim( $output ) . "\nSitemap: " . esc_url_raw( astseo_news_sitemap_url() ) . "\n";
}
add_filter( 'robots_txt', 'astseo_news_sitemap_robots_txt', 10051, 2 ); // After AIOSEO, as the main sitemap line.
