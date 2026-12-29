/**
 * Performant 3D Viewer: swaps a poster for <model-viewer> on the first click, tap, Enter or Space.
 *
 * Nothing heavy loads before that: the library is one module script, added once per page, from
 * this plugin's own folder, and its decoders are pointed at our copies (SPEC §5.4, §8).
 * When anything fails the poster stays and a plain message shows (SPEC §5.5).
 */
( function () {
	'use strict';

	var library = null;
	var added = {};

	// The library and its decoders sit next to this file, so their URLs come from this script's own src, never
	// from the page: post content can carry data- attributes, and these URLs run as code.
	var base = document.currentScript ? document.currentScript.src.replace( /assets\/js\/loader\.js(\?.*)?$/, '' ) : '';
	var vendor = base + 'assets/vendor/model-viewer/';
	var version = document.currentScript ? ( document.currentScript.src.match( /\?.*$/ ) || [ '' ] )[ 0 ] : '';

	function hasWebGL() {
		try {
			var canvas = document.createElement( 'canvas' );
			return !! ( window.WebGLRenderingContext && ( canvas.getContext( 'webgl2' ) || canvas.getContext( 'webgl' ) ) );
		} catch ( e ) {
			return false;
		}
	}

	// Resolves once <model-viewer> is defined. The decoder locations are read when the library starts.
	function loadLibrary( screenshot ) {
		if ( screenshot ) {
			addScript( 'screenshot' );
		}
		if ( library ) {
			return library;
		}
		window.ModelViewerElement = window.ModelViewerElement || {};
		window.ModelViewerElement.dracoDecoderLocation = vendor + 'decoders/draco/';
		window.ModelViewerElement.ktx2TranscoderLocation = vendor + 'decoders/basis/';

		addScript( 'fullscreen' );
		library = new Promise( function ( resolve, reject ) {
			var script = document.createElement( 'script' );
			script.type = 'module';
			script.src = vendor + 'model-viewer.min.js';
			script.onload = resolve;
			script.onerror = reject;
			document.head.appendChild( script );
		} ).then( function () {
			return window.customElements.whenDefined( 'model-viewer' );
		} );
		library.catch( function () {
			library = null; // Let a later click try again.
		} );
		return library;
	}

	// The full-screen code (and the screenshot code, for a box that asks for it), once per page, with the
	// library. If one fails to load, its button simply never shows (SPEC §5.5).
	function addScript( name ) {
		if ( added[ name ] ) {
			return;
		}
		added[ name ] = true;
		var script = document.createElement( 'script' );
		script.src = base + 'assets/js/' + name + '.js' + version;
		script.onerror = function () {
			added[ name ] = false;
			script.remove();
		};
		document.head.appendChild( script );
	}

	function attributes( container ) {
		try {
			var parsed = JSON.parse( container.getAttribute( 'data-perf3d-attributes' ) || '{}' );
			return parsed && typeof parsed === 'object' ? parsed : {};
		} catch ( e ) {
			return {};
		}
	}

	// The library raises no `error` event for an environment image it can't load: the failure is an unhandled
	// rejection, and it drops its lighting. So the image is tried first, and the viewer gets it only when it
	// loads; otherwise F4's `neutral` stays and the page works (SPEC F9 Error, Must never 5).
	function applyEnvironmentImage( viewer ) {
		var url = viewer.getAttribute( 'environment-image' );
		if ( ! url || url === 'neutral' ) {
			return;
		}
		viewer.setAttribute( 'environment-image', 'neutral' );
		var probe = new window.Image();
		probe.onload = function () {
			viewer.setAttribute( 'environment-image', url );
		};
		probe.src = url;
	}

	function fail( container ) {
		var viewer = container.querySelector( 'model-viewer' );
		if ( viewer ) {
			viewer.remove();
		}
		container.classList.remove( 'is-loading', 'is-active', 'is-loaded' );
		container.classList.add( 'is-failed' );
		container.querySelector( '.perf3d-viewer__start' ).hidden = true;
		container.querySelector( '.perf3d-viewer__error' ).hidden = false;
	}

	// The model's URL, if it is an http(s) one.
	function modelUrl( container ) {
		try {
			var url = new URL( container.getAttribute( 'data-perf3d-src' ) || '', window.location.href );
			return /^https?:$/.test( url.protocol ) ? url : null;
		} catch ( e ) {
			return null;
		}
	}

	function createViewer( container, url ) {
		var viewer = document.createElement( 'model-viewer' );
		var attrs = attributes( container );
		Object.keys( attrs ).forEach( function ( name ) {
			// Attribute names only, and never an event handler.
			if ( ! /^[a-z][a-z0-9-]*$/.test( name ) || name.indexOf( 'on' ) === 0 || attrs[ name ] === false ) {
				return;
			}
			viewer.setAttribute( name, attrs[ name ] === true ? '' : String( attrs[ name ] ) );
		} );
		applyEnvironmentImage( viewer );
		viewer.className = 'perf3d-viewer__model';
		// A drag on the model turns it; it shouldn't also swipe a slider the viewer sits in (the product gallery).
		viewer.addEventListener( 'touchstart', function ( event ) {
			event.stopPropagation();
		}, { passive: true } );
		viewer.addEventListener( 'error', function () {
			fail( container );
		} );
		viewer.addEventListener( 'load', function () {
			container.classList.remove( 'is-loading' );
			container.classList.add( 'is-loaded' ); // The poster steps aside, so it doesn't show behind the model (#142).
			home = camera( viewer );
			focusViewer( viewer );
		} );
		var home = null;
		viewer.src = url.href;
		container.appendChild( viewer );
		container.appendChild( controls( container, function () {
			resetCamera( viewer, home );
		} ) );
		container.classList.add( 'is-active' );
		focusViewer( viewer );
	}

	// "Full screen" (fullscreen.js makes it work and shows it) and "Reset view", after the model in tab order.
	function controls( container, onReset ) {
		var bar = container.querySelector( '.perf3d-viewer__controls' );
		if ( bar ) {
			bar.remove();
		}
		bar = document.createElement( 'div' );
		bar.className = 'perf3d-viewer__controls';
		[ [ 'fullscreen', null ], [ 'reset', onReset ] ].forEach( function ( item ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'perf3d-viewer__' + item[ 0 ];
			button.textContent = container.getAttribute( 'data-perf3d-' + item[ 0 ] ) || '';
			if ( item[ 1 ] ) {
				button.addEventListener( 'click', item[ 1 ] );
			}
			bar.appendChild( button );
		} );
		return bar;
	}

	// The camera as the page asked for it: the camera-orbit, camera-target and field-of-view expressions
	// (model-viewer 4.4), such as "0deg 75deg 105%". A drag moves the camera, not these, so they still say
	// how the model first appeared. Reading the live camera at "load" would catch it before its first jump.
	function camera( viewer ) {
		return {
			orbit: viewer.cameraOrbit,
			target: viewer.cameraTarget,
			fov: viewer.fieldOfView,
		};
	}

	// model-viewer applies these on every set, even to the value they already have: it declares all three
	// with hasChanged: () => true (assets/vendor/model-viewer/model-viewer.min.js, line 1117; src/features/controls.ts upstream).
	function resetCamera( viewer, home ) {
		if ( ! home ) {
			return;
		}
		viewer.cameraOrbit = home.orbit;
		viewer.cameraTarget = home.target;
		viewer.fieldOfView = home.fov;
		viewer.jumpCameraToGoal();
	}

	// The button is gone, so keep focus on the viewer. tabindex -1 makes the element itself focusable without
	// adding a tab stop; <model-viewer> hands that focus to its camera controls once the model shows.
	function focusViewer( viewer ) {
		if ( ! viewer.hasAttribute( 'tabindex' ) ) {
			viewer.setAttribute( 'tabindex', '-1' );
		}
		// The viewer and its focus are in this document, so the page's active element is the right one to read.
		// eslint-disable-next-line @wordpress/no-global-active-element -- see the comment above
		if ( document.activeElement !== viewer && ! viewer.contains( document.activeElement ) ) {
			viewer.focus( { preventScroll: true } );
		}
	}

	function start( container ) {
		if ( container.classList.contains( 'is-loading' ) || container.classList.contains( 'is-active' ) ) {
			return;
		}
		var url = modelUrl( container );
		if ( ! url || ! base || ! hasWebGL() ) {
			fail( container );
			return;
		}
		container.classList.add( 'is-loading' );
		loadLibrary( container.hasAttribute( 'data-perf3d-screenshot' ) ).then(
			function () {
				createViewer( container, url );
			},
			function () {
				fail( container );
			}
		);
	}

	// One listener for every viewer on the page. A button's click also covers Enter and Space.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '.perf3d-viewer__start' );
		var container = button && button.closest( '.perf3d-viewer' );
		if ( container ) {
			start( container );
		}
	} );

	/*
	 * Variable products whose gallery starts with a model slide (#56). WooCommerce's add-to-cart-variation.js
	 * treats the first gallery slide and the first thumbnail as the main image's, so it would write the
	 * variation's image onto our slide and slide back to it. We wrap its public jQuery functions (never its
	 * file): while they run, the model slides in front hide their slide class and their thumbnails step out
	 * of the list, so WooCommerce finds the main image and its thumbnail, as it does without the plugin.
	 * Both are back before the call returns. Anything that goes wrong here leaves WooCommerce's own
	 * behaviour as it was (SPEC §5.5).
	 */
	var hiding = false;

	// The model slides in front of the main image, and their thumbnails, of the gallery this form belongs to.
	function leadingModels( $, $form ) {
		if ( ! $form.is( '.variations_form' ) ) {
			return null;
		}
		var $gallery = $form.closest( '.product' ).find( '.images' );
		var $slides = $gallery.find( '.woocommerce-product-gallery__image' );
		var count = 0;
		while ( count < $slides.length && $( $slides[ count ] ).hasClass( 'perf3d-slide' ) ) {
			count++;
		}
		if ( ! count || count === $slides.length ) {
			return null;
		}
		var thumbs = $form.closest( '.product' ).find( '.flex-control-nav' ).find( 'li' ).slice( 0, count ).get();
		return { gallery: $gallery, models: $slides.slice( 0, count ), count: count, thumbs: thumbs };
	}

	// Take the thumbnails out of the list for a moment; returns the function that puts them back in place.
	function setThumbsAside( thumbs ) {
		var places = thumbs.map( function ( li ) {
			return { li: li, parent: li.parentNode, next: li.nextSibling };
		} );
		places.forEach( function ( place ) {
			place.parent.removeChild( place.li );
		} );
		return function () {
			places.reverse().forEach( function ( place ) {
				place.parent.insertBefore( place.li, place.next );
			} );
		};
	}

	function wrapImage( $, name ) {
		var original = $.fn[ name ];
		$.fn[ name ] = function () {
			var found = null;
			var restore = null;
			try {
				found = hiding ? null : leadingModels( $, this );
				if ( found ) {
					restore = setThumbsAside( found.thumbs );
					found.models.removeClass( 'woocommerce-product-gallery__image' );
					hiding = true;
				}
			} catch ( e ) {
				found = null;
			}
			try {
				return original.apply( this, arguments );
			} finally {
				if ( found ) {
					found.models.addClass( 'woocommerce-product-gallery__image' );
					hiding = false;
				}
				if ( restore ) {
					restore();
				}
			}
		};
	}

	// WooCommerce slides to position 0 when the image changes; the main image is after our slides.
	function wrapSlideReset( $ ) {
		var original = $.fn.wc_maybe_trigger_slide_position_reset;
		$.fn.wc_maybe_trigger_slide_position_reset = function ( variation ) {
			var found = null;
			try {
				found = leadingModels( $, this );
			} catch ( e ) {}
			if ( ! found || ! found.gallery.data( 'flexslider' ) ) {
				return original.apply( this, arguments );
			}
			var image = variation && variation.image_id ? variation.image_id : '';
			var changed = this.attr( 'current-image' ) !== image;
			this.attr( 'current-image', image );
			if ( changed ) {
				found.gallery.flexslider( found.count );
			}
		};
	}

	function wrapVariations() {
		var $ = window.jQuery;
		if ( ! $ || ! $.fn || ! $.fn.wc_variations_image_update || $.fn.wc_variations_image_update.perf3d ) {
			return;
		}
		if ( ! document.querySelector( '.variations_form' ) || ! document.querySelector( '.images .woocommerce-product-gallery__image.perf3d-slide' ) ) {
			return;
		}
		wrapImage( $, 'wc_variations_image_update' );
		wrapImage( $, 'wc_variations_image_reset' );
		$.fn.wc_variations_image_update.perf3d = true;
		if ( $.fn.wc_maybe_trigger_slide_position_reset ) {
			wrapSlideReset( $ );
		}
	}

	function tryWrapVariations() {
		try {
			wrapVariations();
		} catch ( e ) {}
	}

	/*
	 * WooCommerce's add-to-cart-variation.js is deferred too. In classic themes the gallery (and so this
	 * loader) is enqueued before the form, so it runs after us. DOMContentLoaded comes after every deferred
	 * script and before WooCommerce first checks its forms (100 ms after ready). Trying now as well covers a
	 * loader added after DOMContentLoaded; wrapVariations() wraps only once.
	 */
	tryWrapVariations();
	document.addEventListener( 'DOMContentLoaded', tryWrapVariations );
}() );
