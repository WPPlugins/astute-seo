<?php
/**
 * Table of Contents module — bootstrap.
 *
 * Loads sub-modules, registers the content filter, widget, post meta,
 * and per-post meta box.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/generator.php';
require_once __DIR__ . '/widget.php';
require_once __DIR__ . '/settings.php';

// ── Front-end stylesheet ──────────────────────────────────────────────────────

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! get_option( 'astute_toc_enabled', 0 ) ) {
			return;
		}
		if ( ! is_singular( array( 'post', 'page' ) ) ) {
			return;
		}
		wp_enqueue_style(
			'astute-toc',
			plugin_dir_url( __FILE__ ) . 'toc.css',
			array(),
			(string) filemtime( __DIR__ . '/toc.css' )
		);
	}
);

// ── Content filter (priority 12 — after do_shortcode at 11) ─────────────────
// Injects id attributes into heading tags so anchor links work.
// In inline mode it also prepends the TOC HTML.
// Caches the resolved heading list for the widget (right-sidebar case).

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! get_option( 'astute_toc_enabled', 0 ) ) {
			return $content;
		}
		if ( ! is_singular( array( 'post', 'page' ) ) ) {
			return $content;
		}
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return $content;
		}

		$result = astseo_toc_maybe_generate( $content, $post_id );
		if ( null === $result ) {
			return $content;
		}

		// Cache headings for the sidebar widget (right-sidebar case).
		astseo_toc_headings_cache( $post_id, $result['headings'] );

		$placement = (string) get_option( 'astute_toc_placement', 'inline' );
		if ( 'inline' === $placement ) {
			return $result['toc'] . $result['content'];
		}

		// Widget mode: return content with IDs injected, TOC rendered by widget.
		return $result['content'];
	},
	12
);

// ── Widget registration ───────────────────────────────────────────────────────

add_action(
	'widgets_init',
	function () {
		register_widget( 'Astseo_TOC_Widget' );
	}
);

// ── Post meta registration ────────────────────────────────────────────────────

add_action(
	'init',
	function () {
		foreach ( array( 'post', 'page' ) as $post_type ) {
			register_post_meta(
				$post_type,
				'_astute_toc_disabled',
				array(
					'show_in_rest'  => true,
					'single'        => true,
					'type'          => 'boolean',
					'auth_callback' => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
			register_post_meta(
				$post_type,
				'_astute_toc_heading_levels',
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}
);

// ── Per-post meta box ─────────────────────────────────────────────────────────

add_action(
	'add_meta_boxes',
	function () {
		if ( ! get_option( 'astute_toc_enabled', 0 ) ) {
			return;
		}
		add_meta_box(
			'astute_toc_meta',
			__( 'Table of Contents', 'astute-seo' ),
			'astseo_toc_render_meta_box',
			array( 'post', 'page' ),
			'side',
			'default'
		);
	}
);

/**
 * Renders the per-post TOC meta box.
 *
 * @param WP_Post $post Current post object.
 * @return void
 */
function astseo_toc_render_meta_box( $post ) {
	wp_nonce_field( 'astute_toc_meta_save', 'astute_toc_meta_nonce' );

	$disabled        = (bool) get_post_meta( $post->ID, '_astute_toc_disabled', true );
	$override_string = (string) get_post_meta( $post->ID, '_astute_toc_heading_levels', true );
	$override_levels = '' !== $override_string ? explode( ',', $override_string ) : array();

	$type_key       = ( 'page' === $post->post_type ) ? 'page' : 'post';
	$default_levels = (array) get_option( 'astute_toc_heading_levels_' . $type_key, array( 'h2', 'h3' ) );
	$defaults_str   = implode( ', ', array_map( 'strtoupper', $default_levels ) );

	?>
	<p>
		<label>
			<input type="checkbox" name="astute_toc_disabled" value="1" <?php checked( $disabled ); ?>>
			<?php esc_html_e( 'Disable TOC for this item', 'astute-seo' ); ?>
		</label>
	</p>
	<fieldset>
		<legend style="font-weight:600;margin-bottom:4px;font-size:12px;">
			<?php esc_html_e( 'Override heading levels', 'astute-seo' ); ?>
		</legend>
		<p style="font-size:11px;color:#666;margin:0 0 6px;">
			<?php esc_html_e( 'Leave all unchecked to use the site default.', 'astute-seo' ); ?>
		</p>
		<?php foreach ( array( 'h2', 'h3', 'h4' ) as $level ) : ?>
			<label style="display:block;margin:3px 0;">
				<input type="checkbox"
					name="astute_toc_override_levels[]"
					value="<?php echo esc_attr( $level ); ?>"
					<?php checked( in_array( $level, $override_levels, true ) ); ?>>
				<?php echo esc_html( strtoupper( $level ) ); ?>
			</label>
		<?php endforeach; ?>
		<?php if ( empty( $override_levels ) ) : ?>
			<p style="font-size:11px;color:#888;margin:6px 0 0;">
				<?php
				printf(
					/* translators: %s: comma-separated list of heading levels e.g. "H2, H3" */
					esc_html__( 'Site default: %s', 'astute-seo' ),
					esc_html( $defaults_str )
				);
				?>
			</p>
		<?php endif; ?>
	</fieldset>
	<?php
}

// ── Meta box save ─────────────────────────────────────────────────────────────

add_action(
	'save_post',
	function ( $post_id ) {
		if ( ! isset( $_POST['astute_toc_meta_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['astute_toc_meta_nonce'] ) ), 'astute_toc_meta_save' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$disabled = isset( $_POST['astute_toc_disabled'] ) ? 1 : 0;
		update_post_meta( $post_id, '_astute_toc_disabled', $disabled );

		$raw_levels = isset( $_POST['astute_toc_override_levels'] )
			? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['astute_toc_override_levels'] ) )
			: array();

		$valid    = array( 'h2', 'h3', 'h4' );
		$filtered = array();
		foreach ( $raw_levels as $l ) {
			if ( in_array( $l, $valid, true ) ) {
				$filtered[] = $l;
			}
		}

		if ( empty( $filtered ) ) {
			delete_post_meta( $post_id, '_astute_toc_heading_levels' );
		} else {
			update_post_meta( $post_id, '_astute_toc_heading_levels', implode( ',', $filtered ) );
		}
	}
);
