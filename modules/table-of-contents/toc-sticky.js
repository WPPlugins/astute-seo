/**
 * Sticky TOC widget: pins the sidebar widget that holds the Table of Contents
 * near the top of the screen while the article scrolls, and highlights the
 * section being read. Wide screens only; on narrow ones the sidebar sits below
 * the article and the TOC stays an ordinary list.
 */
( function () {
	'use strict';

	var wrap = document.querySelector( '.astute-toc-sticky' );
	if ( ! wrap ) {
		return;
	}
	var wide = window.matchMedia( '(min-width: 992px)' );

	// The widget box the theme wrapped around the TOC is what sticks.
	var widget = wrap.parentElement;

	function offsetTop() {
		var bar = document.getElementById( 'wpadminbar' );
		return 20 + ( bar ? bar.offsetHeight : 0 );
	}

	// A sticky element only travels inside its own parent, so every box from
	// the widget up to the sidebar column must be as tall as the article: the
	// column is stretched beside the content, and the wrappers inside it
	// (usually an <aside>) fill the column.
	var stretched = [];
	function stretchColumn() {
		var chain = [], el = widget.parentElement;
		while ( el && el !== document.body ) {
			var parent = el.parentElement;
			chain.push( el );
			if ( parent ) {
				var d = getComputedStyle( parent ).display;
				if ( ( d === 'flex' || d === 'grid' ) && parent.children.length > 1 ) {
					el.style.alignSelf = 'stretch';
					// Inner wrappers fill the stretched column.
					chain.slice( 0, -1 ).forEach( function ( box ) {
						box.style.height = '100%';
					} );
					stretched = chain;
					return;
				}
			}
			el = parent;
		}
	}
	function unstretch() {
		stretched.forEach( function ( box ) {
			box.style.height = '';
			box.style.alignSelf = '';
		} );
		stretched = [];
	}

	function apply() {
		if ( wide.matches ) {
			var top = offsetTop();
			stretchColumn();
			widget.style.position = 'sticky';
			widget.style.top = top + 'px';
			widget.style.maxHeight = 'calc(100vh - ' + ( top + 16 ) + 'px)';
			widget.style.overflowY = 'auto';
			widget.style.zIndex = '2';
		} else {
			unstretch();
			widget.style.position = '';
			widget.style.top = '';
			widget.style.maxHeight = '';
			widget.style.overflowY = '';
		}
	}

	apply();
	if ( wide.addEventListener ) {
		wide.addEventListener( 'change', apply );
	}

	// Highlight the section in view: the last heading that has passed the top quarter.
	var links = Array.prototype.slice.call( wrap.querySelectorAll( 'a.astute-toc__link' ) );
	var targets = links.map( function ( a ) {
		return document.getElementById( decodeURIComponent( ( a.getAttribute( 'href' ) || '' ).slice( 1 ) ) );
	} );
	if ( ! targets.some( Boolean ) ) {
		return;
	}
	var ticking = false;
	function highlight() {
		ticking = false;
		var line = window.innerHeight * 0.25, current = -1;
		targets.forEach( function ( t, i ) {
			if ( t && t.getBoundingClientRect().top <= line ) {
				current = i;
			}
		} );
		links.forEach( function ( a, i ) {
			a.classList.toggle( 'is-active', i === current );
			if ( i === current ) {
				a.setAttribute( 'aria-current', 'location' );
			} else {
				a.removeAttribute( 'aria-current' );
			}
		} );
	}
	// At most ~12 updates a second while scrolling.
	window.addEventListener( 'scroll', function () {
		if ( ! ticking ) {
			ticking = true;
			window.setTimeout( highlight, 80 );
		}
	}, { passive: true } );
	highlight();
}() );
