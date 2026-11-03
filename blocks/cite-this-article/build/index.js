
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
	var TextareaControl = wp.components.TextareaControl;
	var ServerSideRender = wp.serverSideRender;
	var __ = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };

	var STYLES = [
		{ key: 'web-native', label: __( 'Web-Native', 'author-box-citation' ) },
		{ key: 'apa', label: __( 'APA', 'author-box-citation' ) },
		{ key: 'mla', label: __( 'MLA', 'author-box-citation' ) },
		{ key: 'chicago', label: __( 'Chicago', 'author-box-citation' ) },
		{ key: 'harvard', label: __( 'Harvard', 'author-box-citation' ) }
	];

	var TEMPLATE_DATA = ( window.CITEKIT_ABC_TEMPLATES && typeof window.CITEKIT_ABC_TEMPLATES === 'object' ) ? window.CITEKIT_ABC_TEMPLATES : null;
	var TEMPLATES = TEMPLATE_DATA && Array.isArray( TEMPLATE_DATA.templates ) ? TEMPLATE_DATA.templates : [];

	var INHERIT_HELP = {
		post_title: __( 'Left empty, this post’s title is used.', 'author-box-citation' ),
		post_url: __( 'Left empty, this post’s URL is used.', 'author-box-citation' ),
		post_date: __( 'Left empty, this post’s publication date is used.', 'author-box-citation' ),
		post_year: __( 'Left empty, this post’s publication year is used.', 'author-box-citation' ),
		post_authors: __( 'Left empty, this post’s authors are used.', 'author-box-citation' ),
		site_name: __( 'Left empty, the site name is used.', 'author-box-citation' )
	};

	function findTemplate( ref ) {
		if ( ! ref ) { return null; }
		for ( var i = 0; i < TEMPLATES.length; i++ ) {
			if ( TEMPLATES[ i ].id === ref || TEMPLATES[ i ].slug === ref ) { return TEMPLATES[ i ]; }
		}
		return null;
	}

	function fieldControl( field, values, onChange ) {
		var value = values && typeof values[ field.key ] === 'string' ? values[ field.key ] : '';
		var help = [];
		if ( field.help ) { help.push( field.help ); }
		if ( field.inherit && INHERIT_HELP[ field.inherit ] ) { help.push( INHERIT_HELP[ field.inherit ] ); }
		if ( field.default ) { help.push( __( 'Default:', 'author-box-citation' ) + ' ' + field.default ); }
		if ( field.type === 'date' ) { help.push( __( 'YYYY, YYYY-MM or YYYY-MM-DD', 'author-box-citation' ) ); }

		var props = {
			key: field.key,
			label: field.label + ( field.required ? ' *' : '' ),
			value: value,
			help: help.join( ' ' ),
			onChange: function ( next ) { onChange( field.key, next ); }
		};
		if ( field.type === 'url' ) { props.type = 'url'; }
		if ( field.type === 'number' ) { props.inputMode = 'decimal'; }
		if ( field.type === 'date' ) { props.placeholder = 'YYYY-MM-DD'; }

		if ( TextareaControl && field.type === 'text' && value.length > 80 ) {
			return el( TextareaControl, props );
		}
		return el( TextControl, props );
	}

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
			var usingTemplate = !! a.template;
			var template = findTemplate( a.template );
			var values = ( a.templateValues && typeof a.templateValues === 'object' ) ? a.templateValues : {};

			var citePanel = null;
			var templateNotice = null;

			if ( TEMPLATE_DATA && TEMPLATE_DATA.unlocked ) {
				var options = [ { label: __( 'This article', 'author-box-citation' ), value: '' } ];
				TEMPLATES.forEach( function ( t ) { options.push( { label: t.name, value: t.id } ); } );
				if ( usingTemplate && ! template ) {
					options.push( { label: __( 'Deleted template', 'author-box-citation' ) + ' (' + ( a.templateSlug || a.template ) + ')', value: a.template } );
				}

				var children = [
					el( SelectControl, {
						key: 'which',
						label: __( 'What this cites', 'author-box-citation' ),
						value: a.template || '',
						options: options,
						help: usingTemplate
							? __( 'Cites the object described below, not this article.', 'author-box-citation' )
							: ( TEMPLATES.length ? __( 'Choose a publisher template to cite a photograph, dataset or other object.', 'author-box-citation' ) : __( 'No publisher templates yet.', 'author-box-citation' ) ),
						onChange: function ( next ) {
							var t = findTemplate( next );
							var kept = {};
							if ( t ) {
								t.fields.forEach( function ( f ) {
									if ( typeof values[ f.key ] === 'string' ) { kept[ f.key ] = values[ f.key ]; }
								} );
							}
							set( { template: next, templateSlug: t ? t.slug : '', templateValues: kept } );
						}
					} )
				];
				if ( template ) {
					if ( template.description ) {
						children.push( el( 'p', { key: 'desc', style: { fontSize: '13px', margin: '0 0 12px' } }, template.description ) );
					}
					template.fields.forEach( function ( field ) {
						children.push( fieldControl( field, values, function ( key, next ) {
							var copy = {};
							Object.keys( values ).forEach( function ( k ) { copy[ k ] = values[ k ]; } );
							if ( next === '' ) { delete copy[ key ]; } else { copy[ key ] = next; }
							set( { templateValues: copy, templateSlug: template.slug } );
						} ) );
					} );
				}
				if ( TEMPLATE_DATA.manageUrl ) {
					children.push( el( 'p', { key: 'manage', style: { fontSize: '13px', margin: '8px 0 0' } },
						el( 'a', { href: TEMPLATE_DATA.manageUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'Manage citation templates', 'author-box-citation' ) )
					) );
				}
				citePanel = el( PanelBody, { title: __( 'Citation', 'author-box-citation' ), initialOpen: true }, children );

				if ( usingTemplate && ! template ) {
					templateNotice = el( Notice, { status: 'warning', isDismissible: false },
						__( 'The citation template used here has been deleted. Readers see nothing until you choose another template or restore it.', 'author-box-citation' ) );
				}
			} else if ( usingTemplate ) {
				templateNotice = el( Notice, { status: 'info', isDismissible: false },
					__( 'This block uses a publisher citation template. Its values are kept, and editing them needs Cite This Article Premium.', 'author-box-citation' ) );
			}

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
						placeholder: usingTemplate ? ( template && template.label ? template.label : __( 'Citation', 'author-box-citation' ) ) : __( 'Cite this article', 'author-box-citation' ),
						onChange: function ( value ) { set( { label: value } ); }
					} ),
				'text' === a.display || usingTemplate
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
				'none' === a.authorType ? null : el( TextControl, {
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
						{ label: __( 'Organization', 'author-box-citation' ), value: 'organization' },
						{ label: __( 'No author', 'author-box-citation' ), value: 'none' }
					],
					help: __( 'Organizations are never inverted or shortened to initials. No author cites the title first.', 'author-box-citation' ),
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
				el( InspectorControls, null, citePanel, appearancePanel, usingTemplate ? null : stylePanel, usingTemplate ? null : sourcePanel ),
				el(
					'div',
					blockProps,
					templateNotice,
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
