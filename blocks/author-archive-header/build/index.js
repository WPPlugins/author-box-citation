/*!
 * Cite This Article — Author Archive Header block editor script.
 * Vanilla wp.* globals; no build step required, matching the other blocks.
 *
 * The preview is real front-end output. In the Site Editor there's no
 * archive being viewed, so the server previews the signed-in user's profile.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.serverSideRender ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var ServerSideRender = wp.serverSideRender;
	var __ = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };

	wp.blocks.registerBlockType( 'author-box-citation/author-archive-header', {
		edit: function ( props ) {
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Heading', 'author-box-citation' ) },
						el( SelectControl, {
							label: __( 'Author name heading level', 'author-box-citation' ),
							help: __( 'Use H1 when this block replaces the page title. Use H2 when the template keeps its own title above it.', 'author-box-citation' ),
							value: String( props.attributes.level || 1 ),
							options: [
								{ label: 'H1', value: '1' },
								{ label: 'H2', value: '2' },
								{ label: 'H3', value: '3' },
							],
							onChange: function ( v ) {
								props.setAttributes( { level: parseInt( v, 10 ) } );
							},
						} )
					)
				),
				el(
					'div',
					useBlockProps(),
					el( ServerSideRender, {
						block: 'author-box-citation/author-archive-header',
						attributes: props.attributes,
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
