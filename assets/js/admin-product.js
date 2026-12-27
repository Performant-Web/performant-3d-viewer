/**
 * The "3D models" box on the product edit screen (src/Admin/ProductPanel.php).
 * Adds rows from the media library, sets posters and positions, removes rows. Vanilla JS plus core's wp.media.
 */
( function () {
	'use strict';

	const settings = window.perf3dProductPanel;
	const panel = document.querySelector( '.perf3d-panel' );
	if ( ! settings || ! panel || ! window.wp || ! window.wp.media ) {
		return;
	}

	const list = panel.querySelector( '.perf3d-panel__list' );
	const template = panel.querySelector( '.perf3d-panel__template' );
	const addButton = panel.querySelector( '.perf3d-panel__add' );
	let newRows = 0;
	let modelFrame = null;
	let posterFrame = null;
	let posterRow = null;
	let envFrame = null;
	let envRow = null;

	const rows = () => Array.from( list.querySelectorAll( '.perf3d-model' ) );
	const speak = ( message ) => window.wp.a11y && window.wp.a11y.speak( message );

	// The main image plus the gallery, as the boxes on this screen hold them now; the count at page load otherwise.
	function imageCount() {
		const thumbnail = document.getElementById( '_thumbnail_id' );
		const gallery = document.getElementById( 'product_image_gallery' );
		if ( ! thumbnail && ! gallery ) {
			return Number( panel.dataset.images ) || 0;
		}
		let count = thumbnail && Number( thumbnail.value ) > 0 ? 1 : 0;
		if ( gallery ) {
			count += gallery.value.split( ',' ).filter( ( id ) => Number( id ) > 0 ).length;
		}
		return count;
	}

	// "First", then "After image 1" … "After image N". A value past the end becomes the last option.
	function fillPositions( select, value ) {
		const count = imageCount();
		if ( select.options.length === count + 1 && value === Number( select.value ) ) {
			return;
		}
		const chosen = Math.min( value, count );
		select.textContent = '';
		for ( let after = 0; after <= count; after++ ) {
			const label = after === 0 ? settings.first : settings.after.replace( '%d', after );
			select.add( new Option( label, String( after ), false, after === chosen ) );
		}
	}

	// The colour picker is initialised on each row's field when the row is on the page (a template's is not).
	function initPickers( scope ) {
		if ( window.jQuery && window.jQuery.fn.wpColorPicker ) {
			window.jQuery( scope ).find( '.perf3d-model__bg' ).wpColorPicker();
		}
	}

	// Field names follow the row order: perf3d_models[<i>][id|poster|after|bg|exposure|shadow|env|height|ratio|screenshot].
	function renumber() {
		rows().forEach( ( row, index ) => {
			row.querySelector( '.perf3d-model__id' ).name = `perf3d_models[${ index }][id]`;
			row.querySelector( '.perf3d-model__poster-id' ).name = `perf3d_models[${ index }][poster]`;
			row.querySelector( 'select:not(.perf3d-model__size)' ).name = `perf3d_models[${ index }][after]`;
			row.querySelectorAll( '[data-field]' ).forEach( ( input ) => {
				input.name = `perf3d_models[${ index }][${ input.dataset.field }]`;
			} );
		} );
	}

	// "Size": the select picks Default, Height or a ratio; the hidden ratio and the height field are what is
	// posted, and the one not chosen is emptied.
	function applySize( select ) {
		const row = select.closest( '.perf3d-model' );
		const height = row.querySelector( '.perf3d-model__height' );
		const isHeight = select.value === 'height';
		row.querySelector( '.perf3d-model__ratio' ).value = isHeight ? '' : select.value;
		row.querySelector( '.perf3d-model__height-label' ).hidden = ! isHeight;
		if ( ! isHeight ) {
			height.value = '';
		}
	}

	function updateAddButton() {
		const full = rows().length >= settings.max;
		addButton.disabled = full;
		addButton.textContent = full ? settings.limit : settings.add;
	}

	function newRow( attachment ) {
		const row = template.content.firstElementChild.cloneNode( true );
		const nameId = `perf3d-model-name-new-${ ++newRows }`;
		const name = row.querySelector( '.perf3d-model__name' );
		name.id = nameId;
		name.textContent = attachment.filename || attachment.title || String( attachment.id );
		row.querySelectorAll( '[aria-describedby]' ).forEach( ( el ) => el.setAttribute( 'aria-describedby', nameId ) );
		row.querySelector( '.perf3d-model__id' ).value = String( attachment.id );
		fillPositions( row.querySelector( 'select:not(.perf3d-model__size)' ), Infinity );
		return row;
	}

	function addModels( attachments ) {
		const added = attachments.slice( 0, Math.max( 0, settings.max - rows().length ) ).map( newRow );
		if ( ! added.length ) {
			return;
		}
		list.append( ...added );
		initPickers( added );
		renumber();
		updateAddButton();
		added[ 0 ].querySelector( 'select:not(.perf3d-model__size)' ).focus();
		speak( settings.added );
	}

	// Open on the Media Library tab, not the last tab used: models come from the library (uploads are #2's).
	function showLibrary( frame ) {
		frame.content.mode( 'browse' );
	}

	function openModelFrame() {
		if ( ! modelFrame ) {
			modelFrame = window.wp.media( {
				title: settings.modelFrame,
				button: { text: settings.modelButton },
				library: { type: settings.mimeTypes },
				multiple: 'add',
			} );
			modelFrame.on( 'open', () => {
				modelFrame.state().get( 'selection' ).reset();
				showLibrary( modelFrame );
			} );
			modelFrame.on( 'select', () => addModels( modelFrame.state().get( 'selection' ).toJSON() ) );
		}
		modelFrame.open();
	}

	function setPoster( row, attachment ) {
		const size = ( attachment.sizes && ( attachment.sizes.thumbnail || attachment.sizes.full ) ) || attachment;
		const image = document.createElement( 'img' );
		image.src = size.url;
		image.alt = '';
		row.querySelector( '.perf3d-model__thumb' ).replaceChildren( image );
		row.querySelector( '.perf3d-model__poster-id' ).value = String( attachment.id );
		row.querySelector( '.perf3d-model__poster' ).textContent = settings.changePoster;
	}

	function openPosterFrame( row ) {
		posterRow = row;
		if ( ! posterFrame ) {
			posterFrame = window.wp.media( {
				title: settings.posterFrame,
				button: { text: settings.posterButton },
				library: { type: 'image' },
				multiple: false,
			} );
			posterFrame.on( 'open', () => showLibrary( posterFrame ) );
			posterFrame.on( 'select', () => {
				setPoster( posterRow, posterFrame.state().get( 'selection' ).first().toJSON() );
				posterRow.querySelector( '.perf3d-model__poster' ).focus();
			} );
		}
		posterFrame.open();
	}

	// The environment image: a JPEG, PNG or WebP from the library; empty means not set.
	function setEnvironment( row, attachment ) {
		const input = row.querySelector( '.perf3d-model__env-id' );
		const thumb = row.querySelector( '.perf3d-model__env-thumb' );
		const clear = row.querySelector( '.perf3d-model__env-clear' );
		input.value = attachment ? String( attachment.id ) : '';
		row.querySelector( '.perf3d-model__env-name' ).textContent = attachment ? attachment.filename || attachment.title || '' : '';
		if ( attachment ) {
			const size = ( attachment.sizes && ( attachment.sizes.thumbnail || attachment.sizes.full ) ) || attachment;
			const image = document.createElement( 'img' );
			image.src = size.url;
			image.alt = '';
			thumb.replaceChildren( image );
		} else {
			thumb.replaceChildren();
		}
		clear.hidden = ! attachment;
		const missing = row.querySelector( '.perf3d-model__env-missing' );
		if ( missing ) {
			missing.remove();
		}
	}

	function openEnvFrame( row ) {
		envRow = row;
		if ( ! envFrame ) {
			envFrame = window.wp.media( {
				title: settings.envFrame,
				button: { text: settings.envButton },
				library: { type: [ 'image/jpeg', 'image/png', 'image/webp' ] },
				multiple: false,
			} );
			envFrame.on( 'open', () => showLibrary( envFrame ) );
			envFrame.on( 'select', () => {
				setEnvironment( envRow, envFrame.state().get( 'selection' ).first().toJSON() );
				envRow.querySelector( '.perf3d-model__env-choose' ).focus();
			} );
		}
		envFrame.open();
	}

	function removeRow( row ) {
		row.remove();
		renumber();
		updateAddButton();
		addButton.focus();
		speak( settings.removed );
	}

	// Shown in the row's aria-live error line, so a failed request says what to do, not nothing.
	function showConvertError( button, message ) {
		const error = button.parentElement.querySelector( '.perf3d-model__error' );
		error.textContent = message;
		error.hidden = false;
		button.disabled = false;
		speak( message );
	}

	// An STL without a GLB: convert it again on the server, then show the new error, or none.
	function convert( button ) {
		const body = new FormData();
		body.append( 'action', 'perf3d_convert_stl' );
		body.append( '_ajax_nonce', settings.convertNonce );
		body.append( 'attachment', button.dataset.attachment );
		button.disabled = true;
		speak( settings.converting );
		window.fetch( settings.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } )
			.then( ( response ) => response.json() )
			.then( ( result ) => {
				// A refused request (403) comes back as success: false, with no data. The catch below says so; it
				// is thrown without text of its own, as our scripts hold no English (the textdomain spec).
				if ( ! result || ! result.success ) {
					throw new Error();
				}
				const message = result.data && result.data.error;
				if ( ! message ) {
					button.parentElement.remove();
					speak( settings.converted );
					return;
				}
				button.textContent = settings.convertAgain;
				showConvertError( button, message );
			} )
			.catch( () => showConvertError( button, settings.convertFailed ) );
	}

	initPickers( list );
	addButton.addEventListener( 'click', openModelFrame );
	list.addEventListener( 'click', ( event ) => {
		const row = event.target.closest( '.perf3d-model' );
		if ( event.target.closest( '.perf3d-model__poster' ) ) {
			openPosterFrame( row );
		} else if ( event.target.closest( '.perf3d-model__env-choose' ) ) {
			openEnvFrame( row );
		} else if ( event.target.closest( '.perf3d-model__env-clear, .perf3d-model__env-missing .button-link' ) ) {
			setEnvironment( row, null );
			row.querySelector( '.perf3d-model__env-choose' ).focus();
		} else if ( event.target.closest( '.perf3d-model__remove' ) ) {
			removeRow( row );
		} else if ( event.target.closest( '.perf3d-model__convert' ) ) {
			convert( event.target.closest( '.perf3d-model__convert' ) );
		}
	} );
	// The images may have changed since the page loaded: refresh the choices before the list opens.
	list.addEventListener( 'change', ( event ) => {
		if ( event.target.matches( '.perf3d-model__size' ) ) {
			applySize( event.target );
			if ( event.target.value === 'height' ) {
				event.target.closest( '.perf3d-model' ).querySelector( '.perf3d-model__height' ).focus();
			}
		}
	} );
	list.addEventListener( 'focusin', ( event ) => {
		if ( event.target.matches( 'select:not(.perf3d-model__size)' ) ) {
			fillPositions( event.target, Number( event.target.value ) );
		}
	} );
}() );
