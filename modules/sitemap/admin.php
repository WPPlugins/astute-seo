<?php
/**
 * XML Sitemap — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the XML Sitemap settings page.
 */
function astseo_sitemap_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$saved = false;

	// ── Save handler ──────────────────────────────────────────────────────────
	if ( isset( $_POST['astute_sitemap_save'] ) ) {
		check_admin_referer( 'astute_sitemap_settings_save' );

		$enabled = isset( $_POST['astute_sitemap_enabled'] ) ? 1 : 0;
		update_option( 'astute_sitemap_enabled', $enabled );

		$mode_raw = isset( $_POST['astute_sitemap_mode'] ) ? sanitize_key( wp_unslash( $_POST['astute_sitemap_mode'] ) ) : 'auto';
		$mode     = in_array( $mode_raw, astseo_sitemap_modes(), true ) ? $mode_raw : 'auto';
		update_option( 'astute_sitemap_mode', $mode );

		$include_images = isset( $_POST['astute_sitemap_include_images'] ) ? 1 : 0;
		update_option( 'astute_sitemap_include_images', $include_images );

		update_option( 'astute_news_sitemap_enabled', isset( $_POST['astute_news_sitemap_enabled'] ) ? 1 : 0 );
		$news_name = isset( $_POST['astute_news_sitemap_name'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_news_sitemap_name'] ) ) : '';
		update_option( 'astute_news_sitemap_name', $news_name );

		$max_urls_raw = isset( $_POST['astute_sitemap_max_urls'] ) ? absint( wp_unslash( $_POST['astute_sitemap_max_urls'] ) ) : 1000;
		$max_urls     = in_array( $max_urls_raw, array( 500, 1000, 2000 ), true ) ? $max_urls_raw : 1000;
		update_option( 'astute_sitemap_max_urls', $max_urls );

		$all_post_types = array_keys( get_post_types( array( 'public' => true ) ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via array_map('sanitize_key')
		$raw_types  = isset( $_POST['astute_sitemap_post_types'] ) ? (array) wp_unslash( $_POST['astute_sitemap_post_types'] ) : array();
		$post_types = array_values( array_intersect( array_map( 'sanitize_key', $raw_types ), $all_post_types ) );
		update_option( 'astute_sitemap_post_types', $post_types );

		$all_taxonomies = array_keys( get_taxonomies( array( 'public' => true ) ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via array_map('sanitize_key')
		$raw_taxs   = isset( $_POST['astute_sitemap_taxonomies'] ) ? (array) wp_unslash( $_POST['astute_sitemap_taxonomies'] ) : array();
		$taxonomies = array_values( array_intersect( array_map( 'sanitize_key', $raw_taxs ), $all_taxonomies ) );
		update_option( 'astute_sitemap_taxonomies', $taxonomies );

		astseo_sitemap_invalidate_count_caches();
		$saved = true;
	}

	// ── Read current settings ─────────────────────────────────────────────────
	$enabled        = (bool) get_option( 'astute_sitemap_enabled', 0 );
	$mode           = (string) get_option( 'astute_sitemap_mode', 'auto' );
	$conflicts      = astseo_sitemap_detect_conflicts();
	$include_images = (bool) get_option( 'astute_sitemap_include_images', 1 );
	$news_enabled   = (bool) get_option( 'astute_news_sitemap_enabled', 1 );
	$news_name      = (string) get_option( 'astute_news_sitemap_name', '' );
	$news_conflicts = astseo_news_sitemap_detect_conflicts();
	$max_urls       = (int) get_option( 'astute_sitemap_max_urls', 1000 );
	$post_types     = (array) get_option( 'astute_sitemap_post_types', array( 'post', 'page' ) );
	$taxonomies     = (array) get_option( 'astute_sitemap_taxonomies', array( 'category', 'post_tag' ) );

	$all_post_types = get_post_types( array( 'public' => true ), 'objects' );
	$all_taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

	$sitemap_url = home_url( '/sitemap.xml' );

	?>
	<div class="wrap astute-admin-page">

		<div class="astute-page-head">
			<div class="astute-page-head-inner">
				<h1 class="astute-page-title">
					<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
					<?php esc_html_e( 'XML Sitemap', 'astute-seo' ); ?>
				</h1>
				<p class="astute-page-desc"><?php esc_html_e( 'Generate an XML sitemap that helps search engines discover and index your content.', 'astute-seo' ); ?></p>
			</div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="astute-notice astute-notice-success">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
				<span><?php esc_html_e( 'Settings saved.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'astute_sitemap_settings_save' ); ?>

			<?php /* ── General ── */ ?>
			<div class="astute-section-head"><h2><?php esc_html_e( 'General', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-head"><span><?php esc_html_e( 'Sitemap Settings', 'astute-seo' ); ?></span></div>
				<div class="astute-panel-body">
					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Enable XML Sitemap', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Generates /sitemap.xml and sub-sitemaps for each enabled content type.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_sitemap_enabled" value="1" <?php checked( $enabled ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<?php if ( $enabled ) : ?>
						<div class="astute-info-note" style="margin-top:12px;">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
							<span>
								<?php esc_html_e( 'Sitemap index:', 'astute-seo' ); ?>
								<a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener"><?php echo esc_url( $sitemap_url ); ?></a>
							</span>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $conflicts ) ) : ?>
						<div class="notice notice-warning inline" style="margin-top:12px;display:flex;align-items:flex-start;gap:12px;padding:12px 16px;">
							<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink:0;margin-top:2px;"><path d="M12 9v4M12 17h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/></svg>
							<span>
								<?php
								printf(
									/* translators: %s: comma-separated list of plugins already serving a sitemap. */
									esc_html__( '%s is already serving an XML sitemap on this site. Astute\'s sitemap is standing down to avoid two sitemaps advertising the same URLs.', 'astute-seo' ),
									esc_html( implode( ', ', $conflicts ) )
								);
								?>
							</span>
						</div>
					<?php endif; ?>

					<div class="astute-field-row" style="margin-top:12px;">
						<label class="astute-field">
							<strong><?php esc_html_e( 'Conflict handling', 'astute-seo' ); ?></strong><br>
							<select name="astute_sitemap_mode">
								<option value="auto" <?php selected( $mode, 'auto' ); ?>><?php esc_html_e( 'Auto — stand down when another plugin already serves a sitemap', 'astute-seo' ); ?></option>
								<option value="force" <?php selected( $mode, 'force' ); ?>><?php esc_html_e( 'Force — always serve, even if another plugin also does', 'astute-seo' ); ?></option>
								<option value="off" <?php selected( $mode, 'off' ); ?>><?php esc_html_e( 'Off — never serve, regardless of conflicts', 'astute-seo' ); ?></option>
							</select>
						</label>
					</div>
				</div>
			</div>

			<?php /* ── Google News ── */ ?>
			<div class="astute-section-head"><h2><?php esc_html_e( 'Google News', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-head"><span><?php esc_html_e( 'News Sitemap', 'astute-seo' ); ?></span></div>
				<div class="astute-panel-body">
					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Enable Google News sitemap', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Lists posts published in the last 48 hours in the Google News format, so new articles are found quickly. Works alongside Rank Math or Yoast — it is a separate file.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_news_sitemap_enabled" value="1" <?php checked( $news_enabled ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<?php if ( ! empty( $news_conflicts ) ) : ?>
						<div class="notice notice-warning inline" style="margin-top:12px;padding:12px 16px;">
							<span>
								<?php
								printf(
									/* translators: %s: plugins already serving a news sitemap. */
									esc_html__( '%s already serves a news sitemap, so this one is standing down.', 'astute-seo' ),
									esc_html( implode( ', ', $news_conflicts ) )
								);
								?>
							</span>
						</div>
					<?php elseif ( $news_enabled ) : ?>
						<div class="astute-info-note" style="margin-top:12px;">
							<span>
								<?php esc_html_e( 'News sitemap:', 'astute-seo' ); ?>
								<a href="<?php echo esc_url( astseo_news_sitemap_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( astseo_news_sitemap_url() ); ?></a>
								— <?php esc_html_e( 'submit it once in Google Search Console → Sitemaps.', 'astute-seo' ); ?>
							</span>
						</div>
					<?php endif; ?>

					<div class="astute-field-row" style="margin-top:12px;">
						<label class="astute-field">
							<strong><?php esc_html_e( 'Publication name', 'astute-seo' ); ?></strong><br>
							<input type="text" name="astute_news_sitemap_name" value="<?php echo esc_attr( $news_name ); ?>" placeholder="<?php echo esc_attr( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ); ?>" style="min-width:320px;">
							<span class="astute-toggle-desc" style="display:block;"><?php esc_html_e( 'Must match the name your site uses in Google News. Leave blank to use the site title.', 'astute-seo' ); ?></span>
						</label>
					</div>
				</div>
			</div>

			<?php /* ── Post Types ── */ ?>
			<div class="astute-section-head"><h2><?php esc_html_e( 'Post Types', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-body">
					<table class="widefat fixed striped astute-settings-table" style="max-width:560px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Post Type', 'astute-seo' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'URLs', 'astute-seo' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'Include', 'astute-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $all_post_types as $pt ) : ?>
								<?php
								$count    = astseo_sitemap_get_post_count( $pt->name );
								$checked  = in_array( $pt->name, $post_types, true );
								$pt_slug  = astseo_sitemap_type_to_slug( $pt->name );
								$pt_label = $pt->labels->singular_name;
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( $pt_label ); ?></strong>
										<span style="color:var(--astute-muted);font-size:12px;margin-left:6px;"><?php echo esc_html( $pt->name ); ?></span>
										<?php if ( $enabled && $checked && $count ) : ?>
											<a href="<?php echo esc_url( home_url( '/sitemap-' . $pt_slug . '.xml' ) ); ?>" target="_blank" rel="noopener" style="margin-left:8px;font-size:11px;">
												<?php esc_html_e( 'View', 'astute-seo' ); ?> &rarr;
											</a>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
									<td><input type="checkbox" name="astute_sitemap_post_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( $checked ); ?>></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<?php /* ── Taxonomies ── */ ?>
			<div class="astute-section-head"><h2><?php esc_html_e( 'Taxonomies', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-body">
					<table class="widefat fixed striped astute-settings-table" style="max-width:560px;">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Taxonomy', 'astute-seo' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'Terms', 'astute-seo' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'Include', 'astute-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $all_taxonomies as $tax ) : ?>
								<?php
								$count   = astseo_sitemap_get_term_count( $tax->name );
								$checked = in_array( $tax->name, $taxonomies, true );
								$slug    = astseo_sitemap_type_to_slug( $tax->name );
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( $tax->labels->singular_name ); ?></strong>
										<span style="color:var(--astute-muted);font-size:12px;margin-left:6px;"><?php echo esc_html( $tax->name ); ?></span>
										<?php if ( $enabled && $checked && $count ) : ?>
											<a href="<?php echo esc_url( home_url( '/sitemap-' . $slug . '.xml' ) ); ?>" target="_blank" rel="noopener" style="margin-left:8px;font-size:11px;">
												<?php esc_html_e( 'View', 'astute-seo' ); ?> &rarr;
											</a>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
									<td><input type="checkbox" name="astute_sitemap_taxonomies[]" value="<?php echo esc_attr( $tax->name ); ?>" <?php checked( $checked ); ?>></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<?php /* ── Options ── */ ?>
			<div class="astute-section-head"><h2><?php esc_html_e( 'Options', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-body">

					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Include images', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Add featured images and content images to each URL node (Google Image Sitemap extension).', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_sitemap_include_images" value="1" <?php checked( $include_images ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<div class="astute-toggle-row" style="border-bottom:none;">
						<div class="astute-toggle-info">
							<label for="astute_sitemap_max_urls" class="astute-toggle-label"><?php esc_html_e( 'URLs per sitemap', 'astute-seo' ); ?></label>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Maximum number of URLs in each sub-sitemap. Large sitemaps are split into paginated files automatically.', 'astute-seo' ); ?></span>
						</div>
						<select name="astute_sitemap_max_urls" id="astute_sitemap_max_urls" style="width:100px;">
							<?php foreach ( array( 500, 1000, 2000 ) as $option ) : ?>
								<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $max_urls, $option ); ?>>
									<?php echo esc_html( number_format_i18n( $option ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

				</div>
				<div class="astute-panel-footer">
					<div class="astute-form-actions">
						<button type="submit" name="astute_sitemap_save" class="astute-btn primary">
							<?php esc_html_e( 'Save Settings', 'astute-seo' ); ?>
						</button>
					</div>
				</div>
			</div>
		</form>

		<?php /* ── Sitemap Status ── */ ?>
		<?php if ( $enabled ) : ?>
			<div class="astute-section-head" style="margin-top:24px;"><h2><?php esc_html_e( 'Sitemap Status', 'astute-seo' ); ?></h2></div>
			<div class="astute-panel">
				<div class="astute-panel-body" style="padding:0;">
					<table class="widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Sitemap', 'astute-seo' ); ?></th>
								<th style="width:100px;"><?php esc_html_e( 'URLs', 'astute-seo' ); ?></th>
								<th style="width:80px;"><?php esc_html_e( 'View', 'astute-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td><strong><?php esc_html_e( 'Sitemap Index', 'astute-seo' ); ?></strong> <code style="font-size:11px;">/sitemap.xml</code></td>
								<td>—</td>
								<td><a href="<?php echo esc_url( $sitemap_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'astute-seo' ); ?></a></td>
							</tr>
							<?php foreach ( $all_post_types as $pt ) : ?>
								<?php
								if ( ! in_array( $pt->name, $post_types, true ) ) {
									continue;}
								?>
								<?php
								$count = astseo_sitemap_get_post_count( $pt->name );
								$pages = $count ? max( 1, (int) ceil( $count / $max_urls ) ) : 0;
								$slug  = astseo_sitemap_type_to_slug( $pt->name );
								?>
								<?php if ( $pages <= 1 ) : ?>
									<tr>
										<td><span style="color:var(--astute-muted);margin-right:4px;">&#8627;</span> <?php echo esc_html( $pt->labels->name ); ?> <code style="font-size:11px;">/sitemap-<?php echo esc_html( $slug ); ?>.xml</code></td>
										<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
										<td>
										<?php
										if ( $count ) :
											?>
											<a href="<?php echo esc_url( home_url( '/sitemap-' . $slug . '.xml' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'astute-seo' ); ?></a><?php endif; ?></td>
									</tr>
								<?php else : ?>
									<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
										<?php $loc = ( 1 === $i ) ? '/sitemap-' . $slug . '.xml' : '/sitemap-' . $slug . '-' . $i . '.xml'; ?>
										<tr>
											<td><span style="color:var(--astute-muted);margin-right:4px;">&#8627;</span> <?php echo esc_html( $pt->labels->name ); ?> (<?php echo esc_html( $i ); ?>) <code style="font-size:11px;"><?php echo esc_html( $loc ); ?></code></td>
											<td><?php echo esc_html( number_format_i18n( min( $max_urls, $count - ( $i - 1 ) * $max_urls ) ) ); ?></td>
											<td><a href="<?php echo esc_url( home_url( $loc ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'astute-seo' ); ?></a></td>
										</tr>
									<?php endfor; ?>
								<?php endif; ?>
							<?php endforeach; ?>

							<?php foreach ( $all_taxonomies as $tax ) : ?>
								<?php
								if ( ! in_array( $tax->name, $taxonomies, true ) ) {
									continue;}
								?>
								<?php
								$count = astseo_sitemap_get_term_count( $tax->name );
								$slug  = astseo_sitemap_type_to_slug( $tax->name );
								?>
								<tr>
									<td><span style="color:var(--astute-muted);margin-right:4px;">&#8627;</span> <?php echo esc_html( $tax->labels->name ); ?> <code style="font-size:11px;">/sitemap-<?php echo esc_html( $slug ); ?>.xml</code></td>
									<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
									<td>
									<?php
									if ( $count ) :
										?>
										<a href="<?php echo esc_url( home_url( '/sitemap-' . $slug . '.xml' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'astute-seo' ); ?></a><?php endif; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

	</div><!-- .wrap -->
	<?php
}
