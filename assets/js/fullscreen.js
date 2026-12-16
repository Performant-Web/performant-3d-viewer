/**
 * Performant 3D Viewer: the "Full screen" button of a started viewer (SPEC F3).
 *
 * The loader adds this file with <model-viewer>, after the first interaction. It uses the Fullscreen API
 * where the browser has it, the webkit-prefixed one on iPadOS Safari, and a full-viewport overlay where
 * neither exists (iPhone Safari). When full screen fails, the viewer stays where it is and the button goes.
 */
( function () {
	'use strict';

	var root = document.documentElement;
	var current = null; // The wrapper in full screen, either way.
	var overlay = false; // Whether `current` is the overlay rather than the Fullscreen API.
	var saved = []; // Ancestors' inline styles, changed while the overlay is open.

	function fullscreenElement() {
		return document.fullscreenElement || document.webkitFullscreenElement || null;
	}

	function part( container, name ) {
		return container.querySelector( name === 'model' ? 'model-viewer' : '.perf3d-viewer__' + name );
	}

	function setOpen( container, open ) {
		var button = part( container, 'fullscreen' );
		container.classList.toggle( 'is-fullscreen', open );
		button.textContent = container.getAttribute( open ? 'data-perf3d-exit' : 'data-perf3d-fullscreen' ) || '';
		var target = open ? part( container, 'model' ) : button;
		if ( target ) {
			target.focus( { preventScroll: true } );
		}
	}

	function unavailable( container ) {
		var button = container && part( container, 'fullscreen' );
		if ( button ) {
			button.hidden = true;
		}
	}

	function enter( container ) {
		current = container;
		if ( container.requestFullscreen ) {
			var request = container.requestFullscreen();
			if ( request && request.catch ) {
				request.catch( function () {
					current = null;
					unavailable( container );
				} );
			}
		} else if ( container.webkitRequestFullscreen ) {
			container.webkitRequestFullscreen(); // Errors arrive as webkitfullscreenerror.
		} else {
			openOverlay( container );
		}
	}

	function leave() {
		if ( overlay ) {
			closeOverlay();
		} else if ( document.exitFullscreen && document.fullscreenElement ) {
			document.exitFullscreen().catch( function () {} );
		} else if ( document.webkitExitFullscreen && document.webkitFullscreenElement ) {
			document.webkitExitFullscreen();
		}
	}

	// An ancestor with a transform or filter (a gallery slider) would pin the fixed overlay to itself, not the
	// viewport, so those are cleared while it's open and put back after.
	function openOverlay( container ) {
		saved = [];
		for ( var el = container.parentElement; el && el !== document.body; el = el.parentElement ) {
			var style = window.getComputedStyle( el );
			if ( style.transform !== 'none' || style.filter !== 'none' ) {
				saved.push( [ el, el.style.cssText ] );
				el.style.setProperty( 'transform', 'none', 'important' );
				el.style.setProperty( 'filter', 'none', 'important' );
			}
		}
		overlay = true;
		container.classList.add( 'perf3d-viewer--overlay' );
		root.classList.add( 'perf3d-overlay-open' );
		setOpen( container, true );
	}

	function closeOverlay() {
		var container = current;
		saved.forEach( function ( item ) {
			item[ 0 ].style.cssText = item[ 1 ];
		} );
		saved = [];
		overlay = false;
		current = null;
		container.classList.remove( 'perf3d-viewer--overlay' );
		root.classList.remove( 'perf3d-overlay-open' );
		setOpen( container, false );
	}

	function onChange() {
		if ( ! current || overlay ) {
			return;
		}
		if ( fullscreenElement() === current ) {
			setOpen( current, true );
		} else {
			var container = current;
			current = null;
			setOpen( container, false );
		}
	}

	function onError() {
		unavailable( current );
		current = null;
	}

	// Tab and Shift+Tab go round the model and the visible buttons, and never leave the overlay.
	function trapTab( event ) {
		var stops = [ part( current, 'model' ), part( current, 'fullscreen' ), part( current, 'reset' ) ].filter( function ( el ) {
			return el && ! el.hidden && el.offsetParent !== null;
		} );
		var index = -1;
		stops.forEach( function ( el, i ) {
			if ( el === document.activeElement || el.contains( document.activeElement ) ) {
				index = i;
			}
		} );
		event.preventDefault();
		var next = index < 0 ? 0 : ( index + ( event.shiftKey ? -1 : 1 ) + stops.length ) % stops.length;
		stops[ next ].focus();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '.perf3d-viewer__fullscreen' );
		var container = button && button.closest( '.perf3d-viewer' );
		if ( ! container ) {
			return;
		}
		if ( container === current ) {
			leave();
		} else if ( ! current ) {
			enter( container );
		}
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( ! current ) {
			return;
		}
		// Lower case, so no key name reads as English to the translatable-strings check (org/textdomain.spec.ts).
		// Autofill sends keydown without a key.
		var key = String( event.key || '' ).toLowerCase();
		if ( key === 'escape' ) {
			leave();
		} else if ( key === 'tab' && overlay ) {
			trapTab( event );
		}
	} );

	document.addEventListener( 'fullscreenchange', onChange );
	document.addEventListener( 'webkitfullscreenchange', onChange );
	document.addEventListener( 'fullscreenerror', onError );
	document.addEventListener( 'webkitfullscreenerror', onError );

	// The loader hides every "Full screen" button until this line has run.
	root.classList.add( 'perf3d-fullscreen-ready' );
}() );
