<?php
/**
 * IndexNow — tells Bing, Yandex, Seznam, Naver and the other IndexNow search
 * engines about a post as soon as it is published or updated.
 *
 * Off until the site owner switches it on: each submission sends the post's
 * address to api.indexnow.org (see the readme's External services section).
 * The key file it needs is served by indexnow-key.php.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/indexnow-key.php';

/**
 * Whether this URL was submitted automatically in the last ten minutes.
 *
 * A post saved through the REST API is usually saved again straight away
 * (featured image, SEO fields), and IndexNow asks not to be sent the same
 * unchanged URL repeatedly.
 *
 * @param string $url URL about to be submitted.
 * @return bool True when it was sent recently and should be skipped.
 */
function astseo_indexnow_recently_submitted( $url ) {
	$key = 'astute_pub_sent_' . md5( (string) $url );
	if ( get_transient( $key ) ) {
		return true;
	}
	set_transient( $key, 1, 10 * MINUTE_IN_SECONDS );

	return false;
}

/**
 * Sends a published post or page to IndexNow.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 * @return void
 */
function astseo_indexnow_on_publish( $post_id, $post ) {
	if ( 'publish' !== $post->post_status || ! astseo_indexnow_is_active() ) {
		return;
	}

	$url = get_permalink( $post_id );
	if ( ! $url || astseo_indexnow_recently_submitted( $url ) ) {
		return;
	}

	astseo_indexnow_submit( $url );
}
add_action( 'publish_post', 'astseo_indexnow_on_publish', 10, 2 );
add_action( 'publish_page', 'astseo_indexnow_on_publish', 10, 2 );

/**
 * Submits one URL to IndexNow and remembers the answer for the settings screen.
 *
 * @param string $url URL to submit.
 * @return int HTTP status, 0 when the request failed.
 */
function astseo_indexnow_submit( $url ) {
	$key      = (string) get_option( 'astute_indexnow_key', '' );
	$endpoint = add_query_arg(
		array(
			'url'         => rawurlencode( $url ),
			'key'         => rawurlencode( $key ),
			'keyLocation' => rawurlencode( astseo_indexnow_key_location( $key ) ),
		),
		'https://api.indexnow.org/indexnow'
	);

	$response = wp_remote_get( $endpoint, array( 'timeout' => 15 ) );
	$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

	update_option(
		'astseo_indexnow_last',
		array(
			'url'  => $url,
			'code' => $code,
			'time' => time(),
		),
		false
	);

	return $code;
}

/**
 * Renders the IndexNow screen: the switch, the key and the last submission.
 *
 * @return void
 */
function astseo_indexnow_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['astseo_indexnow_save'] ) ) {
		check_admin_referer( 'astseo_indexnow' );
		update_option( 'astute_indexnow_enabled', isset( $_POST['astute_indexnow_enabled'] ) ? 1 : 0 );
		astseo_indexnow_ensure_key();
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'astute-seo' ) . '</p></div>';
	}

	if ( isset( $_POST['astseo_indexnow_test'] ) ) {
		check_admin_referer( 'astseo_indexnow' );
		$code = astseo_indexnow_is_active() ? astseo_indexnow_submit( home_url( '/' ) ) : -1;
		if ( -1 === $code ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Switch IndexNow on first.', 'astute-seo' ) . '</p></div>';
		} elseif ( 200 === $code || 202 === $code ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'IndexNow accepted your home page.', 'astute-seo' ) . '</p></div>';
		} else {
			/* translators: %d: HTTP status code */
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'IndexNow answered with status %d. If it is 403, the key file may not be reachable yet; try again in a minute.', 'astute-seo' ), $code ) ) . '</p></div>';
		}
	}

	$enabled = (bool) get_option( 'astute_indexnow_enabled', 0 );
	$key     = (string) get_option( 'astute_indexnow_key', '' );
	$last    = get_option( 'astseo_indexnow_last' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'IndexNow', 'astute-seo' ); ?></h1>
		<p><?php esc_html_e( 'IndexNow tells Bing, Yandex, Seznam, Naver and other participating search engines about a post the moment you publish or update it, so they can crawl it sooner. Google does not use IndexNow; it finds new posts through your sitemap.', 'astute-seo' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'astseo_indexnow' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Submit on publish', 'astute-seo' ); ?></th>
					<td>
						<label><input type="checkbox" name="astute_indexnow_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Send each published or updated post and page to IndexNow', 'astute-seo' ); ?></label>
						<p class="description"><?php esc_html_e( 'Sends the page address and this site\'s key to api.indexnow.org. Nothing about your visitors is sent.', 'astute-seo' ); ?></p>
					</td>
				</tr>
				<?php if ( astseo_indexnow_key_is_valid( $key ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Key file', 'astute-seo' ); ?></th>
						<td><a href="<?php echo esc_url( astseo_indexnow_key_location( $key ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( astseo_indexnow_key_location( $key ) ); ?></a></td>
					</tr>
				<?php endif; ?>
				<?php if ( is_array( $last ) && ! empty( $last['url'] ) ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last submission', 'astute-seo' ); ?></th>
						<td>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: URL, 2: HTTP status, 3: time ago */
									__( '%1$s — status %2$d, %3$s ago', 'astute-seo' ),
									$last['url'],
									(int) $last['code'],
									human_time_diff( (int) $last['time'] )
								)
							);
							?>
						</td>
					</tr>
				<?php endif; ?>
			</table>
			<p>
				<button type="submit" name="astseo_indexnow_save" class="button button-primary"><?php esc_html_e( 'Save', 'astute-seo' ); ?></button>
				<button type="submit" name="astseo_indexnow_test" class="button"><?php esc_html_e( 'Submit the home page now', 'astute-seo' ); ?></button>
			</p>
		</form>
	</div>
	<?php
}
