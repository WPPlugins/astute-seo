<?php
/**
 * Article Schema — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Article Schema settings page, including the save handler.
 */
function astseo_article_schema_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$saved = false;
	$nonce = isset( $_POST['astute_article_schema_nonce'] )
		? sanitize_text_field( wp_unslash( $_POST['astute_article_schema_nonce'] ) )
		: '';

	if ( $nonce && wp_verify_nonce( $nonce, 'astute_article_schema_save' ) ) {

		// Enabled toggle.
		update_option( 'astute_article_schema_enabled', isset( $_POST['astute_article_schema_enabled'] ) ? 1 : 0 );

		// Article type — validated against allowlist.
		$allowed_types = array( 'Article', 'BlogPosting', 'NewsArticle' );
		$raw_type      = isset( $_POST['astute_article_schema_type'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_article_schema_type'] ) )
			: 'BlogPosting';
		if ( ! in_array( $raw_type, $allowed_types, true ) ) {
			$raw_type = 'BlogPosting';
		}
		update_option( 'astute_article_schema_type', $raw_type );

		// Post types — validated against registered public post types.
		$public_post_types = array_keys( get_post_types( array( 'public' => true ) ) );
		$raw_post_types    = isset( $_POST['astute_article_schema_post_types'] )
			? (array) wp_unslash( $_POST['astute_article_schema_post_types'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each element is sanitized with sanitize_key() in the foreach below
			: array();
		$sanitized_types   = array();
		foreach ( $raw_post_types as $pt ) {
			$pt = sanitize_key( $pt );
			if ( in_array( $pt, $public_post_types, true ) ) {
				$sanitized_types[] = $pt;
			}
		}
		update_option( 'astute_article_schema_post_types', $sanitized_types );

		// Publisher logo URL.
		$raw_logo = isset( $_POST['astute_article_schema_logo'] )
			? esc_url_raw( wp_unslash( $_POST['astute_article_schema_logo'] ) )
			: '';
		update_option( 'astute_article_schema_logo', $raw_logo );

		$saved = true;
	}

	// Read current values for display.
	$enabled    = (bool) get_option( 'astute_article_schema_enabled', 0 );
	$type       = (string) get_option( 'astute_article_schema_type', 'BlogPosting' );
	$post_types = (array) get_option( 'astute_article_schema_post_types', array( 'post' ) );
	$logo       = (string) get_option( 'astute_article_schema_logo', '' );

	$allowed_types     = array(
		'Article'     => __( 'Article', 'astute-seo' ),
		'BlogPosting' => __( 'BlogPosting', 'astute-seo' ),
		'NewsArticle' => __( 'NewsArticle', 'astute-seo' ),
	);
	$public_post_types = get_post_types( array( 'public' => true ), 'objects' );

	?>
	<div class="wrap astute-admin-page">

		<div class="astute-page-head">
			<div class="astute-page-head-inner">
				<h1 class="astute-page-title">
					<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
					<?php esc_html_e( 'Article Schema', 'astute-seo' ); ?>
				</h1>
				<p class="astute-page-desc"><?php esc_html_e( 'Automatically outputs Article JSON-LD for blog posts, helping Google include them in Top Stories and rich results.', 'astute-seo' ); ?></p>
			</div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="astute-notice astute-notice-success">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
				<span><?php esc_html_e( 'Settings saved.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<form method="post" action="">
			<?php wp_nonce_field( 'astute_article_schema_save', 'astute_article_schema_nonce' ); ?>

			<!-- Panel 1: Schema Settings -->
			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'Schema Settings', 'astute-seo' ); ?></h3>
				</div>
				<div class="astute-panel-body">

					<!-- Enable toggle -->
					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Enable Article schema', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Output Article JSON-LD on singular posts of the selected post types.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_article_schema_enabled" value="1" <?php checked( $enabled ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<!-- Article type dropdown -->
					<div style="margin-top:20px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_article_schema_type">
							<?php esc_html_e( 'Article type', 'astute-seo' ); ?>
						</label>
						<select id="astute_article_schema_type" name="astute_article_schema_type" class="astute-input" style="max-width:280px;">
							<?php foreach ( $allowed_types as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p style="margin:6px 0 0;font-size:13px;color:var(--ast-text-dim);">
							<?php esc_html_e( 'Choose the schema.org type that best describes your content. BlogPosting suits most blogs; NewsArticle is for news publishers; Article is the generic parent type.', 'astute-seo' ); ?>
						</p>
					</div>

					<!-- Post types checkboxes -->
					<div style="margin-top:20px;">
						<label style="display:block;font-weight:500;margin-bottom:8px;">
							<?php esc_html_e( 'Apply to post types', 'astute-seo' ); ?>
						</label>
						<?php foreach ( $public_post_types as $pt_key => $pt_obj ) : ?>
							<label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;cursor:pointer;">
								<input
									type="checkbox"
									name="astute_article_schema_post_types[]"
									value="<?php echo esc_attr( $pt_key ); ?>"
									<?php checked( in_array( $pt_key, $post_types, true ) ); ?>
								>
								<span>
									<?php echo esc_html( $pt_obj->labels->singular_name ); ?>
									<span style="font-size:12px;color:var(--ast-text-dim);">(<?php echo esc_html( $pt_key ); ?>)</span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>

					<!-- Publisher logo URL -->
					<div style="margin-top:20px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_article_schema_logo">
							<?php esc_html_e( 'Publisher logo URL', 'astute-seo' ); ?>
						</label>
						<input
							type="url"
							id="astute_article_schema_logo"
							name="astute_article_schema_logo"
							value="<?php echo esc_attr( $logo ); ?>"
							class="astute-input"
							style="max-width:480px;"
							placeholder="https://example.com/logo.png"
						>
						<p style="margin:6px 0 0;font-size:13px;color:var(--ast-text-dim);">
							<?php esc_html_e( 'Used in the publisher.logo field. Enter a direct image URL.', 'astute-seo' ); ?>
						</p>
					</div>

				</div>
			</div>

			<!-- Panel 2: What this outputs -->
			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'What this outputs', 'astute-seo' ); ?></h3>
				</div>
				<div class="astute-panel-body">
					<p style="margin:0 0 14px;font-size:13px;color:var(--ast-text-dim);">
						<?php esc_html_e( 'The following fields are included in the JSON-LD block added to each matching post.', 'astute-seo' ); ?>
					</p>
					<table style="width:100%;border-collapse:collapse;font-size:13px;">
						<thead>
							<tr style="border-bottom:1px solid var(--ast-border);">
								<th style="text-align:left;padding:8px 12px;color:var(--ast-text-dim);font-weight:500;width:160px;">
									<?php esc_html_e( 'Field', 'astute-seo' ); ?>
								</th>
								<th style="text-align:left;padding:8px 12px;color:var(--ast-text-dim);font-weight:500;">
									<?php esc_html_e( 'Source', 'astute-seo' ); ?>
								</th>
							</tr>
						</thead>
						<tbody>
							<?php
							$rows = array(
								array(
									__( 'Headline', 'astute-seo' ),
									__( 'Post title, truncated to 110 characters.', 'astute-seo' ),
								),
								array(
									__( 'URL', 'astute-seo' ),
									__( 'Canonical permalink of the post.', 'astute-seo' ),
								),
								array(
									__( 'Date Published', 'astute-seo' ),
									__( 'Post publish date, ISO 8601 format.', 'astute-seo' ),
								),
								array(
									__( 'Date Modified', 'astute-seo' ),
									__( 'Post last-modified date, ISO 8601 format.', 'astute-seo' ),
								),
								array(
									__( 'Author', 'astute-seo' ),
									__( 'Post author display name and author archive URL.', 'astute-seo' ),
								),
								array(
									__( 'Publisher', 'astute-seo' ),
									__( 'Site name (from Settings → General) and publisher logo URL if set above.', 'astute-seo' ),
								),
								array(
									__( 'Description', 'astute-seo' ),
									__( 'SEO description meta (_astute_seo_description) → post excerpt → first 30 words of content.', 'astute-seo' ),
								),
								array(
									__( 'Image', 'astute-seo' ),
									__( 'OG image override (_astute_og_image attachment ID) → featured image. Omitted if neither is set.', 'astute-seo' ),
								),
							);
							foreach ( $rows as $row ) :
								?>
								<tr style="border-bottom:1px solid var(--ast-border);">
									<td style="padding:8px 12px;font-weight:500;"><?php echo esc_html( $row[0] ); ?></td>
									<td style="padding:8px 12px;color:var(--ast-text-dim);"><?php echo esc_html( $row[1] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<div class="astute-form-actions">
				<button type="submit" class="astute-btn primary">
					<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
					<?php esc_html_e( 'Save Settings', 'astute-seo' ); ?>
				</button>
			</div>

		</form>

	</div><!-- .wrap -->
	<?php
}
