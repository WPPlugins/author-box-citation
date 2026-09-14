/*!
 * Cite This Article — citation block editor script.
 * Vanilla wp.* globals; no build step required, matching the author box block.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var CheckboxControl = wp.components.CheckboxControl;
	var Notice = wp.components.Notice;
	var ServerSideRender = wp.serverSideRender;
	var __ = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };

	var STYLES = [
		{ key: 'house', label: __( 'House style', 'author-box-citation' ) },
		{ key: 'apa', label: __( 'APA', 'author-box-citation' ) },
		{ key: 'mla', label: __( 'MLA', 'author-box-citation' ) },
		{ key: 'chicago', label: __( 'Chicago', 'author-box-citation' ) },
		{ key: 'harvard', label: __( 'Harvard', 'author-box-citation' ) }
	];

	/**
	 * Toggle a style, preserving the order the editor picked them in — the
	 * first entry is the style that renders, matching style="chicago|apa|mla".
	 */
	function toggleStyle( current, key ) {
		var next = ( current || [] ).slice();
		var at = next.indexOf( key );
		if ( at > -1 ) {
			next.splice( at, 1 );
		} else {
			next.push( key );
		}
		return next;
	}

	registerBlockType( 'author-box-citation/cite-this-article', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps( { className: 'ck-abc-cite-editor-wrap' } );
			var styles = a.styles || [];
			var switcherAvailable = styles.length > 1;

			var stylePanel = el(
				PanelBody,
				{ title: __( 'Citation style', 'author-box-citation' ), initialOpen: true },
				el(
					'p',
					{ style: { fontSize: '12px', margin: '0 0 8px' } },
					__( 'Leave all unchecked to use the site default. The first style you check is the one readers see.', 'author-box-citation' )
				),
				STYLES.map( function ( style ) {
					var checked = styles.indexOf( style.key ) > -1;
					var position = checked ? styles.indexOf( style.key ) + 1 : null;
					return el( CheckboxControl, {
						key: style.key,
						label: checked && styles.length > 1 ? style.label + ' (' + position + ')' : style.label,
						checked: checked,
						onChange: function () {
							var next = toggleStyle( styles, style.key );
							set( {
								styles: next,
								styleSwitcher: next.length > 1 ? a.styleSwitcher : false
							} );
						}
					} );
				} ),
				el( ToggleControl, {
					label: __( 'Let readers switch styles', 'author-box-citation' ),
					checked: !! a.styleSwitcher && switcherAvailable,
					disabled: ! switcherAvailable,
					help: switcherAvailable
						? __( 'Shows style buttons inside the citation panel.', 'author-box-citation' )
						: __( 'Check two or more styles to enable this.', 'author-box-citation' ),
					onChange: function ( value ) { set( { styleSwitcher: value } ); }
				} )
			);

			var appearancePanel = el(
				PanelBody,
				{ title: __( 'Appearance', 'author-box-citation' ), initialOpen: true },
				el( SelectControl, {
					label: __( 'Display', 'author-box-citation' ),
					value: a.display,
					options: [
						{ label: __( 'Citation panel', 'author-box-citation' ), value: 'panel' },
						{ label: __( 'Plain text only', 'author-box-citation' ), value: 'text' }
					],
					onChange: function ( value ) { set( { display: value } ); }
				} ),
				'text' === a.display
					? null
					: el( SelectControl, {
						label: __( 'Toggle', 'author-box-citation' ),
						value: a.toggle,
						options: [
							{ label: __( 'Underlined label', 'author-box-citation' ), value: 'rule' },
							{ label: __( 'Boxed', 'author-box-citation' ), value: 'boxed' },
							{ label: __( 'Inline link', 'author-box-citation' ), value: 'inline' },
							{ label: __( 'Always open', 'author-box-citation' ), value: 'open' }
						],
						onChange: function ( value ) { set( { toggle: value } ); }
					} ),
				'text' === a.display
					? null
					: el( TextControl, {
						label: __( 'Toggle label', 'author-box-citation' ),
						value: a.label,
						placeholder: __( 'Cite this article', 'author-box-citation' ),
						onChange: function ( value ) { set( { label: value } ); }
					} ),
				'text' === a.display
					? null
					: el( ToggleControl, {
						label: __( 'Hide export links', 'author-box-citation' ),
						checked: !! a.hideExports,
						onChange: function ( value ) { set( { hideExports: value } ); }
					} )
			);

			var sourcePanel = el(
				PanelBody,
				{ title: __( 'What to cite', 'author-box-citation' ), initialOpen: false },
				el(
					'p',
					{ style: { fontSize: '12px', margin: '0 0 8px' } },
					__( 'Leave blank to cite this post. Fill any field to override just that part.', 'author-box-citation' )
				),
				el( TextControl, {
					label: __( 'Authors', 'author-box-citation' ),
					value: a.author,
					help: __( 'Separate multiple authors with |', 'author-box-citation' ),
					onChange: function ( value ) { set( { author: value } ); }
				} ),
				el( SelectControl, {
					label: __( 'Author type', 'author-box-citation' ),
					value: a.authorType,
					options: [
						{ label: __( 'People', 'author-box-citation' ), value: 'person' },
						{ label: __( 'Organization', 'author-box-citation' ), value: 'organization' }
					],
					help: __( 'Organizations are never inverted or shortened to initials.', 'author-box-citation' ),
					onChange: function ( value ) { set( { authorType: value } ); }
				} ),
				el( TextControl, {
					label: __( 'Title', 'author-box-citation' ),
					value: a.citationTitle,
					onChange: function ( value ) { set( { citationTitle: value } ); }
				} ),
				el( TextControl, {
					label: __( 'URL', 'author-box-citation' ),
					type: 'url',
					value: a.citationUrl,
					onChange: function ( value ) { set( { citationUrl: value } ); }
				} ),
				el( TextControl, {
					label: __( 'Published', 'author-box-citation' ),
					value: a.published,
					placeholder: 'YYYY-MM-DD',
					help: __( 'A full date or a bare year.', 'author-box-citation' ),
					onChange: function ( value ) { set( { published: value } ); }
				} ),
				el( TextControl, {
					label: __( 'Site name', 'author-box-citation' ),
					value: a.site,
					onChange: function ( value ) { set( { site: value } ); }
				} )
			);

			var preview = ServerSideRender
				? el( ServerSideRender, {
					block: 'author-box-citation/cite-this-article',
					attributes: a
				} )
				: el(
					'div',
					{ className: 'ck-abc-cite-editor-empty' },
					__( 'Cite this article — the citation renders on the front end.', 'author-box-citation' )
				);

			return el(
				Fragment,
				null,
				el( InspectorControls, null, appearancePanel, stylePanel, sourcePanel ),
				el(
					'div',
					blockProps,
					'text' === a.display && a.styleSwitcher
						? el(
							Notice,
							{ status: 'warning', isDismissible: false },
							__( 'Plain text mode has no panel, so the style switcher is not shown.', 'author-box-citation' )
						)
						: null,
					preview
				)
			);
		},

		save: function () {
			return null;
		}
	} );
} )( window.wp );
