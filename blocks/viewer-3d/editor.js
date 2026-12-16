/**
 * Editor side of the performant/viewer-3d block. Plain JS on the wp.* globals: no build step (SPEC P10).
 * The editor shows a static preview only; it never loads <model-viewer>. The front end is render.php.
 *
 * @param {Object} wp The WordPress globals: wp.blocks, wp.element, wp.blockEditor, wp.components, wp.data, wp.i18n.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { useBlockProps, MediaPlaceholder, MediaReplaceFlow, MediaUpload, MediaUploadCheck, BlockControls, InspectorControls } = wp.blockEditor;
	const { PanelBody, Button, TextControl, BaseControl } = wp.components;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;

	// The formats the viewer shows: GLB and glTF from Formats::MIME_TYPES (STL waits for F6).
	const MODEL_TYPES = [ 'model/gltf-binary', 'model/gltf+json' ];

	/**
	 * The file name of an attachment, from its URL.
	 *
	 * @param {Object} media The attachment, with its source_url.
	 */
	function fileName( media ) {
		const url = media && media.source_url ? media.source_url : '';
		return url ? decodeURIComponent( url.split( '/' ).pop().split( '?' )[ 0 ] ) : '';
	}

	function PosterControl( { posterId, poster, onChange } ) {
		const choose = ( label ) =>
			el( MediaUpload, {
				allowedTypes: [ 'image' ],
				value: posterId,
				onSelect: ( media ) => onChange( media.id ),
				render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, label ),
			} );

		return el(
			BaseControl,
			{ id: 'perf3d-block-poster', label: __( 'Poster image', 'performant-3d-viewer' ), __nextHasNoMarginBottom: true },
			posterId && poster && poster.source_url
				? el( 'img', { src: poster.source_url, alt: '', style: { display: 'block', maxWidth: '100%', marginBottom: '8px' } } )
				: el( 'p', null, __( 'The poster shows until a visitor opens the 3D view.', 'performant-3d-viewer' ) ),
			el(
				MediaUploadCheck,
				null,
				el(
					'div',
					{ style: { display: 'flex', flexWrap: 'wrap', gap: '8px' } },
					choose( posterId ? __( 'Replace poster', 'performant-3d-viewer' ) : __( 'Choose poster', 'performant-3d-viewer' ) ),
					posterId
						? el( Button, { variant: 'tertiary', isDestructive: true, onClick: () => onChange( 0 ) }, __( 'Remove poster', 'performant-3d-viewer' ) )
						: null
				)
			)
		);
	}

	function Preview( { model, poster } ) {
		const name = fileName( model );
		return el(
			'figure',
			{ className: 'perf3d-block-preview', style: { margin: 0 } },
			poster && poster.source_url
				? el( 'img', { src: poster.source_url, alt: '', style: { display: 'block', width: '100%', height: 'auto' } } )
				: el( 'div', { 'aria-hidden': true, style: { aspectRatio: '1 / 1', background: '#f0f0f0', border: '1px solid #ddd' } } ),
			el( 'figcaption', null, name || __( 'Loading…', 'performant-3d-viewer' ) )
		);
	}

	function Edit( { attributes, setAttributes } ) {
		const { modelId, posterId, alt } = attributes;
		const blockProps = useBlockProps();
		const { model, poster } = useSelect(
			( select ) => ( {
				model: modelId ? select( 'core' ).getMedia( modelId, { context: 'view' } ) : null,
				poster: posterId ? select( 'core' ).getMedia( posterId, { context: 'view' } ) : null,
			} ),
			[ modelId, posterId ]
		);
		const selectModel = ( media ) => media && media.id && setAttributes( { modelId: media.id } );

		if ( ! modelId ) {
			return el(
				'div',
				blockProps,
				el( MediaPlaceholder, {
					icon: 'format-image',
					labels: {
						title: __( '3D Viewer', 'performant-3d-viewer' ),
						instructions: [
							__( 'Choose a 3D model', 'performant-3d-viewer' ),
							__( 'In a product template, leave this empty to show each product’s 3D models.', 'performant-3d-viewer' ),
						].join( ' ' ),
					},
					allowedTypes: MODEL_TYPES,
					accept: '.glb,.gltf',
					onSelect: selectModel,
				} )
			);
		}

		return el(
			Fragment,
			null,
			el(
				BlockControls,
				{ group: 'other' },
				el( MediaReplaceFlow, {
					mediaId: modelId,
					allowedTypes: MODEL_TYPES,
					accept: '.glb,.gltf',
					onSelect: selectModel,
					name: __( 'Replace', 'performant-3d-viewer' ),
				} )
			),
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Settings', 'performant-3d-viewer' ) },
					el( PosterControl, { posterId, poster, onChange: ( id ) => setAttributes( { posterId: id } ) } ),
					el( TextControl, {
						label: __( 'Alt text', 'performant-3d-viewer' ),
						help: __( 'Describe the model for people who can’t see it. Leave empty to use its title.', 'performant-3d-viewer' ),
						value: alt,
						onChange: ( value ) => setAttributes( { alt: value } ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				)
			),
			el( 'div', blockProps, el( Preview, { model, poster } ) )
		);
	}

	registerBlockType( 'performant/viewer-3d', { edit: Edit, save: () => null } );
} )( window.wp );
