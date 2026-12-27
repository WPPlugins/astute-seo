<?php
/**
 * Robots.txt Editor — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the robots.txt content that WordPress + other plugins produce,
 * excluding this plugin's custom rules block.
 *
 * @return string
 */
function astseo_robots_txt_get_base() {
	remove_filter( 'robots_txt', 'astseo_robots_txt_append_custom', 20 );

	$is_public = get_option( 'blog_public' );
	$output    = "User-agent: *\n";
	if ( '0' === (string) $is_public ) {
		$output .= "Disallow: /\n";
	} else {
		$output .= "Disallow: /wp-admin/\n";
		$output .= "Allow: /wp-admin/admin-ajax.php\n";
	}

	$base = apply_filters( 'robots_txt', $output, $is_public );

	add_filter( 'robots_txt', 'astseo_robots_txt_append_custom', 20, 2 );

	return trim( $base );
}

/**
 * Render the Robots.txt Editor admin page.
 */
function astseo_robots_txt_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$saved = false;
	$nonce = isset( $_POST['astute_robots_txt_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_robots_txt_nonce'] ) ) : '';

	if ( $nonce && wp_verify_nonce( $nonce, 'astute_robots_txt_save' ) ) {
		$custom = isset( $_POST['astute_robots_txt_custom'] )
			? sanitize_textarea_field( wp_unslash( $_POST['astute_robots_txt_custom'] ) )
			: '';
		update_option( 'astute_robots_txt_custom', $custom );
		$saved = true;
	}

	$custom     = (string) get_option( 'astute_robots_txt_custom', '' );
	$base       = astseo_robots_txt_get_base();
	$robots_url = esc_url( home_url( '/robots.txt' ) );

	// Pass base content to JS without HTML-encoding — embedded in a <pre>.
	?>
	<div class="wrap astute-admin-page">

		<div class="astute-page-head">
			<div class="astute-page-head-inner">
				<h1 class="astute-page-title">
					<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
					<?php esc_html_e( 'Robots.txt Editor', 'astute-seo' ); ?>
				</h1>
				<p class="astute-page-desc">
					<?php esc_html_e( 'Add custom rules to your virtual robots.txt file. Rules are appended after the WordPress defaults.', 'astute-seo' ); ?>
					<a href="<?php echo esc_url( $robots_url ); ?>" target="_blank" rel="noopener" style="margin-left:8px;">
						<?php esc_html_e( 'View live robots.txt', 'astute-seo' ); ?> &#8599;
					</a>
				</p>
			</div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="astute-notice astute-notice-success">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
				<span><?php esc_html_e( 'Saved. Changes are live immediately.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( '0' === (string) get_option( 'blog_public' ) ) : ?>
			<div class="astute-notice" style="border-left-color:#dba617;background:rgba(219,166,23,.08);">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#dba617" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
				<span><?php esc_html_e( 'Your site is set to discourage search engines. WordPress is currently outputting Disallow: / which blocks all crawling. Custom rules are not appended while the site is private.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start;">

			<!-- Editor panel -->
			<div class="astute-panel">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'Custom Rules', 'astute-seo' ); ?></h3>
				</div>
				<div class="astute-panel-body pad">
					<p style="margin:0 0 12px;font-size:13px;color:var(--ast-text-muted);">
						<?php esc_html_e( 'Write additional robots.txt directives below. These are appended after the WordPress-generated content. Each directive should be on its own line.', 'astute-seo' ); ?>
					</p>

					<form method="post" action="">
						<?php wp_nonce_field( 'astute_robots_txt_save', 'astute_robots_txt_nonce' ); ?>

						<textarea
							id="astute_robots_txt_custom"
							name="astute_robots_txt_custom"
							rows="16"
							style="width:100%;font-family:monospace;font-size:13px;line-height:1.6;resize:vertical;"
							placeholder="<?php esc_attr_e( "# Example:\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: Bingbot\nCrawl-delay: 5", 'astute-seo' ); ?>"
						><?php echo esc_textarea( $custom ); ?></textarea>

						<div style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
							<button type="submit" class="astute-btn primary">
								<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
								<?php esc_html_e( 'Save Rules', 'astute-seo' ); ?>
							</button>
							<?php if ( ! empty( $custom ) ) : ?>
								<button type="button" id="astute-robots-reset"
									style="background:none;border:none;color:var(--ast-text-muted);font-size:13px;cursor:pointer;padding:0;text-decoration:underline;">
									<?php esc_html_e( 'Clear custom rules', 'astute-seo' ); ?>
								</button>
							<?php endif; ?>
						</div>
					</form>

					<div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--ast-border);">
						<p style="margin:0 0 8px;font-size:12px;font-weight:600;color:var(--ast-text);"><?php esc_html_e( 'Syntax reference', 'astute-seo' ); ?></p>
						<table style="font-size:12px;color:var(--ast-text-muted);border-collapse:collapse;width:100%;">
							<tr><td style="padding:3px 8px 3px 0;font-family:monospace;white-space:nowrap;color:var(--ast-text);">User-agent: *</td><td><?php esc_html_e( 'Applies to all bots', 'astute-seo' ); ?></td></tr>
							<tr><td style="padding:3px 8px 3px 0;font-family:monospace;white-space:nowrap;color:var(--ast-text);">Disallow: /path/</td><td><?php esc_html_e( 'Block a path from crawling', 'astute-seo' ); ?></td></tr>
							<tr><td style="padding:3px 8px 3px 0;font-family:monospace;white-space:nowrap;color:var(--ast-text);">Allow: /path/</td><td><?php esc_html_e( 'Explicitly allow a path', 'astute-seo' ); ?></td></tr>
							<tr><td style="padding:3px 8px 3px 0;font-family:monospace;white-space:nowrap;color:var(--ast-text);">Crawl-delay: 5</td><td><?php esc_html_e( 'Seconds between requests', 'astute-seo' ); ?></td></tr>
							<tr><td style="padding:3px 8px 3px 0;font-family:monospace;white-space:nowrap;color:var(--ast-text);"># comment</td><td><?php esc_html_e( 'Lines starting with # are ignored', 'astute-seo' ); ?></td></tr>
						</table>
					</div>
				</div>
			</div>

			<!-- Preview panel -->
			<div class="astute-panel" style="position:sticky;top:32px;">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'Live Preview', 'astute-seo' ); ?></h3>
					<span style="font-size:12px;color:var(--ast-text-dim);"><?php echo esc_html( $robots_url ); ?></span>
				</div>
				<div class="astute-panel-body" style="padding:0;">
					<pre id="astute-robots-preview"
						style="margin:0;padding:16px;font-size:12px;line-height:1.7;font-family:monospace;white-space:pre-wrap;word-break:break-word;overflow:auto;max-height:600px;background:var(--ast-surface-alt,#f6f7f7);border-radius:0 0 8px 8px;color:var(--ast-text);"><?php echo esc_html( $base . ( $custom ? "\n\n" . $custom : '' ) ); ?></pre>
				</div>
			</div>

		</div><!-- grid -->

	</div><!-- .wrap -->

	<!-- Hidden element carrying the base content for JS -->
	<div id="astute-robots-base" style="display:none;" aria-hidden="true"></div>

	<?php
	wp_enqueue_script( 'astseo-robots-txt', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/robots-txt.js', array(), ASTSEO_VERSION, true );
	wp_add_inline_script( 'astseo-robots-txt', 'var astseoRobots = ' . wp_json_encode( array( 'base' => $base, 'confirmReset' => __( 'Clear all custom robots.txt rules? This cannot be undone without saving first.', 'astute-seo' ) ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	?>
	<?php
}
