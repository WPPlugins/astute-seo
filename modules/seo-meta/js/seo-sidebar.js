/* global wp, astuteSEOMeta */
var registerPlugin  = wp.plugins.registerPlugin;
var PluginSidebar   = wp.editPost.PluginSidebar;
var el              = wp.element.createElement;
var useState        = wp.element.useState;
var withSelect      = wp.data.withSelect;
var withDispatch    = wp.data.withDispatch;
var _               = wp.components;
var TextControl     = _.TextControl;
var TextareaControl = _.TextareaControl;
var ToggleControl   = _.ToggleControl;
var SelectControl   = _.SelectControl;
var PanelBody       = _.PanelBody;

// ── Pixel-width measurement ───────────────────────────────────────────────────

var _measureCanvas = null;

/**
 * Measure rendered text width in pixels using an off-screen canvas.
 *
 * @param {string} text     Text to measure.
 * @param {string} fontSpec CSS font shorthand (e.g. "20px arial").
 * @return {number} Width in pixels.
 */
function measureTextPx( text, fontSpec ) {
	if ( ! _measureCanvas ) {
		_measureCanvas = document.createElement( 'canvas' );
	}
	var ctx = _measureCanvas.getContext( '2d' );
	ctx.font = fontSpec;
	return ctx.measureText( text ).width;
}

// Google renders titles at ~20px Arial. Max visible width ≈ 600px.
var TITLE_MAX_PX   = 600;
var TITLE_FONT     = '20px arial';
// Descriptions: Google truncates around 155 chars (varies by device).
var DESC_IDEAL     = 120;
var DESC_MAX       = 155;

/**
 * Return a progress-bar colour based on a 0–1 ratio and two thresholds.
 *
 * @param {number} ratio  Current value / max value.
 * @param {number} warnAt Ratio at which to switch to yellow.
 * @param {number} redAt  Ratio at which to switch to red.
 * @return {string} CSS colour.
 */
function barColour( ratio, warnAt, redAt ) {
	if ( ratio <= warnAt ) return '#00a32a';
	if ( ratio <= redAt )  return '#dba617';
	return '#d63638';
}

// ── URL utilities ─────────────────────────────────────────────────────────────

/**
 * Extract just the hostname from a full URL string.
 *
 * @param {string} url Full URL.
 * @return {string}
 */
function hostname( url ) {
	try {
		return new URL( url ).hostname.replace( /^www\./, '' );
	} catch ( e ) {
		return url;
	}
}

/**
 * Build a breadcrumb-style URL label (domain › slug).
 *
 * @param {string} url Full URL.
 * @return {string}
 */
function breadcrumb( url ) {
	try {
		var u     = new URL( url );
		var host  = u.hostname.replace( /^www\./, '' );
		var parts = u.pathname.replace( /^\/|\/$/g, '' ).split( '/' ).filter( Boolean );
		if ( ! parts.length ) return host;
		return host + ' › ' + parts.join( ' › ' );
	} catch ( e ) {
		return url;
	}
}

// ── SEO content-analysis helpers ──────────────────────────────────────────────

/** Strip all HTML tags and collapse whitespace to plain text. */
function stripHtml( html ) {
	return html.replace( /<[^>]+>/g, ' ' ).replace( /&nbsp;/gi, ' ' ).replace( /\s+/g, ' ' ).trim();
}

/** Count space-separated words in plain text. */
function countWords( text ) {
	return text.trim().split( /\s+/ ).filter( Boolean ).length;
}

/** Case-insensitive substring check. */
function kwIn( text, kw ) {
	if ( ! kw || ! text ) return false;
	return text.toLowerCase().indexOf( kw.toLowerCase() ) !== -1;
}

/** Keyword density as a percentage of total words. */
function kwDensity( plain, kw ) {
	var words = plain.trim().split( /\s+/ ).filter( Boolean );
	if ( ! words.length || ! kw ) return 0;
	var kwLen = kw.trim().split( /\s+/ ).filter( Boolean ).length;
	var hits  = plain.toLowerCase().split( kw.toLowerCase() ).length - 1;
	return ( hits * kwLen / words.length ) * 100;
}

/**
 * Extract inner text of every element matching a tag pattern.
 *
 * @param {string} html  Raw HTML string.
 * @param {string} tagRe Regex alternation e.g. "h[23]".
 * @return {string[]}
 */
function extractTagText( html, tagRe ) {
	var out = [];
	var re  = new RegExp( '<(' + tagRe + ')[^>]*>([\\s\\S]*?)<\\/\\1>', 'gi' );
	var m;
	while ( ( m = re.exec( html ) ) !== null ) {
		out.push( stripHtml( m[2] ) );
	}
	return out;
}

/**
 * Run all focus-keyword SEO checks against current post data.
 *
 * @param {string} kw            Focus keyword.
 * @param {string} content       Raw post HTML content.
 * @param {string} resolvedTitle Title shown in search (SEO title or post title + site).
 * @param {string} description   Meta description value.
 * @param {string} postUrl       Post permalink.
 * @param {string} siteUrl       Site home URL.
 * @return {Array} Check objects { id, label, status, info }.
 */
function runFocusChecks( kw, content, resolvedTitle, description, postUrl, siteUrl ) {
	var plain     = stripHtml( content );
	var wordCount = countWords( plain );
	var density   = kwDensity( plain, kw );

	var firstParaMatch = content.match( /<p[^>]*>([\s\S]*?)<\/p>/i );
	var firstPara      = firstParaMatch ? stripHtml( firstParaMatch[1] ) : plain.slice( 0, 300 );

	var subheadings = extractTagText( content, 'h[23]' );

	var siteHost = '';
	try { siteHost = new URL( siteUrl ).hostname; } catch ( e ) {}
	var intLinks = 0;
	var extLinks = 0;
	var linkRe   = /href="([^"#][^"]*)"/gi;
	var lm;
	while ( ( lm = linkRe.exec( content ) ) !== null ) {
		var href = lm[1];
		if ( /^(mailto:|tel:|javascript:)/i.test( href ) ) continue;
		if ( href.charAt( 0 ) === '/' || ( siteHost && href.indexOf( siteHost ) !== -1 ) ) {
			intLinks++;
		} else if ( /^https?:\/\//i.test( href ) ) {
			extLinks++;
		}
	}

	var altHasKw = false;
	var altRe    = /alt="([^"]*)"/gi;
	var am;
	while ( ( am = altRe.exec( content ) ) !== null ) {
		if ( kwIn( am[1], kw ) ) { altHasKw = true; break; }
	}

	function g( label, info ) { return { status: 'good', label: label, info: info || '' }; }
	function w( label, info ) { return { status: 'warn', label: label, info: info || '' }; }
	function b( label, info ) { return { status: 'bad',  label: label, info: info || '' }; }

	var densityInfo = density === 0 ? 'Keyword not found in content.' :
		density < 0.5 ? density.toFixed( 1 ) + '% — too low. Aim for 0.5–2.5%.' :
		density > 2.5 ? density.toFixed( 1 ) + '% — too high. Avoid keyword stuffing.' :
		density.toFixed( 1 ) + '% — ideal.';

	var densityStatus = density < 0.5 ? ( density === 0 ? 'bad' : 'warn' ) :
		density > 2.5 ? 'warn' : 'good';

	var lengthStatus = wordCount >= 300 ? 'good' : wordCount >= 150 ? 'warn' : 'bad';
	var lengthInfo   = wordCount + ' words.' + ( wordCount < 300 ? ' Aim for at least 300.' : '' );

	var checks = [
		kwIn( resolvedTitle, kw )
			? g( 'Keyword in SEO title' )
			: b( 'Keyword in SEO title', 'Add the keyword to your SEO title.' ),

		! description
			? w( 'Keyword in meta description', 'No description set. Add one containing the keyword.' )
			: kwIn( description, kw )
				? g( 'Keyword in meta description' )
				: b( 'Keyword in meta description', 'Include the keyword in your meta description.' ),

		// Slugs use hyphens, so a keyword of several words is looked for that way too.
		kwIn( postUrl, kw ) || kwIn( postUrl, kw.trim().replace( /\s+/g, '-' ) )
			? g( 'Keyword in URL' )
			: w( 'Keyword in URL', 'Consider adding the keyword to the post slug.' ),

		kwIn( firstPara, kw )
			? g( 'Keyword in introduction' )
			: b( 'Keyword in introduction', 'Use the keyword in your opening paragraph.' ),

		subheadings.some( function( h ) { return kwIn( h, kw ); } )
			? g( 'Keyword in subheadings' )
			: w( 'Keyword in subheadings',
				subheadings.length
					? 'Include the keyword in at least one H2 or H3.'
					: 'Add subheadings (H2/H3) with the keyword.' ),

		{ status: densityStatus, label: 'Keyword density', info: densityInfo },

		{ status: lengthStatus, label: 'Content length', info: lengthInfo },

		intLinks > 0
			? g( 'Internal links', intLinks + ' internal link' + ( intLinks > 1 ? 's' : '' ) + '.' )
			: w( 'Internal links', 'Add at least one link to another page on your site.' ),

		extLinks > 0
			? g( 'Outbound links', extLinks + ' outbound link' + ( extLinks > 1 ? 's' : '' ) + '.' )
			: w( 'Outbound links', 'Consider linking to a relevant external source.' ),

		altHasKw
			? g( 'Keyword in image alt' )
			: w( 'Keyword in image alt', 'Add the keyword to at least one image alt attribute.' ),
	];

	var ids = [ 'title', 'desc', 'url', 'intro', 'headings', 'density', 'length', 'intlinks', 'extlinks', 'imgalt' ];
	checks.forEach( function( c, i ) { c.id = ids[i]; } );
	return checks;
}

/**
 * Compute 0–100 score from a checks array.
 * good=2pts, warn=1pt, bad=0pt.
 *
 * @param {Array} checks
 * @return {number|null}
 */
function computeScore( checks ) {
	if ( ! checks.length ) return null;
	var pts = 0;
	checks.forEach( function( c ) {
		if ( c.status === 'good' ) pts += 2;
		else if ( c.status === 'warn' ) pts += 1;
	} );
	return Math.round( ( pts / ( checks.length * 2 ) ) * 100 );
}

// ── SERP preview component ────────────────────────────────────────────────────

/**
 * Renders a Google-style search result snippet.
 *
 * @param {Object}  props
 * @param {string}  props.title       Resolved SEO title.
 * @param {string}  props.description Resolved meta description.
 * @param {string}  props.url         Post permalink.
 * @param {boolean} props.isMobile    When true, show mobile-width preview.
 */
var SerpPreview = function( props ) {
	var title       = props.title;
	var description = props.description;
	var url         = props.url;
	var isMobile    = props.isMobile;

	var titlePx     = measureTextPx( title, TITLE_FONT );
	var titleRatio  = Math.min( titlePx / TITLE_MAX_PX, 1.2 );
	var titleColour = barColour( titleRatio, 0.84, 1.0 );
	var titleLabel  = title.length + ' chars / ~' + Math.round( titlePx ) + 'px';
	var titleWarn   = titlePx > TITLE_MAX_PX ? ' — too long' : ( titlePx > TITLE_MAX_PX * 0.84 ? ' — getting long' : '' );

	var descLen    = description.length;
	var descRatio  = Math.min( descLen / DESC_MAX, 1.2 );
	var descColour = descLen === 0 ? '#757575' : barColour( descRatio, DESC_IDEAL / DESC_MAX, 1.0 );
	var descLabel  = descLen + ' chars';
	var descWarn   = descLen > DESC_MAX ? ' — too long' : ( descLen > DESC_IDEAL ? '' : ( descLen === 0 ? ' — add a description' : '' ) );

	var dispTitle = title.length > 65 ? title.slice( 0, 65 ) + '…' : title;
	var dispDesc  = description.length > 160 ? description.slice( 0, 160 ) + '…' : description;
	var dispUrl   = breadcrumb( url );
	var host      = hostname( url );

	var previewWidth = isMobile ? '320px' : '100%';

	function progressBar( ratio, colour ) {
		return el( 'div', {
			style: { height: '3px', background: '#e0e0e0', borderRadius: '2px', marginTop: '6px', overflow: 'hidden' },
		},
			el( 'div', {
				style: {
					height: '100%', width: Math.min( ratio * 100, 100 ) + '%',
					background: colour, borderRadius: '2px',
					transition: 'width 0.15s ease, background 0.15s ease',
				},
			} )
		);
	}

	return el( 'div', { style: { fontFamily: 'sans-serif' } },
		el( 'div', {
			style: {
				maxWidth: previewWidth, padding: '12px 14px', background: '#fff',
				border: '1px solid #dfe1e5', borderRadius: '8px',
				transition: 'max-width 0.2s ease', overflow: 'hidden',
			},
		},
			el( 'div', { style: { display: 'flex', alignItems: 'center', marginBottom: '4px', gap: '8px' } },
				el( 'div', {
					style: {
						width: '18px', height: '18px', borderRadius: '50%', background: '#e8eaed',
						display: 'flex', alignItems: 'center', justifyContent: 'center',
						fontSize: '10px', color: '#5f6368', flexShrink: 0,
					},
				}, host ? host.charAt( 0 ).toUpperCase() : 'G' ),
				el( 'div', null,
					el( 'div', { style: { fontSize: '12px', color: '#202124', lineHeight: '1.2' } }, host || 'example.com' ),
					el( 'div', { style: { fontSize: '11px', color: '#4d5156', lineHeight: '1.2', wordBreak: 'break-all' } }, dispUrl )
				)
			),
			el( 'div', {
				style: {
					fontSize: '19px', lineHeight: '1.3', color: dispTitle ? '#1558d6' : '#aaa',
					marginBottom: '2px', overflow: 'hidden', textOverflow: 'ellipsis',
					whiteSpace: 'nowrap', fontWeight: '400',
				},
			}, dispTitle || '(no SEO title — using post title)' ),
			el( 'div', {
				style: {
					fontSize: '13px', color: dispDesc ? '#4d5156' : '#aaa', lineHeight: '1.57',
					display: '-webkit-box', WebkitLineClamp: '3',
					WebkitBoxOrient: 'vertical', overflow: 'hidden',
				},
			}, dispDesc || '(no meta description set — add one below)' )
		),
		progressBar( titleRatio, titleColour ),
		el( 'p', { style: { fontSize: '11px', color: titleColour, margin: '3px 0 10px', lineHeight: '1.3' } },
			el( 'strong', null, 'Title: ' ), titleLabel + titleWarn
		),
		progressBar( descRatio, descColour ),
		el( 'p', { style: { fontSize: '11px', color: descColour, margin: '3px 0 0', lineHeight: '1.3' } },
			el( 'strong', null, 'Description: ' ), descLabel + descWarn
		)
	);
};

// ── Focus keyword components ──────────────────────────────────────────────────

var CHECK_COLORS = { good: '#00a32a', warn: '#dba617', bad: '#d63638' };
var CHECK_ICONS  = { good: '✓', warn: '◉', bad: '✗' };

/**
 * Single check row in the focus keyword checklist.
 */
var CheckRow = function( props ) {
	var c     = props.check;
	var color = CHECK_COLORS[ c.status ] || '#757575';
	var icon  = CHECK_ICONS[ c.status ]  || '?';
	return el( 'div', {
		style: {
			display: 'flex', alignItems: 'flex-start', gap: '8px',
			padding: '6px 0', borderBottom: '1px solid #f0f0f0',
		},
	},
		el( 'span', {
			style: {
				color: color, fontWeight: '700', fontSize: '13px',
				lineHeight: '1.4', flexShrink: 0, width: '14px', textAlign: 'center',
			},
		}, icon ),
		el( 'div', { style: { flex: 1 } },
			el( 'span', { style: { fontSize: '12px', color: '#1e1e1e', lineHeight: '1.4' } }, c.label ),
			c.info
				? el( 'div', { style: { fontSize: '11px', color: '#757575', marginTop: '2px' } }, c.info )
				: null
		)
	);
};

/**
 * Focus keyword input + real-time SEO checklist panel for the Gutenberg sidebar.
 */
var FocusKeywordPanel = function( props ) {
	var kw          = props.focusKeyword;
	var content     = props.content;
	var resolvedTitle = props.resolvedTitle;
	var description = props.seoDescription;
	var postUrl     = props.postUrl;
	var update      = props.updateMeta;

	var siteUrl = ( astuteSEOMeta && astuteSEOMeta.siteUrl ) ? astuteSEOMeta.siteUrl : '';

	var kwTrimmed = kw.trim();
	var checks    = kwTrimmed ? runFocusChecks( kwTrimmed, content, resolvedTitle, description, postUrl, siteUrl ) : [];
	var score     = computeScore( checks );

	var scoreColor = score === null ? '#757575' : score >= 70 ? '#00a32a' : score >= 40 ? '#dba617' : '#d63638';
	var scoreLabel = score === null ? '' : score >= 70 ? 'Good' : score >= 40 ? 'Needs Work' : 'Poor';

	return el( PanelBody, { title: 'Focus Keyword', initialOpen: true },

		el( TextControl, {
			label:       'Target Keyword / Phrase',
			value:       kw,
			placeholder: 'e.g. best running shoes',
			onChange:    function( val ) { update( '_astute_focus_keyword', val ); },
		} ),

		! kwTrimmed
			? el( 'p', { style: { fontSize: '12px', color: '#757575', margin: '4px 0 0' } },
				'Enter a focus keyword to see your content analysis.'
			)
			: el( 'div', { style: { marginTop: '4px' } },

				// Score badge.
				score !== null && el( 'div', {
					style: {
						marginBottom: '12px', padding: '8px 10px',
						background: '#f9f9f9', borderRadius: '4px',
						borderLeft: '3px solid ' + scoreColor,
					},
				},
					el( 'div', { style: { display: 'flex', justifyContent: 'space-between', marginBottom: '6px' } },
						el( 'span', { style: { fontSize: '12px', fontWeight: '600', color: '#1e1e1e' } }, 'SEO Score: ' + scoreLabel ),
						el( 'span', { style: { fontSize: '12px', fontWeight: '700', color: scoreColor } }, score + '%' )
					),
					el( 'div', { style: { height: '4px', background: '#e0e0e0', borderRadius: '2px', overflow: 'hidden' } },
						el( 'div', { style: {
							height: '100%', width: score + '%',
							background: scoreColor, borderRadius: '2px',
							transition: 'width 0.3s ease',
						} } )
					)
				),

				// Checklist.
				el( 'div', null,
					checks.map( function( c ) { return el( CheckRow, { key: c.id, check: c } ); } )
				)
			)
	);
};

// ── Social Preview panel ──────────────────────────────────────────────────────

/**
 * OG image picker — opens wp.media and stores the attachment ID in post meta.
 */
var OgImagePicker = function( props ) {
	var ogImageId  = props.ogImageId;
	var ogImageUrl = props.ogImageUrl;
	var update     = props.updateMeta;
	var frame;

	function openMedia() {
		if ( frame ) { frame.open(); return; }
		frame = wp.media( {
			title:    'Select Social Preview Image',
			button:   { text: 'Use this image' },
			multiple: false,
			library:  { type: 'image' },
		} );
		frame.on( 'select', function() {
			var att = frame.state().get( 'selection' ).first().toJSON();
			update( '_astute_og_image', att.id );
		} );
		frame.open();
	}

	return el( 'div', { style: { marginBottom: '12px' } },
		ogImageUrl
			? el( 'img', {
				src:   ogImageUrl,
				alt:   '',
				style: { display: 'block', maxWidth: '100%', height: 'auto', borderRadius: '4px', border: '1px solid #ddd', marginBottom: '8px' },
			} )
			: null,
		el( 'div', { style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } },
			el( 'button', {
				type:    'button',
				className: 'button',
				onClick: openMedia,
			}, ogImageUrl ? 'Change Image' : 'Choose Image' ),
			ogImageUrl
				? el( 'button', {
					type:    'button',
					className: 'button',
					onClick: function() { update( '_astute_og_image', 0 ); },
				}, 'Remove' )
				: null
		),
		el( 'p', { style: { fontSize: '11px', color: '#757575', marginTop: '6px' } },
			'Recommended: 1200×630 px. Leave blank to use the featured image.'
		)
	);
};

/**
 * Social preview override panel (OG/Twitter title, description, image).
 */
var SocialPreviewPanel = function( props ) {
	var ogTitle    = props.ogTitle;
	var ogDesc     = props.ogDescription;
	var ogImageId  = props.ogImageId;
	var ogImageUrl = props.ogImageUrl;
	var update     = props.updateMeta;

	return el( PanelBody, { title: 'Social Preview Override', initialOpen: false },
		el( 'p', { style: { fontSize: '12px', color: '#757575', marginTop: 0 } },
			'Override what appears when shared on Facebook, X, LinkedIn. Leave blank to fall back to the SEO title/description/featured image.'
		),
		el( TextControl, {
			label:       'Social Title',
			value:       ogTitle,
			placeholder: 'Leave blank to use the SEO title',
			onChange:    function( val ) { update( '_astute_og_title', val ); },
		} ),
		el( TextareaControl, {
			label:       'Social Description',
			value:       ogDesc,
			rows:        2,
			placeholder: 'Leave blank to use the meta description',
			onChange:    function( val ) { update( '_astute_og_description', val ); },
		} ),
		el( 'p', { style: { fontWeight: '600', fontSize: '12px', marginBottom: '4px' } }, 'Social Image' ),
		el( OgImagePicker, {
			ogImageId:  ogImageId,
			ogImageUrl: ogImageUrl,
			updateMeta: update,
		} )
	);
};

// ── Advanced Robots panel ─────────────────────────────────────────────────────

/**
 * Advanced robots directives panel (nosnippet, max-snippet, max-image-preview, max-video-preview).
 */
var AdvancedRobotsPanel = function( props ) {
	var nosnippet        = props.nosnippet;
	var maxSnippet       = props.maxSnippet;
	var maxImagePreview  = props.maxImagePreview;
	var maxVideoPreview  = props.maxVideoPreview;
	var update           = props.updateMeta;

	var imagePreviewOptions = [
		{ label: '— not set (default) —', value: '' },
		{ label: 'none — no preview image', value: 'none' },
		{ label: 'standard — small thumbnail', value: 'standard' },
		{ label: 'large — large image (Google default)', value: 'large' },
	];

	return el( PanelBody, { title: 'Advanced Robots', initialOpen: false },
		el( ToggleControl, {
			label:    'nosnippet',
			help:     'Prevent Google from showing a text snippet for this page.',
			checked:  nosnippet,
			onChange: function( val ) { update( '_astute_seo_robots_nosnippet', val ); },
		} ),
		el( TextControl, {
			label:   'max-snippet',
			value:   maxSnippet,
			type:    'number',
			help:    'Max snippet characters. -1 = unlimited. Leave blank to not set.',
			onChange: function( val ) { update( '_astute_seo_robots_max_snippet', val ); },
		} ),
		el( SelectControl, {
			label:    'max-image-preview',
			value:    maxImagePreview,
			options:  imagePreviewOptions,
			onChange: function( val ) { update( '_astute_seo_robots_max_image_preview', val ); },
		} ),
		el( TextControl, {
			label:   'max-video-preview',
			value:   maxVideoPreview,
			type:    'number',
			help:    'Max preview seconds. -1 = unlimited. Leave blank to not set.',
			onChange: function( val ) { update( '_astute_seo_robots_max_video_preview', val ); },
		} )
	);
};

// ── Full sidebar component ────────────────────────────────────────────────────

/**
 * SEO sidebar with focus keyword, SERP preview, fields, and robots settings.
 */
var SeoMetaFields = function( props ) {
	var title           = props.seoTitle;
	var description     = props.seoDescription;
	var canonical       = props.seoCanonical;
	var noindex         = props.seoNoindex;
	var nofollow        = props.seoNofollow;
	var postTitle       = props.postTitle;
	var postUrl         = props.postUrl;
	var focusKeyword    = props.focusKeyword;
	var content         = props.content;
	var update          = props.updateMeta;
	var ogTitle         = props.ogTitle;
	var ogDescription   = props.ogDescription;
	var ogImageId       = props.ogImageId;
	var ogImageUrl      = props.ogImageUrl;
	var nosnippet       = props.nosnippet;
	var maxSnippet      = props.maxSnippet;
	var maxImagePreview = props.maxImagePreview;
	var maxVideoPreview = props.maxVideoPreview;

	var siteName = astuteSEOMeta.siteName || '';
	var titleSep = astuteSEOMeta.titleSep || '|';

	var previewTitle = title || ( postTitle + ( siteName ? ' ' + titleSep + ' ' + siteName : '' ) );
	var previewDesc  = description;
	var previewUrl   = postUrl || astuteSEOMeta.siteUrl || '';

	var isMobileState = useState( false );
	var isMobile      = isMobileState[0];
	var setMobile     = isMobileState[1];

	function deviceBtnStyle( active ) {
		return {
			padding:      '3px 10px',
			fontSize:     '11px',
			border:       '1px solid ' + ( active ? '#1558d6' : '#c9cdd0' ),
			borderRadius: '3px',
			background:   active ? '#1558d6' : '#fff',
			color:        active ? '#fff' : '#3c4043',
			cursor:       'pointer',
			fontWeight:   active ? '600' : '400',
		};
	}

	return el( 'div', null,

		// ── Focus Keyword panel ───────────────────────────────────────────────
		el( FocusKeywordPanel, {
			focusKeyword:  focusKeyword,
			content:       content,
			resolvedTitle: previewTitle,
			seoDescription: description,
			postUrl:       previewUrl,
			updateMeta:    update,
		} ),

		// ── SERP Preview panel ────────────────────────────────────────────────
		el( PanelBody, { title: 'Search Preview', initialOpen: true },
			el( 'div', { style: { display: 'flex', gap: '4px', marginBottom: '10px' } },
				el( 'button', {
					type:    'button',
					style:   deviceBtnStyle( ! isMobile ),
					onClick: function() { setMobile( false ); },
				}, '🖥 Desktop' ),
				el( 'button', {
					type:    'button',
					style:   deviceBtnStyle( isMobile ),
					onClick: function() { setMobile( true ); },
				}, '📱 Mobile' )
			),
			el( SerpPreview, {
				title:       previewTitle,
				description: previewDesc,
				url:         previewUrl,
				isMobile:    isMobile,
			} )
		),

		// ── SEO Fields panel ──────────────────────────────────────────────────
		el( PanelBody, { title: 'SEO Fields', initialOpen: true },
			el( TextControl, {
				label:       'SEO Title',
				value:       title,
				placeholder: postTitle + ( siteName ? ' ' + titleSep + ' ' + siteName : '' ),
				onChange:    function( val ) { update( '_astute_seo_title', val ); },
			} ),
			el( TextareaControl, {
				label:    'Meta Description',
				value:    description,
				rows:     3,
				onChange: function( val ) { update( '_astute_seo_description', val ); },
			} ),
			el( TextControl, {
				label:       'Canonical URL',
				value:       canonical,
				placeholder: 'Leave empty to use the default permalink',
				type:        'url',
				onChange:    function( val ) { update( '_astute_seo_canonical', val ); },
			} )
		),

		// ── Robots panel ──────────────────────────────────────────────────────
		el( PanelBody, { title: 'Robots', initialOpen: false },
			el( ToggleControl, {
				label:    'Noindex',
				help:     'Prevent search engines from indexing this page.',
				checked:  noindex,
				onChange: function( val ) { update( '_astute_seo_robots_noindex', val ); },
			} ),
			el( ToggleControl, {
				label:    'Nofollow',
				help:     'Ask search engines not to follow links on this page.',
				checked:  nofollow,
				onChange: function( val ) { update( '_astute_seo_robots_nofollow', val ); },
			} )
		),

		// ── Social Preview panel ──────────────────────────────────────────────
		el( SocialPreviewPanel, {
			ogTitle:       ogTitle,
			ogDescription: ogDescription,
			ogImageId:     ogImageId,
			ogImageUrl:    ogImageUrl,
			updateMeta:    update,
		} ),

		// ── Advanced Robots panel ─────────────────────────────────────────────
		el( AdvancedRobotsPanel, {
			nosnippet:       nosnippet,
			maxSnippet:      maxSnippet,
			maxImagePreview: maxImagePreview,
			maxVideoPreview: maxVideoPreview,
			updateMeta:      update,
		} )
	);
};

// ── Store connection ──────────────────────────────────────────────────────────

var ConnectedSeoFields = withSelect( function( select ) {
	var editorSelect = select( 'core/editor' );
	var coreSelect   = select( 'core' );
	var meta         = editorSelect.getEditedPostAttribute( 'meta' ) || {};
	var postLink     = editorSelect.getPermalink();
	var ogImageId    = parseInt( meta['_astute_og_image'] || 0, 10 );
	var ogImageUrl   = '';
	if ( ogImageId > 0 ) {
		var mediaObj = coreSelect.getMedia( ogImageId );
		if ( mediaObj ) {
			ogImageUrl = ( mediaObj.media_details && mediaObj.media_details.sizes && mediaObj.media_details.sizes.medium )
				? mediaObj.media_details.sizes.medium.source_url
				: mediaObj.source_url || '';
		}
	}
	return {
		seoTitle:        meta['_astute_seo_title']                       || '',
		seoDescription:  meta['_astute_seo_description']                 || '',
		seoCanonical:    meta['_astute_seo_canonical']                   || '',
		seoNoindex:      !! meta['_astute_seo_robots_noindex'],
		seoNofollow:     !! meta['_astute_seo_robots_nofollow'],
		focusKeyword:    meta['_astute_focus_keyword']                   || '',
		postTitle:       editorSelect.getEditedPostAttribute( 'title' ) || '',
		// getPermalink() returns the address as a string; postLink[0] was its first letter.
		postUrl:         typeof postLink === 'string' ? postLink : '',
		content:         editorSelect.getEditedPostContent()             || '',
		ogTitle:         meta['_astute_og_title']                        || '',
		ogDescription:   meta['_astute_og_description']                  || '',
		ogImageId:       ogImageId,
		ogImageUrl:      ogImageUrl,
		nosnippet:       !! meta['_astute_seo_robots_nosnippet'],
		maxSnippet:      meta['_astute_seo_robots_max_snippet']          || '',
		maxImagePreview: meta['_astute_seo_robots_max_image_preview']    || '',
		maxVideoPreview: meta['_astute_seo_robots_max_video_preview']    || '',
	};
} )( withDispatch( function( dispatch ) {
	return {
		updateMeta: function( key, value ) {
			var patch  = {};
			patch[key] = value;
			dispatch( 'core/editor' ).editPost( { meta: patch } );
		},
	};
} )( SeoMetaFields ) );

// ── Plugin registration ───────────────────────────────────────────────────────

registerPlugin( 'astute-seo-sidebar', {
	render: function() {
		return el(
			PluginSidebar,
			{
				name:  'astute-seo-sidebar',
				title: 'SEO Settings',
				icon:  'search',
			},
			el( ConnectedSeoFields )
		);
	},
} );
