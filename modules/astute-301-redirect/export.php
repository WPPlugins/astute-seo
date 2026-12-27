<?php
/**
 * 301 Redirect Manager — CSV export handler and UI card.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams all redirect rules as a CSV download via admin-post.php.
 *
 * Columns: old_url, new_url, type, hit_count, last_accessed, created_at.
 * hit_count / last_accessed / created_at are read-only audit columns;
 * the importer ignores them so round-trip export → import is safe.
 */
function astseo_redirect_export_handler() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'astute-seo' ) );
	}
	check_admin_referer( 'astute_redirect_export' );

	global $wpdb;
	$table = $wpdb->prefix . 'astute_bci_category_redirects';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- full table export; $table built from $wpdb->prefix
	$rows = $wpdb->get_results(
		"SELECT old_slug, new_slug, type, hit_count, last_accessed, created_at FROM `{$table}` ORDER BY id ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is safe; built from $wpdb->prefix
	);

	// Clear any output buffering before streaming the file.
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="astute-redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
	header( 'Pragma: no-cache' );
	header( 'Expires: 0' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output is a stream; no WP_Filesystem equivalent for CSV streaming
	$out = fopen( 'php://output', 'w' );

	// UTF-8 BOM so Excel opens the file without garbling accented characters.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	fwrite( $out, "\xEF\xBB\xBF" );

	fputcsv( $out, array( 'old_url', 'new_url', 'type', 'hit_count', 'last_accessed', 'created_at' ) );

	foreach ( (array) $rows as $row ) {
		fputcsv(
			$out,
			array(
				(string) $row->old_slug,
				(string) $row->new_slug,
				(string) $row->type,
				(string) $row->hit_count,
				(string) $row->last_accessed,
				(string) $row->created_at,
			)
		);
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	fclose( $out );
	exit;
}

/**
 * Renders the Export Redirects UI card inside the 301 Redirect Manager page.
 */
function astseo_redirect_export_card() {
	?>
	<div class="notice notice-info" style="margin: 20px 0;">
		<h3><?php esc_html_e( 'Export Redirects', 'astute-seo' ); ?></h3>
		<p><?php esc_html_e( 'Download all redirect rules as a CSV file for backup, auditing, or migration to another site.', 'astute-seo' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="astute_redirect_export">
			<?php wp_nonce_field( 'astute_redirect_export' ); ?>
			<?php submit_button( esc_html__( 'Export Redirects', 'astute-seo' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}
