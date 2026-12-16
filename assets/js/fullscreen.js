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

	// The container's own parts, never those of a viewer shown inside it (gallery, below).
	function part( container, name ) {
		return container.querySelector( name === 'model' ? ':scope > model-viewer' : ':scope > .perf3d-viewer__controls > .perf3d-viewer__' + name );
	}

	function setOpen( container, open ) {
		var button = part( container, 'fullscreen' );
		if ( open ) {
			openGallery( container );
		} else {
			closeGallery( container );
		}
		container.classList.toggle( 'is-fullscreen', open );
		button.textContent = container.getAttribute( open ? 'data-perf3d-exit' : 'data-perf3d-fullscreen' ) || '';
		var target = open ? part( container, 'model' ) : button;
		if ( target ) {
			target.focus( { preventScroll: true } );
		}
	}

	/*
	 * In a product gallery (#16): "Previous" and "Next", the left and right arrow keys and a swipe walk every
	 * gallery slide in its order, inside the full-screen box. Images show as their data-large_image; another
	 * model's viewer moves into the box and goes back to its slide on leaving. The gallery itself, and
	 * WooCommerce's lightbox, are never touched (SPEC §5.2).
	 */
	var tour = null; // { container, slides, index, stage, nav, moved: [ viewer, marker ] | null }

	function el( tag, className ) {
		var node = document.createElement( tag );
		node.className = className;
		return node;
	}

	function navButton( container, name, step ) {
		var button = el( 'button', 'perf3d-viewer__' + name );
		button.type = 'button';
		button.textContent = container.closest( '.perf3d-slide' ).getAttribute( 'data-perf3d-' + name ) || '';
		button.addEventListener( 'click', function () {
			go( step );
		} );
		return button;
	}

	function openGallery( container ) {
		var slide = container.parentElement && container.parentElement.closest( '.perf3d-slide' );
		var gallery = slide && slide.closest( '.woocommerce-product-gallery, .images' );
		if ( tour || ! gallery ) {
			return;
		}
		var slides = Array.prototype.slice.call( gallery.querySelectorAll( '.woocommerce-product-gallery__image' ) );
		if ( slides.length < 2 ) {
			return;
		}
		var nav = el( 'div', 'perf3d-viewer__nav' );
		nav.appendChild( navButton( container, 'previous', -1 ) );
		nav.appendChild( navButton( container, 'next', 1 ) );
		tour = { container: container, slides: slides, index: slides.indexOf( slide ), stage: el( 'div', 'perf3d-viewer__stage' ), nav: nav, moved: null };
		tour.stage.hidden = true;
		tour.stage.addEventListener( 'touchstart', onTouchStart, { passive: true } );
		tour.stage.addEventListener( 'touchend', onTouchEnd );
		container.appendChild( tour.stage );
		container.appendChild( nav );
		container.classList.add( 'perf3d-viewer--gallery' );
	}

	function putBack() {
		if ( tour.moved ) {
			tour.moved[ 1 ].parentNode.replaceChild( tour.moved[ 0 ], tour.moved[ 1 ] );
			tour.moved = null;
		}
	}

	function closeGallery( container ) {
		if ( ! tour || tour.container !== container ) {
			return;
		}
		putBack();
		tour.stage.remove();
		tour.nav.remove();
		container.classList.remove( 'perf3d-viewer--gallery', 'perf3d-viewer--elsewhere' );
		tour = null;
	}

	// Focus on something the new slide covers or hid (the model) moves to "Next", so it stays in the box.
	function go( step ) {
		show( step );
		// Focus is read from the page on purpose: the stops and the tour's stage live in this same document.
		// eslint-disable-next-line @wordpress/no-global-active-element -- see the comment above
		var active = document.activeElement;
		var covered = ! tour.stage.hidden && part( tour.container, 'model' ) === active;
		if ( covered || ! active || ! tour.container.contains( active ) || active.offsetParent === null ) {
			tour.nav.lastChild.focus( { preventScroll: true } );
		}
	}

	function show( step ) {
		var count = tour.slides.length;
		tour.index = ( tour.index + step + count ) % count;
		var slide = tour.slides[ tour.index ];
		var own = slide.contains( tour.container );
		putBack();
		tour.stage.textContent = '';
		tour.stage.hidden = own;
		tour.container.classList.toggle( 'perf3d-viewer--elsewhere', ! own );
		if ( own ) {
			return;
		}
		var viewer = slide.querySelector( '.perf3d-viewer' );
		if ( viewer ) {
			var marker = document.createComment( '' );
			viewer.parentNode.replaceChild( marker, viewer );
			tour.moved = [ viewer, marker ];
			tour.stage.appendChild( viewer );
			return;
		}
		var source = slide.querySelector( 'img' );
		var image = el( 'img', 'perf3d-viewer__image' );
		image.alt = source ? source.getAttribute( 'alt' ) || '' : '';
		image.src = source ? source.getAttribute( 'data-large_image' ) || source.currentSrc || source.src : '';
		tour.stage.appendChild( image );
	}

	var touchX = null;

	function onTouchStart( event ) {
		touchX = event.touches.length === 1 && ! event.target.closest( 'model-viewer' ) ? event.touches[ 0 ] : null;
	}

	function onTouchEnd( event ) {
		var end = event.changedTouches[ 0 ];
		var dx = touchX && end ? end.clientX - touchX.clientX : 0;
		if ( Math.abs( dx ) > 50 && Math.abs( dx ) > Math.abs( end.clientY - touchX.clientY ) ) {
			go( dx < 0 ? 1 : -1 );
		}
		touchX = null;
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

	// What makes an ancestor pin a fixed element to itself instead of the viewport, and the value that stops it.
	var PINS = {
		transform: 'none',
		translate: 'none',
		scale: 'none',
		rotate: 'none',
		'transform-style': 'flat',
		'offset-path': 'none',
		filter: 'none',
		perspective: 'none',
		'backdrop-filter': 'none',
		'will-change': 'auto',
		contain: 'none',
		'container-type': 'normal',
		'content-visibility': 'visible',
	};

	function pins( style ) {
		return Object.keys( PINS ).some( function ( name ) {
			var value = style.getPropertyValue( name );
			if ( name === 'will-change' ) {
				return /transform|translate|scale|rotate|filter|perspective/.test( value );
			}
			if ( name === 'contain' ) {
				return /paint|layout|strict|content/.test( value );
			}
			return !! value && value !== PINS[ name ];
		} );
	}

	function clear( node ) {
		Object.keys( PINS ).forEach( function ( name ) {
			node.style.setProperty( name, PINS[ name ], 'important' );
		} );
	}

	// An ancestor that pins the overlay (a gallery slider's transform, a theme's containment) is cleared while it's
	// open and put back after. Its transition goes too: FlexSlider's track has one, and while the transform eased
	// out the track would still hold the overlay off screen (#135).
	function openOverlay( container ) {
		saved = [];
		for ( var node = container.parentElement; node && node !== root; node = node.parentElement ) {
			if ( pins( window.getComputedStyle( node ) ) ) {
				saved.push( [ node, node.style.cssText ] );
				node.style.setProperty( 'transition', 'none', 'important' );
				clear( node );
			}
		}
		// Inline and important: no theme's gallery rule, however specific, can move the box (Astra did, #135).
		saved.push( [ container, container.style.cssText ] );
		[ [ 'position', 'fixed' ], [ 'top', '0' ], [ 'right', '0' ], [ 'bottom', '0' ], [ 'left', '0' ], [ 'margin', '0' ], [ 'transform', 'none' ] ].forEach( function ( pair ) {
			container.style.setProperty( pair[ 0 ], pair[ 1 ], 'important' );
		} );
		overlay = true;
		container.classList.add( 'perf3d-viewer--overlay' );
		root.classList.add( 'perf3d-overlay-open' );
		setOpen( container, true );
	}

	function closeOverlay() {
		var container = current;
		// Back without easing in from "none" (the slide would glide in), then with the element's own style.
		saved.forEach( function ( item ) {
			item[ 0 ].style.cssText = item[ 1 ];
			item[ 0 ].style.setProperty( 'transition', 'none', 'important' );
			void item[ 0 ].offsetWidth; // Apply the transform now, before the transition comes back.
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
		var stops = [ part( current, 'model' ), part( current, 'fullscreen' ), part( current, 'reset' ) ];
		if ( tour ) {
			stops = stops.concat( Array.prototype.slice.call( tour.stage.querySelectorAll( 'model-viewer, button' ) ), Array.prototype.slice.call( tour.nav.children ) );
		}
		stops = stops.filter( function ( stop ) {
			return stop && ! stop.hidden && stop.offsetParent !== null;
		} );
		var index = -1;
		stops.forEach( function ( stop, i ) {
			// eslint-disable-next-line @wordpress/no-global-active-element -- same document as the stops; see go()
			if ( stop === document.activeElement || stop.contains( document.activeElement ) ) {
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
		} else if ( tour && ( key === 'arrowleft' || key === 'arrowright' ) && ! event.altKey && ! event.ctrlKey && ! event.metaKey ) {
			// Captured before <model-viewer> turns the model with them: here they change the slide.
			event.preventDefault();
			event.stopPropagation();
			go( key === 'arrowright' ? 1 : -1 );
		}
	}, true );

	document.addEventListener( 'fullscreenchange', onChange );
	document.addEventListener( 'webkitfullscreenchange', onChange );
	document.addEventListener( 'fullscreenerror', onError );
	document.addEventListener( 'webkitfullscreenerror', onError );

	// The loader hides every "Full screen" button until this line has run.
	root.classList.add( 'perf3d-fullscreen-ready' );
}() );
