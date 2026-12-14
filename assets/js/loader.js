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
	var fullscreenAdded = false;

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
	function loadLibrary() {
		if ( library ) {
			return library;
		}
		window.ModelViewerElement = window.ModelViewerElement || {};
		window.ModelViewerElement.dracoDecoderLocation = vendor + 'decoders/draco/';
		window.ModelViewerElement.ktx2TranscoderLocation = vendor + 'decoders/basis/';

		addFullscreen();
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

	// The full-screen code, once per page, with the library. If it fails to load, the "Full screen" button
	// simply never shows: it is hidden until fullscreen.js says it is ready (SPEC §5.5).
	function addFullscreen() {
		if ( fullscreenAdded ) {
			return;
		}
		fullscreenAdded = true;
		var script = document.createElement( 'script' );
		script.src = base + 'assets/js/fullscreen.js' + version;
		script.onerror = function () {
			fullscreenAdded = false;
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

	function fail( container ) {
		var viewer = container.querySelector( 'model-viewer' );
		if ( viewer ) {
			viewer.remove();
		}
		container.classList.remove( 'is-loading', 'is-active' );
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
		// MUTATION viewer.cameraOrbit = home.orbit;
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
		loadLibrary().then(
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
}() );
