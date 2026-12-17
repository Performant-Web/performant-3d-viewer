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

	// Field names follow the row order: perf3d_models[<i>][id|poster|after].
	function renumber() {
		rows().forEach( ( row, index ) => {
			row.querySelector( '.perf3d-model__id' ).name = `perf3d_models[${ index }][id]`;
			row.querySelector( '.perf3d-model__poster-id' ).name = `perf3d_models[${ index }][poster]`;
			row.querySelector( 'select' ).name = `perf3d_models[${ index }][after]`;
		} );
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
		fillPositions( row.querySelector( 'select' ), Infinity );
		return row;
	}

	function addModels( attachments ) {
		const added = attachments.slice( 0, Math.max( 0, settings.max - rows().length ) ).map( newRow );
		if ( ! added.length ) {
			return;
		}
		list.append( ...added );
		renumber();
		updateAddButton();
		added[ 0 ].querySelector( 'select' ).focus();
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

	function removeRow( row ) {
		row.remove();
		renumber();
		updateAddButton();
		addButton.focus();
		speak( settings.removed );
	}

	// An STL without a GLB: convert it again on the server, then show the new error, or none.
	function convert( button ) {
		const error = button.parentElement.querySelector( '.perf3d-model__error' );
		const body = new FormData();
		body.append( 'action', 'perf3d_convert_stl' );
		body.append( '_ajax_nonce', settings.convertNonce );
		body.append( 'attachment', button.dataset.attachment );
		button.disabled = true;
		speak( settings.converting );
		window.fetch( settings.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } )
			.then( ( response ) => response.json() )
			.then( ( result ) => {
				const message = result && result.success ? result.data.error : '';
				if ( result && result.success && ! message ) {
					button.parentElement.remove();
					speak( settings.converted );
					return;
				}
				if ( message ) {
					error.textContent = message;
					error.hidden = false;
					button.textContent = settings.convertAgain;
					speak( message );
				}
				button.disabled = false;
			} )
			.catch( () => {
				button.disabled = false;
			} );
	}

	addButton.addEventListener( 'click', openModelFrame );
	list.addEventListener( 'click', ( event ) => {
		const row = event.target.closest( '.perf3d-model' );
		if ( event.target.closest( '.perf3d-model__poster' ) ) {
			openPosterFrame( row );
		} else if ( event.target.closest( '.perf3d-model__remove' ) ) {
			removeRow( row );
		} else if ( event.target.closest( '.perf3d-model__convert' ) ) {
			convert( event.target.closest( '.perf3d-model__convert' ) );
		}
	} );
	// The images may have changed since the page loaded: refresh the choices before the list opens.
	list.addEventListener( 'focusin', ( event ) => {
		if ( event.target.matches( 'select' ) ) {
			fillPositions( event.target, Number( event.target.value ) );
		}
	} );
}() );
