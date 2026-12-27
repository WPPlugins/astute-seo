<?php
/**
 * Breadcrumb Schema — admin settings page.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Breadcrumb Schema settings page.
 */
function astseo_breadcrumb_schema_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
	}

	$saved = false;
	$nonce = isset( $_POST['astute_breadcrumb_nonce'] )
		? sanitize_text_field( wp_unslash( $_POST['astute_breadcrumb_nonce'] ) )
		: '';

	if ( $nonce && wp_verify_nonce( $nonce, 'astute_breadcrumb_save' ) ) {
		update_option( 'astute_breadcrumb_schema_enabled', isset( $_POST['astute_breadcrumb_enabled'] ) ? 1 : 0 );
		update_option(
			'astute_breadcrumb_home_label',
			isset( $_POST['astute_breadcrumb_home_label'] )
				? sanitize_text_field( wp_unslash( $_POST['astute_breadcrumb_home_label'] ) )
				: 'Home'
		);
		$saved = true;
	}

	$enabled    = (bool) get_option( 'astute_breadcrumb_schema_enabled', 1 );
	$home_label = (string) get_option( 'astute_breadcrumb_home_label', __( 'Home', 'astute-seo' ) );
	if ( '' === $home_label ) {
		$home_label = __( 'Home', 'astute-seo' );
	}

	?>
	<div class="wrap astute-admin-page">

		<div class="astute-page-head">
			<div class="astute-page-head-inner">
				<h1 class="astute-page-title">
					<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
					<?php esc_html_e( 'Breadcrumb Schema', 'astute-seo' ); ?>
				</h1>
				<p class="astute-page-desc"><?php esc_html_e( 'Automatically injects JSON-LD BreadcrumbList structured data on posts, pages, archives, and search results. Google uses this to display breadcrumb trails in search results.', 'astute-seo' ); ?></p>
			</div>
		</div>

		<?php if ( $saved ) : ?>
			<div class="astute-notice astute-notice-success">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
				<span><?php esc_html_e( 'Settings saved.', 'astute-seo' ); ?></span>
			</div>
		<?php endif; ?>

		<form method="post" action="">
			<?php wp_nonce_field( 'astute_breadcrumb_save', 'astute_breadcrumb_nonce' ); ?>

			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'Breadcrumb JSON-LD', 'astute-seo' ); ?></h3>
				</div>
				<div class="astute-panel-body">

					<div class="astute-toggle-row">
						<div class="astute-toggle-info">
							<span class="astute-toggle-label"><?php esc_html_e( 'Enable breadcrumb schema', 'astute-seo' ); ?></span>
							<span class="astute-toggle-desc"><?php esc_html_e( 'Output BreadcrumbList JSON-LD on all non-homepage URLs. No breadcrumb is shown on the front page.', 'astute-seo' ); ?></span>
						</div>
						<label class="astute-switch">
							<input type="checkbox" name="astute_breadcrumb_enabled" value="1" <?php checked( $enabled ); ?>>
							<span class="astute-switch-slider"></span>
						</label>
					</div>

					<div style="margin-top:20px;">
						<label style="display:block;font-weight:500;margin-bottom:6px;" for="astute_breadcrumb_home_label">
							<?php esc_html_e( 'Home breadcrumb label', 'astute-seo' ); ?>
						</label>
						<input
							type="text"
							id="astute_breadcrumb_home_label"
							name="astute_breadcrumb_home_label"
							value="<?php echo esc_attr( $home_label ); ?>"
							class="astute-input"
							style="max-width:300px;"
							placeholder="Home"
						>
						<p style="margin:6px 0 0;font-size:13px;color:var(--ast-text-dim);">
							<?php esc_html_e( 'The name of the first item in every breadcrumb trail (links to the homepage).', 'astute-seo' ); ?>
						</p>
					</div>

				</div>
			</div>

			<div class="astute-panel" style="margin-bottom:20px;">
				<div class="astute-panel-head">
					<h3><?php esc_html_e( 'What gets a breadcrumb?', 'astute-seo' ); ?></h3>
				</div>
				<div class="astute-panel-body">
					<table style="width:100%;border-collapse:collapse;font-size:13px;">
						<thead>
							<tr style="border-bottom:1px solid var(--ast-border);">
								<th style="text-align:left;padding:8px 12px;color:var(--ast-text-dim);font-weight:500;"><?php esc_html_e( 'Page type', 'astute-seo' ); ?></th>
								<th style="text-align:left;padding:8px 12px;color:var(--ast-text-dim);font-weight:500;"><?php esc_html_e( 'Breadcrumb trail', 'astute-seo' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$rows = array(
								array( __( 'Blog post', 'astute-seo' ), __( 'Home › Category › Post Title', 'astute-seo' ) ),
								array( __( 'Page (with parent)', 'astute-seo' ), __( 'Home › Parent Page › Page Title', 'astute-seo' ) ),
								array( __( 'Page (no parent)', 'astute-seo' ), __( 'Home › Page Title', 'astute-seo' ) ),
								array( __( 'Category archive', 'astute-seo' ), __( 'Home › Category Name', 'astute-seo' ) ),
								array( __( 'Tag / taxonomy archive', 'astute-seo' ), __( 'Home › Tag Name', 'astute-seo' ) ),
								array( __( 'Author archive', 'astute-seo' ), __( 'Home › Author Name', 'astute-seo' ) ),
								array( __( 'Year archive', 'astute-seo' ), __( 'Home › 2024', 'astute-seo' ) ),
								array( __( 'Month archive', 'astute-seo' ), __( 'Home › 2024 › March', 'astute-seo' ) ),
								array( __( 'Day archive', 'astute-seo' ), __( 'Home › 2024 › March › 15', 'astute-seo' ) ),
								array( __( 'Search results', 'astute-seo' ), __( 'Home › Search results for "query"', 'astute-seo' ) ),
								array( __( 'Front page / blog index', 'astute-seo' ), __( '— (skipped; no breadcrumbs on the root)', 'astute-seo' ) ),
							);
							foreach ( $rows as $row ) :
								?>
								<tr style="border-bottom:1px solid var(--ast-border);">
									<td style="padding:8px 12px;"><?php echo esc_html( $row[0] ); ?></td>
									<td style="padding:8px 12px;color:var(--ast-text-dim);font-family:monospace;font-size:12px;"><?php echo esc_html( $row[1] ); ?></td>
								</tr>
								<?php
							endforeach;
							?>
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
