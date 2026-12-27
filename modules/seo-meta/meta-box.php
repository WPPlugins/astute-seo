<?php
/**
 * SEO Meta — classic editor meta box.
 *
 * Registers an "Astute SEO" meta box on post and page edit screens so the
 * per-post SEO fields are accessible in the classic (TinyMCE) editor, not
 * only in the Gutenberg block editor sidebar panel.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the Astute SEO meta box on post and page edit screens.
 */
add_action(
	'add_meta_boxes',
	function () {
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return;
		}
		foreach ( array( 'post', 'page' ) as $post_type ) {
			add_meta_box(
				'astute-seo-meta',
				__( 'Astute SEO', 'astute-seo' ),
				'astseo_seo_render_classic_meta_box',
				$post_type,
				'normal',
				'high'
			);
		}
	}
);

/**
 * Render the SEO meta box fields.
 *
 * @param WP_Post $post The current post being edited.
 */
function astseo_seo_render_classic_meta_box( WP_Post $post ) {
	$title             = (string) get_post_meta( $post->ID, '_astute_seo_title', true );
	$description       = (string) get_post_meta( $post->ID, '_astute_seo_description', true );
	$canonical         = (string) get_post_meta( $post->ID, '_astute_seo_canonical', true );
	$noindex           = (bool) get_post_meta( $post->ID, '_astute_seo_robots_noindex', true );
	$nofollow          = (bool) get_post_meta( $post->ID, '_astute_seo_robots_nofollow', true );
	$focus_keyword     = (string) get_post_meta( $post->ID, '_astute_focus_keyword', true );
	$og_title          = (string) get_post_meta( $post->ID, '_astute_og_title', true );
	$og_description    = (string) get_post_meta( $post->ID, '_astute_og_description', true );
	$og_image_id       = (int) get_post_meta( $post->ID, '_astute_og_image', true );
	$og_image_url      = $og_image_id > 0 ? (string) wp_get_attachment_image_url( $og_image_id, 'medium' ) : '';
	$nosnippet         = (bool) get_post_meta( $post->ID, '_astute_seo_robots_nosnippet', true );
	$max_snippet       = (string) get_post_meta( $post->ID, '_astute_seo_robots_max_snippet', true );
	$max_image_preview = (string) get_post_meta( $post->ID, '_astute_seo_robots_max_image_preview', true );
	$max_video_preview = (string) get_post_meta( $post->ID, '_astute_seo_robots_max_video_preview', true );

	wp_nonce_field( 'astute_seo_classic_meta_box', 'astute_seo_classic_nonce' );

	// Data passed to the preview JS.
	$preview_data = array(
		'siteUrl'   => esc_url( home_url() ),
		'postUrl'   => esc_url( (string) get_permalink( $post->ID ) ),
		'postTitle' => get_the_title( $post->ID ),
		'siteName'  => get_bloginfo( 'name' ),
		'titleSep'  => get_option( 'astute_seo_title_sep', '|' ),
		'initTitle' => $title,
		'initDesc'  => $description,
	);
	?>

	<?php wp_enqueue_style( 'astseo-serp-preview', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/serp-preview.css', array(), ASTSEO_VERSION ); ?>

	<div id="astute-serp-preview">
		<div class="asp-toggle">
			<button type="button" id="asp-desktop-btn" class="active" onclick="astuteSerp.setDevice('desktop')">&#128421; Desktop</button>
			<button type="button" id="asp-mobile-btn" onclick="astuteSerp.setDevice('mobile')">&#128241; Mobile</button>
		</div>
		<div id="asp-card" style="max-width:100%;transition:max-width .2s ease;overflow:hidden;">
			<div class="asp-site-row">
				<div class="asp-favicon" id="asp-favicon">G</div>
				<div>
					<div class="asp-host" id="asp-host"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></div>
					<div class="asp-breadcrumb" id="asp-breadcrumb"></div>
				</div>
			</div>
			<div class="asp-title asp-empty" id="asp-title"><?php esc_html_e( '(no SEO title — using post title)', 'astute-seo' ); ?></div>
			<div class="asp-desc asp-empty" id="asp-desc"><?php esc_html_e( '(no meta description — add one below)', 'astute-seo' ); ?></div>
		</div>
	</div>
	<div class="astute-serp-meter-wrap">
		<div class="astute-serp-meter-bar"><div class="astute-serp-meter-fill" id="asp-title-bar" style="width:0%;background:#757575;"></div></div>
		<p class="astute-serp-meter-label" id="asp-title-label" style="color:#757575;"><strong><?php esc_html_e( 'Title:', 'astute-seo' ); ?></strong> 0 chars / ~0px</p>
		<div class="astute-serp-meter-bar"><div class="astute-serp-meter-fill" id="asp-desc-bar" style="width:0%;background:#757575;"></div></div>
		<p class="astute-serp-meter-label" id="asp-desc-label" style="color:#757575;"><strong><?php esc_html_e( 'Description:', 'astute-seo' ); ?></strong> 0 chars</p>
	</div>

	<div id="astute-focus-wrap" style="margin-bottom:16px;">
		<p style="margin:0 0 6px;font-size:13px;font-weight:600;"><?php esc_html_e( 'Focus Keyword Analysis', 'astute-seo' ); ?></p>
		<label for="astute_focus_keyword" style="display:block;margin-bottom:6px;font-size:12px;color:#555;">
			<?php esc_html_e( 'Target keyword or phrase:', 'astute-seo' ); ?>
		</label>
		<input type="text" id="astute_focus_keyword" name="astute_focus_keyword"
			value="<?php echo esc_attr( $focus_keyword ); ?>"
			class="large-text"
			placeholder="<?php esc_attr_e( 'e.g. best running shoes', 'astute-seo' ); ?>"
			style="max-width:460px;margin-bottom:10px;" />
		<div id="astute-focus-score" style="display:none;margin-bottom:10px;padding:8px 10px;border-radius:4px;border-left:3px solid #ccc;background:#f9f9f9;">
			<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px;">
				<span id="astute-score-label" style="font-size:12px;font-weight:600;color:#1e1e1e;"></span>
				<span id="astute-score-pct" style="font-size:12px;font-weight:700;"></span>
			</div>
			<div style="height:4px;background:#e0e0e0;border-radius:2px;overflow:hidden;">
				<div id="astute-score-bar" style="height:100%;border-radius:2px;transition:width .3s ease,background .3s ease;width:0%;"></div>
			</div>
		</div>
		<div id="astute-focus-checks" style="font-family:-apple-system,BlinkMacSystemFont,sans-serif;"></div>
	</div>

	<hr style="margin:0 0 12px;border:none;border-top:1px solid #ddd;" />

	<table class="form-table" style="margin-top:4px;">
		<tr>
			<th scope="row" style="width:150px;padding-left:0;">
				<label for="astute_seo_title"><?php esc_html_e( 'SEO Title', 'astute-seo' ); ?></label>
			</th>
			<td>
				<input
					type="text"
					id="astute_seo_title"
					name="astute_seo_title"
					value="<?php echo esc_attr( $title ); ?>"
					class="large-text"
					maxlength="200"
				/>
				<p class="description">
					<span id="astute_seo_title_count" style="font-weight:600;">0</span>/60
					<?php esc_html_e( 'characters — leave blank to use the global template from SEO Settings.', 'astute-seo' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_seo_description"><?php esc_html_e( 'Meta Description', 'astute-seo' ); ?></label>
			</th>
			<td>
				<textarea
					id="astute_seo_description"
					name="astute_seo_description"
					rows="3"
					class="large-text"
					maxlength="500"
				><?php echo esc_textarea( $description ); ?></textarea>
				<p class="description">
					<span id="astute_seo_description_count" style="font-weight:600;">0</span>/160
					<?php esc_html_e( 'characters — aim for 120–160.', 'astute-seo' ); ?>
				</p>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_seo_canonical"><?php esc_html_e( 'Canonical URL', 'astute-seo' ); ?></label>
			</th>
			<td>
				<input
					type="url"
					id="astute_seo_canonical"
					name="astute_seo_canonical"
					value="<?php echo esc_attr( $canonical ); ?>"
					class="large-text"
					placeholder="<?php esc_attr_e( 'Leave blank to use the default permalink', 'astute-seo' ); ?>"
				/>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;"><?php esc_html_e( 'Robots', 'astute-seo' ); ?></th>
			<td>
				<label style="display:block;margin-bottom:6px;">
					<input type="checkbox" name="astute_seo_noindex" value="1" <?php checked( $noindex ); ?>>
					<?php esc_html_e( 'Noindex — exclude this post from search engine results', 'astute-seo' ); ?>
				</label>
				<label style="display:block;">
					<input type="checkbox" name="astute_seo_nofollow" value="1" <?php checked( $nofollow ); ?>>
					<?php esc_html_e( 'Nofollow — do not follow links on this page', 'astute-seo' ); ?>
				</label>
			</td>
		</tr>
	</table>

	<hr style="margin:16px 0 12px;border:none;border-top:1px solid #ddd;" />
	<p style="margin:0 0 10px;font-size:13px;font-weight:600;"><?php esc_html_e( 'Social Preview Override', 'astute-seo' ); ?></p>
	<p style="margin:0 0 10px;font-size:12px;color:#555;"><?php esc_html_e( 'Override what appears when this post is shared on Facebook, X, LinkedIn, etc. Leave blank to use the SEO title/description/featured image.', 'astute-seo' ); ?></p>
	<table class="form-table" style="margin-top:4px;">
		<tr>
			<th scope="row" style="width:150px;padding-left:0;">
				<label for="astute_og_title"><?php esc_html_e( 'Social Title', 'astute-seo' ); ?></label>
			</th>
			<td>
				<input type="text" id="astute_og_title" name="astute_og_title"
					value="<?php echo esc_attr( $og_title ); ?>" class="large-text" maxlength="200" />
				<p class="description"><?php esc_html_e( 'Leave blank to use the SEO title (or post title).', 'astute-seo' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_og_description"><?php esc_html_e( 'Social Description', 'astute-seo' ); ?></label>
			</th>
			<td>
				<textarea id="astute_og_description" name="astute_og_description"
					rows="2" class="large-text" maxlength="500"><?php echo esc_textarea( $og_description ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Leave blank to use the meta description.', 'astute-seo' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;"><?php esc_html_e( 'Social Image', 'astute-seo' ); ?></th>
			<td>
				<input type="hidden" id="astute_og_image" name="astute_og_image" value="<?php echo esc_attr( (string) $og_image_id ); ?>">
				<div style="display:flex;align-items:flex-start;gap:10px;flex-wrap:wrap;">
					<?php if ( $og_image_url ) : ?>
						<img id="astute-og-preview" src="<?php echo esc_url( $og_image_url ); ?>" alt="" style="max-width:120px;height:auto;border-radius:4px;border:1px solid #ddd;">
					<?php else : ?>
						<img id="astute-og-preview" src="" alt="" style="max-width:120px;height:auto;border-radius:4px;border:1px solid #ddd;display:none;">
					<?php endif; ?>
					<div>
						<button type="button" id="astute-og-image-btn" class="button"><?php esc_html_e( 'Choose Image', 'astute-seo' ); ?></button>
						<button type="button" id="astute-og-remove" class="button" style="<?php echo $og_image_id ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Remove', 'astute-seo' ); ?></button>
						<p class="description" style="margin-top:6px;"><?php esc_html_e( 'Recommended: 1200×630 px. Leave blank to use the featured image.', 'astute-seo' ); ?></p>
					</div>
				</div>
			</td>
		</tr>
	</table>

	<hr style="margin:16px 0 12px;border:none;border-top:1px solid #ddd;" />
	<p style="margin:0 0 10px;font-size:13px;font-weight:600;"><?php esc_html_e( 'Advanced Robots', 'astute-seo' ); ?></p>
	<table class="form-table" style="margin-top:4px;">
		<tr>
			<th scope="row" style="width:150px;padding-left:0;"><?php esc_html_e( 'No Snippet', 'astute-seo' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="astute_seo_nosnippet" value="1" <?php checked( $nosnippet ); ?>>
					<?php esc_html_e( 'nosnippet — prevent Google from showing a text snippet for this page', 'astute-seo' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_max_snippet"><?php esc_html_e( 'Max Snippet', 'astute-seo' ); ?></label>
			</th>
			<td>
				<input type="number" id="astute_max_snippet" name="astute_max_snippet"
					value="<?php echo esc_attr( $max_snippet ); ?>" min="-1" style="width:90px;" placeholder="-1">
				<p class="description"><?php esc_html_e( 'Max characters for the search snippet. -1 = unlimited (default). Leave blank to not set.', 'astute-seo' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_max_image_preview"><?php esc_html_e( 'Max Image Preview', 'astute-seo' ); ?></label>
			</th>
			<td>
				<select id="astute_max_image_preview" name="astute_max_image_preview" style="width:200px;">
					<option value="" <?php selected( $max_image_preview, '' ); ?>><?php esc_html_e( '— not set (default) —', 'astute-seo' ); ?></option>
					<option value="none" <?php selected( $max_image_preview, 'none' ); ?>><?php esc_html_e( 'none — no preview image', 'astute-seo' ); ?></option>
					<option value="standard" <?php selected( $max_image_preview, 'standard' ); ?>><?php esc_html_e( 'standard — small thumbnail', 'astute-seo' ); ?></option>
					<option value="large" <?php selected( $max_image_preview, 'large' ); ?>><?php esc_html_e( 'large — large image (Google default)', 'astute-seo' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row" style="padding-left:0;">
				<label for="astute_max_video_preview"><?php esc_html_e( 'Max Video Preview', 'astute-seo' ); ?></label>
			</th>
			<td>
				<input type="number" id="astute_max_video_preview" name="astute_max_video_preview"
					value="<?php echo esc_attr( $max_video_preview ); ?>" min="-1" style="width:90px;" placeholder="-1">
				<p class="description"><?php esc_html_e( 'Max seconds for a video preview. -1 = unlimited (default). Leave blank to not set.', 'astute-seo' ); ?></p>
			</td>
		</tr>
	</table>
	<?php
}

/**
 * Save meta box values when a post is saved.
 *
 * @param int $post_id Post ID being saved.
 */
function astseo_seo_classic_meta_box_save( int $post_id ) {
	// Skip autosaves and post revisions.
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( ! isset( $_POST['astute_seo_classic_nonce'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['astute_seo_classic_nonce'] ) ), 'astute_seo_classic_meta_box' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	update_post_meta(
		$post_id,
		'_astute_seo_title',
		isset( $_POST['astute_seo_title'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_seo_title'] ) )
			: ''
	);

	update_post_meta(
		$post_id,
		'_astute_seo_description',
		isset( $_POST['astute_seo_description'] )
			? sanitize_textarea_field( wp_unslash( $_POST['astute_seo_description'] ) )
			: ''
	);

	update_post_meta(
		$post_id,
		'_astute_seo_canonical',
		isset( $_POST['astute_seo_canonical'] )
			? esc_url_raw( wp_unslash( $_POST['astute_seo_canonical'] ) )
			: ''
	);

	update_post_meta( $post_id, '_astute_seo_robots_noindex', isset( $_POST['astute_seo_noindex'] ) ? '1' : '' );
	update_post_meta( $post_id, '_astute_seo_robots_nofollow', isset( $_POST['astute_seo_nofollow'] ) ? '1' : '' );

	update_post_meta(
		$post_id,
		'_astute_focus_keyword',
		isset( $_POST['astute_focus_keyword'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_focus_keyword'] ) )
			: ''
	);

	// Social Preview overrides.
	update_post_meta(
		$post_id,
		'_astute_og_title',
		isset( $_POST['astute_og_title'] )
			? sanitize_text_field( wp_unslash( $_POST['astute_og_title'] ) )
			: ''
	);

	update_post_meta(
		$post_id,
		'_astute_og_description',
		isset( $_POST['astute_og_description'] )
			? sanitize_textarea_field( wp_unslash( $_POST['astute_og_description'] ) )
			: ''
	);

	$og_image_raw = isset( $_POST['astute_og_image'] ) ? absint( wp_unslash( $_POST['astute_og_image'] ) ) : 0;
	update_post_meta( $post_id, '_astute_og_image', $og_image_raw );

	// Advanced robots.
	update_post_meta( $post_id, '_astute_seo_robots_nosnippet', isset( $_POST['astute_seo_nosnippet'] ) ? '1' : '' );

	$max_snippet_raw = isset( $_POST['astute_max_snippet'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_max_snippet'] ) ) : '';
	update_post_meta(
		$post_id,
		'_astute_seo_robots_max_snippet',
		( '' !== $max_snippet_raw && is_numeric( $max_snippet_raw ) ) ? (string) (int) $max_snippet_raw : ''
	);

	$allowed_image_preview = array( '', 'none', 'standard', 'large' );
	$max_image_preview_raw = isset( $_POST['astute_max_image_preview'] )
		? sanitize_text_field( wp_unslash( $_POST['astute_max_image_preview'] ) )
		: '';
	update_post_meta(
		$post_id,
		'_astute_seo_robots_max_image_preview',
		in_array( $max_image_preview_raw, $allowed_image_preview, true ) ? $max_image_preview_raw : ''
	);

	$max_video_preview_raw = isset( $_POST['astute_max_video_preview'] ) ? sanitize_text_field( wp_unslash( $_POST['astute_max_video_preview'] ) ) : '';
	update_post_meta(
		$post_id,
		'_astute_seo_robots_max_video_preview',
		( '' !== $max_video_preview_raw && is_numeric( $max_video_preview_raw ) ) ? (string) (int) $max_video_preview_raw : ''
	);
}
add_action( 'save_post', 'astseo_seo_classic_meta_box_save' );

/**
 * Enqueue a character-count indicator script on post edit screens.
 *
 * @param string $hook Current admin page hook suffix.
 */
add_action(
	'admin_enqueue_scripts',
	function ( string $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		if ( ! get_option( 'astute_seo_enabled', 0 ) ) {
			return;
		}

		// Localized preview data is embedded via wp_add_inline_script with before position.
		// The JS object is named astuteSerp and is also used by onclick handlers in the HTML.
		$preview_json = wp_json_encode(
			array(
				'postUrl'   => esc_url( (string) get_permalink( get_the_ID() ) ),
				'postTitle' => html_entity_decode( get_the_title( get_the_ID() ), ENT_QUOTES ),
				'siteName'  => get_bloginfo( 'name' ),
				'titleSep'  => get_option( 'astute_seo_title_sep', '|' ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);

		$js = '(function(){
var _cfg=' . $preview_json . ';
var _canvas=null;
function px(text,font){if(!_canvas)_canvas=document.createElement("canvas");var c=_canvas.getContext("2d");c.font=font;return c.measureText(text).width;}
function clr(r,w,x){if(r<=w)return"#00a32a";if(r<=x)return"#dba617";return"#d63638";}
function breadcrumb(url){try{var u=new URL(url),h=u.hostname.replace(/^www\./,""),pts=u.pathname.replace(/^\/|\/$/g,"").split("/").filter(Boolean);return pts.length?h+" › "+pts.join(" › "):h;}catch(e){return url;}}
function hostname(url){try{return new URL(url).hostname.replace(/^www\./,"");}catch(e){return url;}}

window.astuteSerp={
	device:"desktop",
	setDevice:function(d){
		this.device=d;
		document.getElementById("asp-desktop-btn").className=d==="desktop"?"active":"";
		document.getElementById("asp-mobile-btn").className=d==="mobile"?"active":"";
		document.getElementById("asp-card").style.maxWidth=d==="mobile"?"320px":"100%";
	},
	update:function(){
		var titleEl=document.getElementById("astute_seo_title");
		var descEl=document.getElementById("astute_seo_description");
		if(!titleEl||!descEl)return;

		var rawTitle=titleEl.value.trim();
		var rawDesc=descEl.value.trim();
		var dispTitle=rawTitle||((_cfg.postTitle||"")+(_cfg.siteName?" "+_cfg.titleSep+" "+_cfg.siteName:""));
		var dispDesc=rawDesc;
		var url=_cfg.postUrl||"";
		var host=hostname(url);

		// favicon letter
		var fav=document.getElementById("asp-favicon");
		if(fav)fav.textContent=host?host.charAt(0).toUpperCase():"G";
		// host
		var hostEl=document.getElementById("asp-host");
		if(hostEl)hostEl.textContent=host;
		// breadcrumb
		var bcEl=document.getElementById("asp-breadcrumb");
		if(bcEl)bcEl.textContent=breadcrumb(url);

		// title
		var titleNode=document.getElementById("asp-title");
		if(titleNode){
			var t=dispTitle.length>65?dispTitle.slice(0,65)+"…":dispTitle;
			titleNode.textContent=t||"(no SEO title — using post title)";
			titleNode.className="asp-title"+(dispTitle?"":"  asp-empty");
		}
		// desc
		var descNode=document.getElementById("asp-desc");
		if(descNode){
			var d=dispDesc.length>160?dispDesc.slice(0,160)+"…":dispDesc;
			descNode.textContent=d||"(no meta description — add one below)";
			descNode.className="asp-desc"+(dispDesc?"":" asp-empty");
		}

		// title meter
		var tpx=px(dispTitle,"20px arial");
		var tratio=Math.min(tpx/600,1.2);
		var tclr=dispTitle?clr(tratio,0.84,1.0):"#757575";
		var tbar=document.getElementById("asp-title-bar");
		if(tbar){tbar.style.width=Math.min(tratio*100,100)+"%";tbar.style.background=tclr;}
		var tlbl=document.getElementById("asp-title-label");
		if(tlbl){
			var twarn=tpx>600?" — too long":tpx>504?" — getting long":"";
			tlbl.style.color=tclr;
			tlbl.innerHTML="<strong>Title:</strong> "+rawTitle.length+" chars / ~"+Math.round(tpx)+"px"+twarn;
		}
		// also update classic inline counter
		var tc=document.getElementById("astute_seo_title_count");
		if(tc){tc.textContent=rawTitle.length;tc.style.color=tclr;}

		// desc meter
		var dlen=rawDesc.length;
		var dratio=Math.min(dlen/155,1.2);
		var dclr=dlen===0?"#757575":clr(dratio,120/155,1.0);
		var dbar=document.getElementById("asp-desc-bar");
		if(dbar){dbar.style.width=Math.min(dratio*100,100)+"%";dbar.style.background=dclr;}
		var dlbl=document.getElementById("asp-desc-label");
		if(dlbl){
			var dwarn=dlen>155?" — too long":dlen===0?" — add a description":"";
			dlbl.style.color=dclr;
			dlbl.innerHTML="<strong>Description:</strong> "+dlen+" chars"+dwarn;
		}
		var dc=document.getElementById("astute_seo_description_count");
		if(dc){dc.textContent=dlen;dc.style.color=dclr;}
	}
};

document.addEventListener("DOMContentLoaded",function(){
	var titleEl=document.getElementById("astute_seo_title");
	var descEl=document.getElementById("astute_seo_description");
	if(titleEl)titleEl.addEventListener("input",function(){astuteSerp.update();});
	if(descEl)descEl.addEventListener("input",function(){astuteSerp.update();});
	astuteSerp.update();
});
})();';

		wp_add_inline_script( 'jquery', $js );

		// Focus keyword analysis — reads TinyMCE/textarea content and runs checks.
		$focus_cfg = wp_json_encode(
			array(
				'postUrl'   => esc_url( (string) get_permalink( get_the_ID() ) ),
				'postTitle' => html_entity_decode( get_the_title( get_the_ID() ), ENT_QUOTES ),
				'siteUrl'   => esc_url( home_url() ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP
		);

		$focus_js = '(function(){
var _fc=' . $focus_cfg . ';
var CC={good:"#00a32a",warn:"#dba617",bad:"#d63638"};
var CI={good:"✓",warn:"◉",bad:"✗"};
function sh(h){return h.replace(/<[^>]+>/g," ").replace(/&nbsp;/gi," ").replace(/\s+/g," ").trim();}
function kwIn(t,k){if(!k||!t)return false;return t.toLowerCase().indexOf(k.toLowerCase())!==-1;}
function cw(t){return t.trim().split(/\s+/).filter(Boolean).length;}
function density(plain,kw){var w=plain.trim().split(/\s+/).filter(Boolean);if(!w.length)return 0;var kl=kw.trim().split(/\s+/).filter(Boolean).length;var h=plain.toLowerCase().split(kw.toLowerCase()).length-1;return(h*kl/w.length)*100;}
function tagText(html,re){var out=[],r=new RegExp("<("+re+")[^>]*>([\\s\\S]*?)<\\/\\1>","gi"),m;while((m=r.exec(html))!==null)out.push(sh(m[2]));return out;}
function getContent(){if(typeof tinyMCE!=="undefined"&&tinyMCE.get("content")&&!tinyMCE.get("content").isHidden())return tinyMCE.get("content").getContent();var e=document.getElementById("content");return e?e.value:"";}
function runChecks(kw,content,seoTitle,desc,postUrl){
var plain=sh(content),wc=cw(plain),d=density(plain,kw);
var fp="";var fpm=content.match(/<p[^>]*>([\s\S]*?)<\/p>/i);if(fpm)fp=sh(fpm[1]);else fp=plain.slice(0,300);
var sh2=tagText(content,"h[23]");
var siteHost="";try{siteHost=new URL(_fc.siteUrl||"").hostname;}catch(e){}
var il=0,el2=0;var lr=/href="([^"#][^"]*)"/gi,lm;
while((lm=lr.exec(content))!==null){var h=lm[1];if(/^(mailto:|tel:|javascript:)/i.test(h))continue;if(h.charAt(0)==="/"||( siteHost&&h.indexOf(siteHost)!==-1))il++;else if(/^https?:\\/\\//i.test(h))el2++;}
var altKw=false;var ar=/alt="([^"]*)"/gi,am;while((am=ar.exec(content))!==null){if(kwIn(am[1],kw)){altKw=true;break;}}
var rt=seoTitle||(_fc.postTitle||"");
var di=d===0?"Keyword not found in content.":d<0.5?d.toFixed(1)+"% — too low.":d>2.5?d.toFixed(1)+"% — too high.":d.toFixed(1)+"% — ideal.";
var ds=d<0.5?(d===0?"bad":"warn"):d>2.5?"warn":"good";
var ls=wc>=300?"good":wc>=150?"warn":"bad";
return [
["Keyword in SEO title",kwIn(rt,kw)?"good":"bad",kwIn(rt,kw)?"":"Add the keyword to your SEO title."],
["Keyword in meta description",!desc?"warn":kwIn(desc,kw)?"good":"bad",!desc?"No description set.":kwIn(desc,kw)?"":"Include the keyword in your meta description."],
["Keyword in URL",kwIn(postUrl,kw)?"good":"warn",kwIn(postUrl,kw)?"":"Consider adding the keyword to the post slug."],
["Keyword in introduction",kwIn(fp,kw)?"good":"bad",kwIn(fp,kw)?"":"Use the keyword in your opening paragraph."],
["Keyword in subheadings",sh2.some(function(h){return kwIn(h,kw);})?"good":"warn",sh2.some(function(h){return kwIn(h,kw);})?"":(sh2.length?"Include the keyword in an H2 or H3.":"Add H2/H3 subheadings with the keyword.")],
["Keyword density",ds,di],
["Content length",ls,wc+" words."+(wc<300?" Aim for at least 300.":"")],
["Internal links",il>0?"good":"warn",il>0?il+" internal link(s).":"Add at least one internal link."],
["Outbound links",el2>0?"good":"warn",el2>0?el2+" outbound link(s).":"Consider linking to a relevant external source."],
["Keyword in image alt",altKw?"good":"warn",altKw?"":"Add the keyword to at least one image alt attribute."],
];}
function score(checks){var p=0;checks.forEach(function(c){if(c[1]==="good")p+=2;else if(c[1]==="warn")p+=1;});return Math.round((p/(checks.length*2))*100);}
function update(){
var kwEl=document.getElementById("astute_focus_keyword");if(!kwEl)return;
var kw=kwEl.value.trim();
var sw=document.getElementById("astute-focus-score");
var cw2=document.getElementById("astute-focus-checks");
if(!sw||!cw2)return;
if(!kw){sw.style.display="none";cw2.innerHTML="";return;}
var content=getContent();
var seoTitle=(document.getElementById("astute_seo_title")||{value:""}).value;
var desc=(document.getElementById("astute_seo_description")||{value:""}).value;
var checks=runChecks(kw,content,seoTitle,desc,_fc.postUrl||"");
var s=score(checks);
var sc=s>=70?"#00a32a":s>=40?"#dba617":"#d63638";
var sl=s>=70?"Good":s>=40?"Needs Work":"Poor";
sw.style.display="block";sw.style.borderLeftColor=sc;
document.getElementById("astute-score-label").textContent="SEO Score: "+sl;
var pct=document.getElementById("astute-score-pct");pct.style.color=sc;pct.textContent=s+"%";
var bar=document.getElementById("astute-score-bar");bar.style.width=s+"%";bar.style.background=sc;
var html="";
checks.forEach(function(c){
var col=CC[c[1]]||"#757575";var ico=CI[c[1]]||"?";
html+="<div style=\"display:flex;align-items:flex-start;gap:8px;padding:6px 0;border-bottom:1px solid #f0f0f0;\">";
html+="<span style=\"color:"+col+";font-weight:700;font-size:13px;line-height:1.4;flex-shrink:0;width:14px;text-align:center;\">"+ico+"<\/span>";
html+="<div style=\"flex:1;\"><span style=\"font-size:12px;color:#1e1e1e;line-height:1.4;\">"+c[0]+"<\/span>";
if(c[2])html+="<div style=\"font-size:11px;color:#757575;margin-top:2px;\">"+c[2]+"<\/div>";
html+="<\/div><\/div>";});
cw2.innerHTML=html;}
document.addEventListener("DOMContentLoaded",function(){
var kwEl=document.getElementById("astute_focus_keyword");
if(kwEl){kwEl.addEventListener("input",update);if(kwEl.value.trim())update();}
document.addEventListener("input",function(e){if(e.target&&(e.target.id==="content"||e.target.classList.contains("wp-editor-area")))update();});
if(typeof jQuery!=="undefined"){jQuery(document).on("tinymce-editor-init",function(e,ed){ed.on("keyup change",function(){setTimeout(update,300);});});}
});
})();';

		wp_add_inline_script( 'jquery', $focus_js );

		// OG image media uploader.
		wp_enqueue_media();

		$og_js = '(function(){
document.addEventListener("DOMContentLoaded",function(){
var btn=document.getElementById("astute-og-image-btn");
var rem=document.getElementById("astute-og-remove");
var hidden=document.getElementById("astute_og_image");
var preview=document.getElementById("astute-og-preview");
var frame;
if(!btn)return;
btn.addEventListener("click",function(e){
e.preventDefault();
if(frame){frame.open();return;}
frame=wp.media({title:"Select Social Preview Image",button:{text:"Use this image"},multiple:false,library:{type:"image"}});
frame.on("select",function(){
var a=frame.state().get("selection").first().toJSON();
hidden.value=a.id;
var src=a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url;
preview.src=src;preview.style.display="block";
if(rem)rem.style.display="";
});
frame.open();
});
if(rem){rem.addEventListener("click",function(e){
e.preventDefault();
hidden.value="0";
preview.src="";preview.style.display="none";
rem.style.display="none";
});}
});
})();';

		wp_add_inline_script( 'jquery', $og_js );
	}
);
