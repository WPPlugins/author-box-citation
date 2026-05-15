/*!
 * Author Box with Citation — block editor script.
 * Vanilla wp.* globals; no build step required.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType    = wp.blocks.registerBlockType;
	var el                   = wp.element.createElement;
	var Fragment             = wp.element.Fragment;
	var useBlockProps        = wp.blockEditor.useBlockProps;
	var InspectorControls    = wp.blockEditor.InspectorControls;
	var MediaUpload          = wp.blockEditor.MediaUpload;
	var MediaUploadCheck     = wp.blockEditor.MediaUploadCheck;
	var RichText             = wp.blockEditor.RichText;

	var PanelBody            = wp.components.PanelBody;
	var TextControl          = wp.components.TextControl;
	var TextareaControl      = wp.components.TextareaControl;
	var Button               = wp.components.Button;
	var SelectControl        = wp.components.SelectControl;
	var ToggleGroupControl   = wp.components.__experimentalToggleGroupControl;
	var ToggleGroupOption    = wp.components.__experimentalToggleGroupControlOption;

	var __                   = wp.i18n.__;

	/**
	 * Render a segmented control if ToggleGroupControl is available,
	 * otherwise fall back to SelectControl.
	 */
	function segmented( props ) {
		if ( ToggleGroupControl && ToggleGroupOption ) {
			return el(
				ToggleGroupControl,
				{
					label:    props.label,
					value:    props.value,
					onChange: props.onChange,
					isBlock:  true,
					__nextHasNoMarginBottom: true,
				},
				props.options.map( function ( opt ) {
					return el( ToggleGroupOption, {
						value: opt.value,
						label: opt.label,
						key:   opt.value,
					} );
				} )
			);
		}
		return el( SelectControl, {
			label:    props.label,
			value:    props.value,
			onChange: props.onChange,
			options:  props.options,
		} );
	}

	registerBlockType( 'author-box-citation/cite-author-box', {
		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;

			var layout       = attributes.layout       || 'horizontal';
			var avatarShape  = attributes.avatarShape  || 'round';
			var avatarSize   = attributes.avatarSize   || 'md';

			var rootClass = [
				'ck-abc',
				'ck-abc--' + layout,
				'ck-abc--avatar-' + avatarShape,
				'ck-abc--avatar-' + avatarSize,
			].join( ' ' );

			var blockProps = useBlockProps( { className: 'ck-abc-editor-wrap' } );

			/* ----- Media handlers ----- */
			var onSelectImage = function ( media ) {
				setAttributes( {
					image:   media && media.url ? media.url : '',
					imageId: media && media.id  ? media.id  : undefined,
				} );
			};
			var onRemoveImage = function () {
				setAttributes( { image: '', imageId: undefined } );
			};

			/* ----- Avatar element ----- */
			var avatarEl;
			if ( attributes.image ) {
				avatarEl = el( 'img', {
					src:       attributes.image,
					alt:       attributes.name || '',
					className: 'ck-abc__avatar-img',
				} );
			} else {
				var initials = ( attributes.name || '' ).trim().charAt( 0 ).toUpperCase();
				avatarEl = el(
					'span',
					{ className: 'ck-abc__avatar-fallback', 'aria-hidden': 'true' },
					initials || '?'
				);
			}

			/* ----- Sidebar: image picker ----- */
			var mediaButton = el(
				MediaUploadCheck,
				{},
				el( MediaUpload, {
					onSelect:     onSelectImage,
					allowedTypes: [ 'image' ],
					value:        attributes.imageId,
					render:       function ( obj ) {
						return el(
							Button,
							{
								variant: attributes.image ? 'secondary' : 'primary',
								onClick: obj.open,
							},
							attributes.image
								? __( 'Replace image', 'author-box-citation' )
								: __( 'Select image', 'author-box-citation' )
						);
					},
				} )
			);

			/* ----- Inspector (sidebar) ----- */
			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'Author', 'author-box-citation' ), initialOpen: true },
					el( TextControl, {
						label:    __( 'Name', 'author-box-citation' ),
						value:    attributes.name,
						onChange: function ( v ) { setAttributes( { name: v } ); },
					} ),
					el( TextControl, {
						label:    __( 'Tagline', 'author-box-citation' ),
						value:    attributes.tagline,
						onChange: function ( v ) { setAttributes( { tagline: v } ); },
						help:     __( 'Optional short tagline shown under the name.', 'author-box-citation' ),
					} ),
					el( TextareaControl, {
						label:    __( 'Description', 'author-box-citation' ),
						value:    attributes.description,
						onChange: function ( v ) { setAttributes( { description: v } ); },
					} ),
					el(
						'div',
						{ style: { marginTop: '12px' } },
						mediaButton
					),
					attributes.image && el(
						Button,
						{
							variant: 'link',
							isDestructive: true,
							onClick: onRemoveImage,
							style: { marginTop: '6px' },
						},
						__( 'Remove image', 'author-box-citation' )
					)
				),

				el(
					PanelBody,
					{ title: __( 'Layout', 'author-box-citation' ), initialOpen: true },

					segmented( {
						label:    __( 'Card layout', 'author-box-citation' ),
						value:    layout,
						onChange: function ( v ) { setAttributes( { layout: v || 'horizontal' } ); },
						options:  [
							{ value: 'horizontal', label: __( 'Horizontal', 'author-box-citation' ) },
							{ value: 'vertical',   label: __( 'Vertical',   'author-box-citation' ) },
						],
					} ),

					el( 'div', { style: { height: '14px' } } ),

					segmented( {
						label:    __( 'Image shape', 'author-box-citation' ),
						value:    avatarShape,
						onChange: function ( v ) { setAttributes( { avatarShape: v || 'round' } ); },
						options:  [
							{ value: 'round',  label: __( 'Round',  'author-box-citation' ) },
							{ value: 'square', label: __( 'Square', 'author-box-citation' ) },
						],
					} ),

					el( 'div', { style: { height: '14px' } } ),

					segmented( {
						label:    __( 'Image size', 'author-box-citation' ),
						value:    avatarSize,
						onChange: function ( v ) { setAttributes( { avatarSize: v || 'md' } ); },
						options:  [
							{ value: 'sm', label: __( 'Small',  'author-box-citation' ) },
							{ value: 'md', label: __( 'Medium', 'author-box-citation' ) },
							{ value: 'lg', label: __( 'Large',  'author-box-citation' ) },
						],
					} )
				)
			);

			/* ----- Preview ----- */
			var preview = el(
				'aside',
				{ className: rootClass },
				el(
					'div',
					{ className: 'ck-abc__eyebrow' },
					__( 'About the author', 'author-box-citation' )
				),
				el(
					'div',
					{ className: 'ck-abc__inner' },
					el( 'div', { className: 'ck-abc__avatar' }, avatarEl ),
					el(
						'div',
						{ className: 'ck-abc__body' },
						el( RichText, {
							tagName:        'h3',
							className:      'ck-abc__name',
							value:          attributes.name,
							onChange:       function ( v ) { setAttributes( { name: v } ); },
							placeholder:    __( 'Author name…', 'author-box-citation' ),
							allowedFormats: [],
						} ),
						el( RichText, {
							tagName:        'div',
							className:      'ck-abc__tagline',
							value:          attributes.tagline,
							onChange:       function ( v ) { setAttributes( { tagline: v } ); },
							placeholder:    __( 'Optional tagline…', 'author-box-citation' ),
							allowedFormats: [],
						} ),
						el( RichText, {
							tagName:        'div',
							className:      'ck-abc__description',
							value:          attributes.description,
							onChange:       function ( v ) { setAttributes( { description: v } ); },
							placeholder:    __( 'Short description about the author…', 'author-box-citation' ),
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
						} ),

						/* Cite toggle preview (non-functional in editor) */
						el(
							'div',
							{ className: 'ck-abc__cite-toggle', 'aria-hidden': 'true' },
							el( 'span', {}, __( 'Cite this article', 'author-box-citation' ) ),
							el(
								'svg',
								{
									className:   'ck-abc__cite-toggle-caret',
									viewBox:     '0 0 8 8',
									fill:        'none',
									'aria-hidden': 'true',
								},
								el( 'path', {
									d:               'M1.5 3 L4 5.5 L6.5 3',
									stroke:          'currentColor',
									strokeWidth:     '1.3',
									strokeLinecap:   'round',
									strokeLinejoin: 'round',
								} )
							)
						),

						/* Editor-only hint */
						el(
							'div',
							{ className: 'ck-abc__editor-hint' },
							__( 'Citation auto-generates from the post on the front end.', 'author-box-citation' )
						)
					)
				)
			);

			return el(
				Fragment,
				{},
				inspector,
				el( 'div', blockProps, preview )
			);
		},

		// Server-rendered on the front end.
		save: function () { return null; },
	} );
}( window.wp ) );
