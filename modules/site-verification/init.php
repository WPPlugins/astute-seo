<?php
/**
 * Site Verification module bootstrap.
 *
 * Paste a verification code from a webmaster tool, get the meta tag in
 * <head>. Deliberately small.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'verify.php';

/**
 * Option name holding a service's code.
 *
 * @param string $service Service key.
 * @return string
 */
function astseo_verify_option_name( $service ) {
	return 'astute_verify_' . sanitize_key( $service );
}

/**
 * Every stored code, keyed by service.
 *
 * @return array<string, string>
 */
function astseo_verify_stored_codes() {
	$codes = array();

	foreach ( array_keys( astseo_verify_services() ) as $service ) {
		$codes[ $service ] = (string) get_option( astseo_verify_option_name( $service ), '' );
	}

	return $codes;
}

/**
 * Services another SEO plugin is already verifying.
 *
 * Two identical verification tags are not fatal, but they are a sign the site
 * owner is about to wonder which one is real. Worth pointing out rather than
 * quietly adding a second.
 *
 * @return array<string, string> Service key => detected plugin name.
 */
function astseo_verify_conflicts() {
	$conflicts = array();

	$yoast = get_option( 'wpseo', array() );
	if ( is_array( $yoast ) ) {
		$map = array(
			'googleverify'    => 'google',
			'msverify'        => 'bing',
			'yandexverify'    => 'yandex',
			'baiduverify'     => 'baidu',
			'pinterestverify' => 'pinterest',
		);
		foreach ( $map as $yoast_key => $service ) {
			if ( ! empty( $yoast[ $yoast_key ] ) ) {
				$conflicts[ $service ] = 'Yoast SEO';
			}
		}
	}

	$rank_math = get_option( 'rank-math-options-general', array() );
	if ( is_array( $rank_math ) ) {
		$map = array(
			'google_verify'    => 'google',
			'bing_verify'      => 'bing',
			'yandex_verify'    => 'yandex',
			'baidu_verify'     => 'baidu',
			'pinterest_verify' => 'pinterest',
			'norton_verify'    => 'norton',
		);
		foreach ( $map as $rm_key => $service ) {
			if ( ! empty( $rank_math[ $rm_key ] ) ) {
				$conflicts[ $service ] = 'Rank Math SEO';
			}
		}
	}

	return $conflicts;
}

/**
 * Emit the verification meta tags.
 *
 * Runs on every front-end page because that is what the services check, and
 * they do not all fetch the home page.
 *
 * @return void
 */
function astseo_verify_output_tags() {
	$tags = astseo_verify_build_tags( astseo_verify_stored_codes() );

	foreach ( $tags as $tag ) {
		printf(
			'<meta name="%1$s" content="%2$s">' . "\n",
			esc_attr( $tag['name'] ),
			esc_attr( $tag['content'] )
		);
	}
}
add_action( 'wp_head', 'astseo_verify_output_tags', 1 );

/**
 * Register the Site Verification submenu page.
 */
add_action(
	'admin_menu',
	static function () {
		add_submenu_page(
			'astute-seo',
			__( 'Site Verification', 'astute-seo' ),
			__( 'Site Verification', 'astute-seo' ),
			'manage_options',
			'astute-site-verification',
			'astseo_verify_settings_page'
		);
	},
	9
);

/**
 * Render the Site Verification admin page.
 *
 * @return void
 */
function astseo_verify_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$page_url = menu_page_url( 'astute-site-verification', false );
	$services = astseo_verify_services();
	$errors   = array();
	$saved    = false;

	if ( isset( $_POST['astute_verify_save'] ) ) {
		check_admin_referer( 'astute_verify_settings' );

		foreach ( array_keys( $services ) as $service ) {
			$field = 'astute_verify_' . $service;
			$raw   = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';

			$result = astseo_verify_normalize( $raw );

			if ( '' !== $result['error'] ) {
				// Keep whatever was already stored rather than wiping a working
				// code because the new paste was malformed.
				$errors[ $service ] = $result['error'];
				continue;
			}

			if ( '' === $result['code'] ) {
				delete_option( astseo_verify_option_name( $service ) );
			} else {
				update_option( astseo_verify_option_name( $service ), $result['code'] );
			}
		}

		$saved = true;
	}

	$codes     = astseo_verify_stored_codes();
	$conflicts = astseo_verify_conflicts();

	echo '<div class="wrap">';

	echo '<div class="astute-page-head"><div>';
	echo '<h1>' . esc_html__( 'Site Verification', 'astute-seo' ) . '</h1>';
	echo '<p class="astute-page-head-sub">'
		. esc_html__( 'Prove you own this site to search engines and social platforms.', 'astute-seo' )
		. '</p>';
	echo '</div></div>';

	if ( $saved && empty( $errors ) ) {
		echo '<div class="notice notice-success is-dismissible"><p>'
			. esc_html__( 'Verification codes saved.', 'astute-seo' ) . '</p></div>';
	}
	if ( ! empty( $errors ) ) {
		echo '<div class="notice notice-error"><p>'
			. esc_html__( 'Some codes were not saved:', 'astute-seo' ) . '</p><ul style="list-style:disc;margin-left:20px;">';
		foreach ( $errors as $service => $message ) {
			echo '<li><strong>' . esc_html( $services[ $service ]['label'] ) . ':</strong> ' . esc_html( $message ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'Any previously saved code for those services was left untouched.', 'astute-seo' ) . '</p></div>';
	}

	echo '<div class="astute-info-note"><i class="ti ti-info-circle"></i><div>'
		. esc_html__( 'Paste either the code itself or the whole meta tag the service gives you — both work. Tags are output on every front-end page, since the services do not all check the home page.', 'astute-seo' )
		. '</div></div>';

	echo '<form method="post">';
	wp_nonce_field( 'astute_verify_settings' );

	echo '<div class="astute-panel"><div class="astute-panel-body">';

	foreach ( $services as $service => $config ) {
		$value = isset( $codes[ $service ] ) ? $codes[ $service ] : '';

		echo '<div class="astute-field-row"><label class="astute-field"><strong>'
			. esc_html( $config['label'] ) . '</strong><br>';
		echo '<input type="text" class="large-text astute-mono" name="astute_verify_' . esc_attr( $service ) . '" value="'
			. esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Code or full meta tag', 'astute-seo' ) . '">';
		echo '<span class="astute-muted">' . esc_html( $config['help'] ) . '</span>';

		if ( '' !== $value ) {
			echo '<br><span class="astute-muted">' . esc_html__( 'Currently emitting:', 'astute-seo' ) . ' ';
			echo '<code class="astute-mono">' . esc_html( '<meta name="' . $config['name'] . '" content="' . $value . '">' ) . '</code></span>';
		}

		if ( isset( $conflicts[ $service ] ) ) {
			echo '<br><span class="astute-badge warn">' . esc_html__( 'Duplicate', 'astute-seo' ) . '</span> ';
			echo '<span class="astute-muted">';
			printf(
				/* translators: %s: name of the other SEO plugin. */
				esc_html__( '%s already verifies this service. Setting it here too emits a second, identical tag.', 'astute-seo' ),
				esc_html( $conflicts[ $service ] )
			);
			echo '</span>';
		}

		echo '</label></div>';
	}

	echo '</div>';

	echo '<div class="astute-panel-footer">';
	echo '<button type="submit" name="astute_verify_save" value="1" class="astute-btn primary">'
		. esc_html__( 'Save verification codes', 'astute-seo' ) . '</button>';
	echo '</div>';

	echo '</div></form>';

	echo '<div class="astute-section-head"><h2>' . esc_html__( 'Analytics tracking', 'astute-seo' ) . '</h2></div>';
	echo '<div class="astute-panel"><div class="astute-panel-body"><p class="description">'
		. esc_html__( 'This page handles ownership verification only. It deliberately does not inject a Google Analytics or Tag Manager snippet: analytics loads third-party script on every page view and carries consent obligations, which belongs with your consent tooling rather than buried in an SEO plugin. Add it through your theme, GTM, or a dedicated analytics plugin.', 'astute-seo' )
		. '</p></div></div>';

	echo '</div>';
}
