
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wp.components || ! wp.data || ! wp.coreData ) {
		return;
	}

	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! Panel ) {
		return;
	}

	var cfg = window.CITEKIT_ABC_DETAILS || {};
	var PREFIX = cfg.prefix || '_citekit_abc_cite_';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var useSelect = wp.data.useSelect;
	var useEntityProp = wp.coreData.useEntityProp;
	var apiFetch = wp.apiFetch;
	var __ = ( wp.i18n && wp.i18n.__ ) ? wp.i18n.__ : function ( s ) { return s; };

	function CitationDetails() {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				type: editor ? editor.getCurrentPostType() : '',
				id: editor ? editor.getCurrentPostId() : 0
			};
		}, [] );

		var entity = useEntityProp( 'postType', post.type, 'meta' );
		var meta = entity[ 0 ] || {};
		var setMeta = entity[ 1 ];

		var preview = useState( '' );
		var previewText = preview[ 0 ];
		var setPreview = preview[ 1 ];
		var styleState = useState( '' );
		var styleLabel = styleState[ 0 ];
		var setStyleLabel = styleState[ 1 ];

		function value( field ) {
			var raw = meta[ PREFIX + field ];
			return ( typeof raw === 'string' ) ? raw : '';
		}

		function set( field, next ) {
			var patch = {};
			patch[ PREFIX + field ] = next;
			setMeta( patch );
		}

		var storedNoDate = value( 'no_date' );
		var noDate = storedNoDate === '' ? !! cfg.isPage : storedNoDate === '1';

		var author = value( 'author' );
		var authorType = value( 'author_type' );
		var title = value( 'title' );
		var published = value( 'published' );
		var site = value( 'site' );

		useEffect( function () {
			if ( ! post.id || ! apiFetch ) {
				return;
			}
			var cancelled = false;
			var timer = window.setTimeout( function () {
				apiFetch( {
					path: '/cite-this-article/v1/citation-preview/' + post.id,
					method: 'POST',
					data: {
						author: author,
						author_type: authorType,
						title: title,
						published: published,
						no_date: noDate ? '1' : '0',
						site: site
					}
				} ).then( function ( res ) {
					if ( ! cancelled && res && res.citation ) {
						setPreview( res.citation );
						setStyleLabel( res.style || '' );
					}
				} ).catch( function () {
					if ( ! cancelled ) {
						setPreview( '' );
					}
				} );
			}, 500 );

			return function () {
				cancelled = true;
				window.clearTimeout( timer );
			};
		}, [ post.id, author, authorType, title, published, noDate, site ] );

		var autoLabel = cfg.isPage
			? __( 'Automatic (organization)', 'author-box-citation' )
			: __( 'Automatic', 'author-box-citation' );

		// Each control sits in its own wrapper so spacing does not depend on
		// Gutenberg's internal markup, which changes between WordPress versions.
		function field( key, control ) {
			return el( 'div', { key: key, className: 'citekit-abc-citation-details__field' }, control );
		}

		return el(
			Panel,
			{
				name: 'citekit-abc-citation-details',
				title: __( 'Cite This Article – Citation details', 'author-box-citation' ),
				className: 'citekit-abc-citation-details'
			},
			el(
				'p',
				{ className: 'citekit-abc-citation-details__intro' },
				__( 'How Cite This Article cites this page. Leave a field empty to use what the site already knows.', 'author-box-citation' )
			),
			authorType === 'none' ? null : field( 'author', el( TextareaControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Author(s)', 'author-box-citation' ),
				help: __( 'One per line, or separated by |. Leave empty to use the post’s own author.', 'author-box-citation' ),
				rows: 2,
				value: author,
				placeholder: cfg.isPage ? ( cfg.siteName || '' ) : '',
				onChange: function ( next ) { set( 'author', next ); }
			} ) ),
			field( 'author_type', el( SelectControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Author type', 'author-box-citation' ),
				help: __( 'Organizations are cited whole, never inverted or shortened to initials. No author cites the title first.', 'author-box-citation' ),
				value: authorType,
				options: [
					{ label: autoLabel, value: '' },
					{ label: __( 'Person', 'author-box-citation' ), value: 'person' },
					{ label: __( 'Organization', 'author-box-citation' ), value: 'organization' },
					{ label: __( 'No author', 'author-box-citation' ), value: 'none' }
				],
				onChange: function ( next ) { set( 'author_type', next ); }
			} ) ),
			field( 'title', el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Title', 'author-box-citation' ),
				value: title,
				placeholder: __( 'The page title', 'author-box-citation' ),
				onChange: function ( next ) { set( 'title', next ); }
			} ) ),
			el(
				'div',
				{ key: 'no_date', className: 'citekit-abc-citation-details__field citekit-abc-citation-details__toggle' },
				el( ToggleControl, {
					__nextHasNoMarginBottom: true,
					label: __( 'No date', 'author-box-citation' ),
					checked: noDate,
					onChange: function ( next ) { set( 'no_date', next ? '1' : '0' ); }
				} ),
				el(
					'p',
					{ className: 'citekit-abc-citation-details__help' },
					__( 'Cite as n.d., for a page that carries no publication date.', 'author-box-citation' )
				)
			),
			noDate ? null : field( 'published', el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Published', 'author-box-citation' ),
				help: __( 'YYYY-MM-DD, or a year on its own. Empty uses the publication date.', 'author-box-citation' ),
				value: published,
				placeholder: 'YYYY-MM-DD',
				onChange: function ( next ) { set( 'published', next ); }
			} ) ),
			field( 'site', el( TextControl, {
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
				label: __( 'Site name', 'author-box-citation' ),
				value: site,
				placeholder: cfg.siteName || '',
				onChange: function ( next ) { set( 'site', next ); }
			} ) ),
			previewText ? el(
				'div',
				{ className: 'citekit-abc-citation-details__preview' },
				el(
					'span',
					{ className: 'citekit-abc-citation-details__preview-label' },
					styleLabel
						? __( 'Preview', 'author-box-citation' ) + ' · ' + styleLabel
						: __( 'Preview', 'author-box-citation' )
				),
				el( 'p', null, previewText )
			) : null
		);
	}

	wp.plugins.registerPlugin( 'citekit-abc-citation-details', {
		render: CitationDetails
	} );
}( window.wp ) );
