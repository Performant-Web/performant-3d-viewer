/**
 * Performant 3D Viewer: the "Screenshot" button of a started viewer (SPEC F11).
 *
 * The loader adds this file with <model-viewer> when the viewer's box asks for the button. The button
 * appears once the model has loaded, and saves the current view as a PNG on the visitor's own device:
 * nothing is sent anywhere. If this file fails to load, no button shows and the viewer is untouched.
 */
( function () {
	'use strict';

	// The model's alt text as a file name: a-z, 0-9 and single dashes, at most 60 characters.
	function fileName( viewer ) {
		var name = ( viewer.getAttribute( 'alt' ) || '' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' ).slice( 0, 60 ).replace( /-+$/, '' );
		return ( name || 'model' ) + '.png';
	}

	function save( blob, name ) {
		var url = URL.createObjectURL( blob );
		var link = document.createElement( 'a' );
		link.href = url;
		link.download = name;
		document.body.appendChild( link );
		link.click();
		link.remove();
		setTimeout( function () {
			URL.revokeObjectURL( url );
		}, 1000 );
	}

	function press( container, viewer, status ) {
		status.textContent = '';
		var failed = function () {
			status.textContent = container.getAttribute( 'data-perf3d-screenshot-error' ) || '';
		};
		try {
			viewer.toBlob( { mimeType: 'image/png' } ).then( function ( blob ) {
				try {
					save( blob, fileName( viewer ) );
				} catch ( e ) {
					failed();
				}
			}, failed );
		} catch ( e ) {
			failed();
		}
	}

	function add( viewer ) {
		var container = viewer.parentNode;
		var label = container && container.getAttribute && container.getAttribute( 'data-perf3d-screenshot' );
		var bar = label && container.querySelector( ':scope > .perf3d-viewer__controls' );
		if ( ! bar || bar.querySelector( '.perf3d-viewer__screenshot' ) ) {
			return;
		}
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'perf3d-viewer__screenshot';
		button.textContent = label;
		var status = document.createElement( 'span' );
		status.className = 'perf3d-viewer__screenshot-status';
		status.setAttribute( 'aria-live', 'polite' );
		button.addEventListener( 'click', function () {
			press( container, viewer, status );
		} );
		bar.appendChild( button );
		bar.appendChild( status );
	}

	// "load" does not bubble, so listen while it travels down. A viewer that loaded before this file did is added now.
	document.addEventListener( 'load', function ( event ) {
		if ( event.target && event.target.localName === 'model-viewer' ) {
			add( event.target );
		}
	}, true );
	document.querySelectorAll( '.perf3d-viewer > model-viewer' ).forEach( function ( viewer ) {
		if ( viewer.loaded ) {
			add( viewer );
		}
	} );
}() );
