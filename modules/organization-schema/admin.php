<?php
/**
 * Organization Schema — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Organization & Website Schema settings page.
 */
function astseo_org_schema_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$saved = false;
	$nonce = isset( $_POST['astute_org_schema_nonce'] )
		? sanitize_text_field( wp_unslash( $_POST['astute_org_schema_nonce'] ) )
		: '';

	if ( $nonce && wp_verify_nonce( $nonce, 'astute_org_schema_save' ) ) {
		$org_type      = isset( $_POST['astute_org_schema_org_type'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_org_schema_org_type'] ) )
			: 'Organization';
		$allowed_types = array( 'Organization', 'Person' );
		if ( ! in_array( $org_type, $allowed_types, true ) ) {
			$org_type = 'Organization';
		}

		$new_opts = array(
			'enabled'          => isset( $_POST['astute_org_schema_enabled'] ) ? 1 : 0,
			'website_schema'   => isset( $_POST['astute_org_schema_website_schema'] ) ? 1 : 0,
			'org_type'         => $org_type,
			'name'             => isset( $_POST['astute_org_schema_name'] )
				? sanitize_text_field( wp_unslash( $_POST['astute_org_schema_name'] ) )
				: '',
			'description'      => isset( $_POST['astute_org_schema_description'] )
				? sanitize_textarea_field( wp_unslash( $_POST['astute_org_schema_description'] ) )
				: '',
			'url'              => isset( $_POST['astute_org_schema_url'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_url'] ) )
				: '',
			'logo_url'         => isset( $_POST['astute_org_schema_logo_url'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_logo_url'] ) )
				: '',
			'social_facebook'  => isset( $_POST['astute_org_schema_social_facebook'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_facebook'] ) )
				: '',
			'social_twitter'   => isset( $_POST['astute_org_schema_social_twitter'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_twitter'] ) )
				: '',
			'social_instagram' => isset( $_POST['astute_org_schema_social_instagram'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_instagram'] ) )
				: '',
			'social_linkedin'  => isset( $_POST['astute_org_schema_social_linkedin'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_linkedin'] ) )
				: '',
			'social_youtube'   => isset( $_POST['astute_org_schema_social_youtube'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_youtube'] ) )
				: '',
			'social_pinterest' => isset( $_POST['astute_org_schema_social_pinterest'] )
				? esc_url_raw( wp_unslash( $_POST['astute_org_schema_social_pinterest'] ) )
				: '',
		);

		update_option( 'astute_organization_schema', $new_opts );
		$saved = true;
	}

	$opts = wp_parse_args(
		(array) get_option( 'astute_organization_schema', array() ),
		astseo_org_schema_defaults()
	);

	?>
	<div class="wrap astute-admin-page">

		<div class="astute-page-head">
			<div class="astute-page-head-inner">
				<h1 class="astute-page-title">
					<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
					<?php esc_html_e( 'Organization & Website Schema', 'astute-seo' ); ?>
				</h1>
				<p class="astute-page-desc"><?php esc_html_e( 'Outputs Organization (or Person) and WebSite JSON-LD on every page — powers Google\'s Knowledge Panel and sitelinks searchbox.', 'astute-seo' ); ?></p>
			</div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="astute-notice astute-notice-success">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
				<span><?php esc_html_e( 'Settings saved.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<form method="post" action="">
			<?php wp_nonce_field( 'astute_org_schema_save', 'astute_org_schema_nonce' ); ?>

			<!-- Status -->
			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head"><h3><?php esc_html_e( 'Status', 'astute-seo' ); ?></h3></div>
				<div class="astute-panel-body">

					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Enable organization schema', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Output Organization/Person and WebSite JSON-LD on every page. Requires at least an organization name to be set.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_org_schema_enabled" value="1" <?php checked( ! empty( $opts['enabled'] ) ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<div class="astute-toggle-row" style="margin-top:16px;">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Add WebSite + SearchAction schema', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Outputs a WebSite block with a SearchAction, enabling the Google sitelinks searchbox in search results.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_org_schema_website_schema" value="1" <?php checked( ! empty( $opts['website_schema'] ) ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<div style="margin-top:20px;">
						<label style="display:block;font-weight:500;margin-bottom:8px;"><?php esc_html_e( 'Organization type', 'astute-seo' ); ?></label>
						<label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
							<input type="radio" name="astute_org_schema_org_type" value="Organization" <?php checked( 'Organization' === $opts['org_type'] ); ?>>
							<?php esc_html_e( 'Organization', 'astute-seo' ); ?>
						</label>
						<label style="display:flex;align-items:center;gap:8px;">
							<input type="radio" name="astute_org_schema_org_type" value="Person" <?php checked( 'Person' === $opts['org_type'] ); ?>>
							<?php esc_html_e( 'Person', 'astute-seo' ); ?>
						</label>
					</div>

				</div>
			</div>

			<!-- Identity -->
			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head"><h3><?php esc_html_e( 'Identity', 'astute-seo' ); ?></h3></div>
				<div class="astute-panel-body">

					<div style="margin-bottom:16px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_org_schema_name">
							<?php esc_html_e( 'Name', 'astute-seo' ); ?> <span style="color:var(--ast-danger);">*</span>
						</label>
						<input
							type="text"
							id="astute_org_schema_name"
							name="astute_org_schema_name"
							value="<?php echo esc_attr( $opts['name'] ); ?>"
							class="astute-input"
							style="max-width:480px;"
							placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"
						>
					</div>

					<div style="margin-bottom:16px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_org_schema_description">
							<?php esc_html_e( 'Description', 'astute-seo' ); ?>
						</label>
						<textarea
							id="astute_org_schema_description"
							name="astute_org_schema_description"
							class="astute-input"
							style="max-width:480px;height:80px;"
						><?php echo esc_textarea( $opts['description'] ); ?></textarea>
					</div>

					<div style="margin-bottom:16px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_org_schema_url">
							<?php esc_html_e( 'URL', 'astute-seo' ); ?>
						</label>
						<input
							type="url"
							id="astute_org_schema_url"
							name="astute_org_schema_url"
							value="<?php echo esc_attr( $opts['url'] ); ?>"
							class="astute-input"
							style="max-width:480px;"
							placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"
						>
					</div>

					<div>
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_org_schema_logo_url">
							<?php esc_html_e( 'Logo URL', 'astute-seo' ); ?>
						</label>
						<input
							type="url"
							id="astute_org_schema_logo_url"
							name="astute_org_schema_logo_url"
							value="<?php echo esc_attr( $opts['logo_url'] ); ?>"
							class="astute-input"
							style="max-width:480px;"
							placeholder="https://example.com/logo.png"
						>
						<p style="margin:6px 0 0;font-size:13px;color:var(--ast-text-dim);">
							<?php esc_html_e( 'Direct URL to your logo image. Used in the logo field of the Organisation schema block.', 'astute-seo' ); ?>
						</p>
					</div>

				</div>
			</div>

			<!-- Social Profiles -->
			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head"><h3><?php esc_html_e( 'Social Profiles', 'astute-seo' ); ?></h3></div>
				<div class="astute-panel-body">

					<p style="margin:0 0 16px;font-size:13px;color:var(--ast-text-dim);">
						<?php esc_html_e( 'Profile URLs are added to the sameAs field in the schema, helping Google connect your organisation across the web.', 'astute-seo' ); ?>
					</p>

					<?php
					$social_fields = array(
						'social_facebook'  => array(
							'label'       => 'Facebook',
							'placeholder' => 'https://facebook.com/yourpage',
						),
						'social_twitter'   => array(
							'label'       => 'X / Twitter',
							'placeholder' => 'https://x.com/yourhandle',
						),
						'social_instagram' => array(
							'label'       => 'Instagram',
							'placeholder' => 'https://instagram.com/yourhandle',
						),
						'social_linkedin'  => array(
							'label'       => 'LinkedIn',
							'placeholder' => 'https://linkedin.com/company/yourcompany',
						),
						'social_youtube'   => array(
							'label'       => 'YouTube',
							'placeholder' => 'https://youtube.com/@yourchannel',
						),
						'social_pinterest' => array(
							'label'       => 'Pinterest',
							'placeholder' => 'https://pinterest.com/yourprofile',
						),
					);
					foreach ( $social_fields as $key => $field ) :
						?>
						<div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;max-width:600px;">
							<label style="width:90px;font-weight:500;flex-shrink:0;"><?php echo esc_html( $field['label'] ); ?></label>
							<input
								type="url"
								name="astute_org_schema_<?php echo esc_attr( $key ); ?>"
								value="<?php echo esc_attr( $opts[ $key ] ); ?>"
								class="astute-input"
								style="flex:1;"
								placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>"
							>
						</div>
					<?php endforeach; ?>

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
