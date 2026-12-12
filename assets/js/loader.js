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

	function hasWebGL() {
		try {
			var canvas = document.createElement( 'canvas' );
			return !! ( window.WebGLRenderingContext && ( canvas.getContext( 'webgl2' ) || canvas.getContext( 'webgl' ) ) );
		} catch ( e ) {
			return false;
		}
	}

	// Resolves once <model-viewer> is defined. The decoder locations are read when the library starts.
	function loadLibrary( container ) {
		if ( library ) {
			return library;
		}
		var decoders = container.getAttribute( 'data-perf3d-decoders' );
		window.ModelViewerElement = window.ModelViewerElement || {};
		window.ModelViewerElement.dracoDecoderLocation = decoders + 'draco/';
		window.ModelViewerElement.ktx2TranscoderLocation = decoders + 'basis/';

		library = new Promise( function ( resolve, reject ) {
			var script = document.createElement( 'script' );
			script.type = 'module';
			script.src = container.getAttribute( 'data-perf3d-library' );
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

	function createViewer( container ) {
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
		viewer.addEventListener( 'error', function () {
			fail( container );
		} );
		viewer.addEventListener( 'load', function () {
			container.classList.remove( 'is-loading' );
			focusViewer( viewer );
		} );
		viewer.setAttribute( 'src', container.getAttribute( 'data-perf3d-src' ) );
		container.appendChild( viewer );
		container.classList.add( 'is-active' );
		focusViewer( viewer );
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
		if ( ! hasWebGL() ) {
			fail( container );
			return;
		}
		container.classList.add( 'is-loading' );
		loadLibrary( container ).then(
			function () {
				createViewer( container );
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
