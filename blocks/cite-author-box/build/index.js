/*!
 * Author Box with Citation — block editor script.
 * Uses wp.* globals (no build step required).
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType      = wp.blocks.registerBlockType;
	var el                     = wp.element.createElement;
	var Fragment               = wp.element.Fragment;
	var useBlockProps          = wp.blockEditor.useBlockProps;
	var InspectorControls      = wp.blockEditor.InspectorControls;
	var MediaUpload            = wp.blockEditor.MediaUpload;
	var MediaUploadCheck       = wp.blockEditor.MediaUploadCheck;
	var RichText               = wp.blockEditor.RichText;
	var PanelBody              = wp.components.PanelBody;
	var TextControl            = wp.components.TextControl;
	var TextareaControl        = wp.components.TextareaControl;
	var Button                 = wp.components.Button;
	var __                     = wp.i18n.__;

	registerBlockType( 'author-box-citation/cite-author-box', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps( { className: 'abc-editor-wrap' } );

			var onSelectImage = function ( media ) {
				setAttributes( {
					image: media && media.url ? media.url : '',
					imageId: media && media.id ? media.id : undefined,
				} );
			};

			var onRemoveImage = function () {
				setAttributes( { image: '', imageId: undefined } );
			};

			var avatar = attributes.image
				? el( 'img', {
					src: attributes.image,
					alt: attributes.name || '',
					className: 'abc-avatar-img',
				} )
				: el( 'span', { className: 'abc-avatar-fallback', 'aria-hidden': 'true' },
					( attributes.name || '?' ).trim().charAt( 0 ).toUpperCase() || '?'
				);

			var mediaButton = el(
				MediaUploadCheck,
				{},
				el( MediaUpload, {
					onSelect: onSelectImage,
					allowedTypes: [ 'image' ],
					value: attributes.imageId,
					render: function ( obj ) {
						return el(
							Button,
							{
								variant: attributes.image ? 'secondary' : 'primary',
								onClick: obj.open,
							},
							attributes.image ? __( 'Replace image', 'author-box-citation' ) : __( 'Select image', 'author-box-citation' )
						);
					},
				} )
			);

			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'Author', 'author-box-citation' ), initialOpen: true },
					el( TextControl, {
						label: __( 'Name', 'author-box-citation' ),
						value: attributes.name,
						onChange: function ( v ) { setAttributes( { name: v } ); },
					} ),
					el( TextControl, {
						label: __( 'Tagline', 'author-box-citation' ),
						value: attributes.tagline,
						onChange: function ( v ) { setAttributes( { tagline: v } ); },
						help: __( 'Optional short tagline shown under the name.', 'author-box-citation' ),
					} ),
					el( TextareaControl, {
						label: __( 'Description', 'author-box-citation' ),
						value: attributes.description,
						onChange: function ( v ) { setAttributes( { description: v } ); },
					} ),
					el( 'div', { style: { marginTop: '12px' } }, mediaButton ),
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
				)
			);

			var preview = el(
				'aside',
				{ className: 'abc-box' },
				el(
					'div',
					{ className: 'abc-box__inner' },
					el( 'div', { className: 'abc-avatar' }, avatar ),
					el(
						'div',
						{ className: 'abc-body' },
						el( RichText, {
							tagName: 'h3',
							className: 'abc-name',
							value: attributes.name,
							onChange: function ( v ) { setAttributes( { name: v } ); },
							placeholder: __( 'Author name…', 'author-box-citation' ),
							allowedFormats: [],
						} ),
						el( RichText, {
							tagName: 'div',
							className: 'abc-tagline',
							value: attributes.tagline,
							onChange: function ( v ) { setAttributes( { tagline: v } ); },
							placeholder: __( 'Optional tagline…', 'author-box-citation' ),
							allowedFormats: [],
						} ),
						el( RichText, {
							tagName: 'div',
							className: 'abc-description',
							value: attributes.description,
							onChange: function ( v ) { setAttributes( { description: v } ); },
							placeholder: __( 'Short description about the author…', 'author-box-citation' ),
							allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ],
						} ),
						el(
							'div',
							{ className: 'abc-cite-toggle', 'aria-hidden': 'true' },
							el( 'span', { className: 'abc-cite-toggle__label' },
								__( 'Cite this article', 'author-box-citation' )
							)
						),
						el(
							'div',
							{ className: 'abc-editor-hint' },
							__( 'Citation auto-generates from the post on the front end.', 'author-box-citation' )
						)
					)
				)
			);

			return el( Fragment, {}, inspector, el( 'div', blockProps, preview ) );
		},

		// Server-rendered on the front end. No save output (render_callback handles it).
		save: function () { return null; },
	} );
}( window.wp ) );
