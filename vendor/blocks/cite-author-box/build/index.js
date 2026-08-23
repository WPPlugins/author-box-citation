/*!
 * Cite This Article ~ Author Box — block editor script.
 * Vanilla wp.* globals; no build step required.
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var apiFetch = wp.apiFetch;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var MediaUpload = wp.blockEditor.MediaUpload;
	var MediaUploadCheck = wp.blockEditor.MediaUploadCheck;
	var RichText = wp.blockEditor.RichText;

	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var Button = wp.components.Button;
	var SelectControl = wp.components.SelectControl;
	var ToggleGroupControl = wp.components.__experimentalToggleGroupControl;
	var ToggleGroupOption = wp.components.__experimentalToggleGroupControlOption;
	var __ = wp.i18n.__;

	function segmented( props ) {
		if ( ToggleGroupControl && ToggleGroupOption ) {
			return el(
				ToggleGroupControl,
				{
					label: props.label,
					value: props.value,
					onChange: props.onChange,
					isBlock: true,
					__nextHasNoMarginBottom: true,
				},
				props.options.map( function ( opt ) {
					return el( ToggleGroupOption, { value: opt.value, label: opt.label, key: opt.value } );
				} )
			);
		}
		return el( SelectControl, {
			label: props.label,
			value: props.value,
			onChange: props.onChange,
			options: props.options,
		} );
	}

	function parseAuthors( raw ) {
		if ( ! raw ) {
			return [];
		}
		return raw.split( /(?:\r\n|\r|\n|\||;)+/ ).map( function ( name ) {
			return name.trim();
		} ).filter( Boolean );
	}

	function initials( name ) {
		var parts = ( name || '' ).trim().split( /\s+/ ).filter( Boolean );
		if ( ! parts.length ) {
			return '?';
		}
		return parts.slice( 0, 2 ).map( function ( part ) { return part.charAt( 0 ).toUpperCase(); } ).join( '' );
	}

	function avatarPreview( name, url ) {
		if ( url ) {
			return el( 'img', { src: url, alt: name || '', className: 'ck-abc__avatar-img' } );
		}
		return el( 'span', { className: 'ck-abc__avatar-fallback', 'aria-hidden': 'true' }, initials( name ) );
	}

	registerBlockType( 'author-box-citation/cite-author-box', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var layout = attributes.layout || 'horizontal';
			var authorLayout = attributes.authorLayout || 'combined';
			var imageMode = attributes.imageMode || 'single';
			var avatarShape = attributes.avatarShape || 'round';
			var avatarSize = attributes.avatarSize || 'md';
			var manualAuthors = parseAuthors( attributes.citationAuthors || '' );
			var authorImages = Array.isArray( attributes.authorImages ) ? attributes.authorImages.slice() : [];
			var authorDescriptions = attributes.authorDescriptions && typeof attributes.authorDescriptions === 'object'
				? Object.assign( {}, attributes.authorDescriptions )
				: {};
			var automaticState = useState( [] );
			var automaticAuthors = automaticState[ 0 ];
			var setAutomaticAuthors = automaticState[ 1 ];
			var loadingState = useState( false );
			var automaticAuthorsLoading = loadingState[ 0 ];
			var setAutomaticAuthorsLoading = loadingState[ 1 ];
			var postId = 0;

			if ( wp.data && wp.data.select ) {
				var editorStore = wp.data.select( 'core/editor' );
				postId = editorStore && editorStore.getCurrentPostId ? editorStore.getCurrentPostId() : 0;
			}

			useEffect( function () {
				var active = true;

				if ( manualAuthors.length || ! postId || ! apiFetch ) {
					setAutomaticAuthors( [] );
					setAutomaticAuthorsLoading( false );
					return function () { active = false; };
				}

				setAutomaticAuthorsLoading( true );
				apiFetch( { path: '/cite-this-article/v1/authors/' + postId } )
					.then( function ( authors ) {
						if ( ! active ) {
							return;
						}
						setAutomaticAuthors( Array.isArray( authors ) ? authors : [] );
						setAutomaticAuthorsLoading( false );
					} )
					.catch( function () {
						if ( active ) {
							setAutomaticAuthors( [] );
							setAutomaticAuthorsLoading( false );
						}
					} );

				return function () { active = false; };
			}, [ postId, attributes.citationAuthors ] );

			var editorAuthors = manualAuthors.length
				? manualAuthors.map( function ( name, index ) {
					return {
						display_name: name,
						description: '',
						avatar: authorImages[ index ] || '',
						source: 'manual',
					};
				} )
				: automaticAuthors;

			if ( authorLayout === 'combined' && imageMode === 'individual' ) {
				imageMode = 'single';
			}
			if ( authorLayout === 'individual' && imageMode === 'single' ) {
				imageMode = 'individual';
			}

			var rootClass = [
				'ck-abc',
				'ck-abc--' + layout,
				'ck-abc--authors-' + authorLayout,
				'ck-abc--images-' + imageMode,
				'ck-abc--avatar-' + avatarShape,
				'ck-abc--avatar-' + avatarSize,
			].join( ' ' );
			var blockProps = useBlockProps( { className: 'ck-abc-editor-wrap' } );

			function onSelectGroupImage( media ) {
				setAttributes( {
					image: media && media.url ? media.url : '',
					imageId: media && media.id ? media.id : undefined,
				} );
			}

			function setAuthorImage( index, media ) {
				var next = authorImages.slice();
				next[ index ] = media && media.url ? media.url : '';
				setAttributes( { authorImages: next } );
			}

			function removeAuthorImage( index ) {
				var next = authorImages.slice();
				next[ index ] = '';
				setAttributes( { authorImages: next } );
			}

			function setAuthorDescription( authorName, value ) {
				var next = Object.assign( {}, authorDescriptions );
				if ( value && value.trim() ) {
					next[ authorName ] = value;
				} else {
					delete next[ authorName ];
				}
				setAttributes( { authorDescriptions: next } );
			}

			var groupImageControls = null;
			if ( authorLayout === 'combined' && imageMode === 'single' ) {
				groupImageControls = el(
					'div',
					{ className: 'ck-abc-editor-media-control' },
					el(
						MediaUploadCheck,
						{},
						el( MediaUpload, {
							onSelect: onSelectGroupImage,
							allowedTypes: [ 'image' ],
							value: attributes.imageId,
							render: function ( obj ) {
								return el( Button, { variant: attributes.image ? 'secondary' : 'primary', onClick: obj.open },
									attributes.image ? __( 'Replace group image', 'author-box-citation' ) : __( 'Select group image', 'author-box-citation' )
								);
							},
						} )
					),
					attributes.image && el( Button, {
						variant: 'link', isDestructive: true,
						onClick: function () { setAttributes( { image: '', imageId: undefined } ); },
					}, __( 'Remove group image', 'author-box-citation' ) ),
					el( 'p', { className: 'components-base-control__help' },
						__( 'For multi-author posts, a single image is shown only when you select one explicitly. The first author’s avatar is not used as a group image.', 'author-box-citation' )
					)
				);
			}

			var individualImageControls = null;
			if ( authorLayout === 'individual' && imageMode === 'individual' ) {
				if ( manualAuthors.length ) {
					individualImageControls = el(
						'div',
						{ className: 'ck-abc-editor-author-images' },
						el( 'p', { className: 'components-base-control__help' }, __( 'Optional manual image overrides. Images follow the author order above.', 'author-box-citation' ) ),
						manualAuthors.map( function ( author, index ) {
							return el(
								'div',
								{ className: 'ck-abc-editor-author-image-row', key: author + '-' + index },
								el( 'div', { className: 'ck-abc-editor-author-image-thumb' }, avatarPreview( author, authorImages[ index ] || '' ) ),
								el( 'div', { className: 'ck-abc-editor-author-image-actions' },
									el( 'strong', {}, author ),
									el( MediaUploadCheck, {}, el( MediaUpload, {
										onSelect: function ( media ) { setAuthorImage( index, media ); },
										allowedTypes: [ 'image' ],
										render: function ( obj ) {
											return el( Button, { variant: 'secondary', onClick: obj.open, size: 'compact' },
												authorImages[ index ] ? __( 'Replace', 'author-box-citation' ) : __( 'Select image', 'author-box-citation' )
											);
										},
									} ) ),
									authorImages[ index ] && el( Button, { variant: 'link', isDestructive: true, onClick: function () { removeAuthorImage( index ); } }, __( 'Remove', 'author-box-citation' ) )
								)
							);
						} )
					);
				} else {
					individualImageControls = el( 'p', { className: 'components-base-control__help' },
						__( 'Automatic authors use their WordPress or Co-Authors Plus profile avatars on the front end. Enter manual citation authors above only when you want to override the article’s author source.', 'author-box-citation' )
					);
				}
			}

			var inspector = el(
				InspectorControls,
				{},
				el(
					PanelBody,
					{ title: __( 'Author presentation', 'author-box-citation' ), initialOpen: true },
					segmented( {
						label: __( 'Author layout', 'author-box-citation' ),
						value: authorLayout,
						onChange: function ( value ) {
							value = value || 'combined';
							setAttributes( {
								authorLayout: value,
								imageMode: value === 'individual' ? ( imageMode === 'none' ? 'none' : 'individual' ) : ( imageMode === 'none' ? 'none' : 'single' ),
							} );
						},
						options: [
							{ value: 'combined', label: __( 'Combined', 'author-box-citation' ) },
							{ value: 'individual', label: __( 'Individual', 'author-box-citation' ) },
						],
					} ),
					el( 'div', { style: { height: '14px' } } ),
					segmented( {
						label: __( 'Images', 'author-box-citation' ),
						value: imageMode,
						onChange: function ( value ) { setAttributes( { imageMode: value || ( authorLayout === 'individual' ? 'individual' : 'single' ) } ); },
						options: authorLayout === 'individual'
							? [ { value: 'individual', label: __( 'Individual', 'author-box-citation' ) }, { value: 'none', label: __( 'None', 'author-box-citation' ) } ]
							: [ { value: 'single', label: __( 'Single', 'author-box-citation' ) }, { value: 'none', label: __( 'None', 'author-box-citation' ) } ],
					} ),
					groupImageControls,
					individualImageControls
				),

				el(
					PanelBody,
					{ title: __( 'Citation authors', 'author-box-citation' ), initialOpen: false },
					el( TextareaControl, {
						label: __( 'Manual citation authors', 'author-box-citation' ),
						value: attributes.citationAuthors || '',
						onChange: function ( value ) { setAttributes( { citationAuthors: value } ); },
						help: __( 'Optional. Enter one author per line. Leave blank to use Co-Authors Plus automatically when available, otherwise the WordPress post author.', 'author-box-citation' ),
					} )
				),

				authorLayout === 'combined' && el(
					PanelBody,
					{ title: __( 'Combined author content', 'author-box-citation' ), initialOpen: true },
					el( TextControl, {
						label: __( 'Display name', 'author-box-citation' ),
						value: attributes.name,
						onChange: function ( value ) { setAttributes( { name: value } ); },
						help: __( 'Leave blank to display the resolved article author names automatically.', 'author-box-citation' ),
					} ),
					el( TextControl, {
						label: __( 'Tagline', 'author-box-citation' ),
						value: attributes.tagline,
						onChange: function ( value ) { setAttributes( { tagline: value } ); },
					} ),
					el( TextareaControl, {
						label: __( 'Description', 'author-box-citation' ),
						value: attributes.description,
						onChange: function ( value ) { setAttributes( { description: value } ); },
					} )
				),

				authorLayout === 'individual' && el(
					PanelBody,
					{ title: __( 'Individual author content', 'author-box-citation' ), initialOpen: true },
					el( 'p', {}, __( 'Individual mode uses each resolved author’s own content. WordPress author bios and Co-Authors Plus guest-author descriptions are loaded automatically when available.', 'author-box-citation' ) ),
					el( 'div', { className: 'ck-abc-editor-content-section' },
						el( 'strong', {}, __( 'Automatic content', 'author-box-citation' ) ),
						el( 'p', { className: 'components-base-control__help' }, __( 'The author profile description is used by default. You do not need to copy profile bios into this block.', 'author-box-citation' ) )
					),
					el( 'div', { className: 'ck-abc-editor-content-section ck-abc-editor-description-overrides' },
						el( 'strong', {}, __( 'Manual Description Override', 'author-box-citation' ) ),
						el( 'p', { className: 'components-base-control__help' }, __( 'Optionally replace an author’s profile description for this article. Leave a field blank to use the existing WordPress or Co-Authors Plus description.', 'author-box-citation' ) ),
						automaticAuthorsLoading && ! manualAuthors.length && el( 'p', { className: 'components-base-control__help' }, __( 'Loading article authors…', 'author-box-citation' ) ),
						! automaticAuthorsLoading && ! editorAuthors.length && el( 'p', { className: 'components-base-control__help' }, __( 'No article authors could be resolved for this post yet.', 'author-box-citation' ) ),
						editorAuthors.map( function ( author, index ) {
							var authorName = author.display_name || ( __( 'Author', 'author-box-citation' ) + ' ' + ( index + 1 ) );
							var automaticDescription = author.description || '';
							return el( TextareaControl, {
								key: authorName + '-description-' + index,
								label: authorName,
								value: authorDescriptions[ authorName ] || '',
								onChange: function ( value ) { setAuthorDescription( authorName, value ); },
								placeholder: automaticDescription
									? __( 'Using automatic profile description. Enter text to override it for this article.', 'author-box-citation' )
									: __( 'Optional description for this author…', 'author-box-citation' ),
								help: author.source === 'manual'
									? __( 'This is a manually entered author, so an empty field displays no description.', 'author-box-citation' )
									: ( automaticDescription ? __( 'Blank = use the automatic profile description.', 'author-box-citation' ) : __( 'No automatic profile description is currently available.', 'author-box-citation' ) ),
							} );
						} )
					)
				),

				el(
					PanelBody,
					{ title: __( 'Style', 'author-box-citation' ), initialOpen: false },
					segmented( {
						label: __( 'Card orientation', 'author-box-citation' ), value: layout,
						onChange: function ( value ) { setAttributes( { layout: value || 'horizontal' } ); },
						options: [ { value: 'horizontal', label: __( 'Horizontal', 'author-box-citation' ) }, { value: 'vertical', label: __( 'Vertical', 'author-box-citation' ) } ],
					} ),
					el( 'div', { style: { height: '14px' } } ),
					segmented( {
						label: __( 'Image shape', 'author-box-citation' ), value: avatarShape,
						onChange: function ( value ) { setAttributes( { avatarShape: value || 'round' } ); },
						options: [ { value: 'round', label: __( 'Round', 'author-box-citation' ) }, { value: 'square', label: __( 'Square', 'author-box-citation' ) } ],
					} ),
					el( 'div', { style: { height: '14px' } } ),
					segmented( {
						label: __( 'Image size', 'author-box-citation' ), value: avatarSize,
						onChange: function ( value ) { setAttributes( { avatarSize: value || 'md' } ); },
						options: [ { value: 'sm', label: __( 'Small', 'author-box-citation' ) }, { value: 'md', label: __( 'Medium', 'author-box-citation' ) }, { value: 'lg', label: __( 'Large', 'author-box-citation' ) } ],
					} )
				)
			);

			var citePreview = el(
				'div',
				{ className: 'ck-abc__cite-toggle', 'aria-hidden': 'true' },
				el( 'span', {}, __( 'Cite this article', 'author-box-citation' ) ),
				el( 'svg', { className: 'ck-abc__cite-toggle-caret', viewBox: '0 0 8 8', fill: 'none', 'aria-hidden': 'true' },
					el( 'path', { d: 'M1.5 3 L4 5.5 L6.5 3', stroke: 'currentColor', strokeWidth: '1.3', strokeLinecap: 'round', strokeLinejoin: 'round' } )
				)
			);

			var previewBody;
			if ( authorLayout === 'individual' ) {
				var previewAuthors = editorAuthors.length ? editorAuthors : [ { display_name: __( 'Automatic authors resolve on the front end', 'author-box-citation' ), description: '', avatar: '', source: 'placeholder' } ];
				previewBody = el(
					Fragment,
					{},
					el( 'div', { className: 'ck-abc__author-list' },
						previewAuthors.map( function ( author, index ) {
							var authorName = author.display_name || __( 'Author', 'author-box-citation' );
							var showImage = imageMode === 'individual';
							var previewImage = manualAuthors.length ? ( authorImages[ index ] || '' ) : ( author.avatar || '' );
							var previewDescription = authorDescriptions[ authorName ] || author.description || '';
							return el( 'div', { className: 'ck-abc__author' + ( showImage ? '' : ' ck-abc__author--no-image' ), key: authorName + '-' + index },
								showImage && el( 'div', { className: 'ck-abc__avatar' }, avatarPreview( authorName, previewImage ) ),
								el( 'div', { className: 'ck-abc__author-body' },
									el( 'h3', { className: 'ck-abc__name' }, authorName ),
									previewDescription && el( 'div', { className: 'ck-abc__description' }, previewDescription ),
									author.source === 'placeholder' && el( 'div', { className: 'ck-abc__editor-hint' }, __( 'Co-Authors Plus/WordPress names, avatars and bios appear here when the post is rendered.', 'author-box-citation' ) )
								)
							);
						} )
					),
					el( 'div', { className: 'ck-abc__citation-area' }, citePreview )
				);
			} else {
				var combinedName = attributes.name || ( manualAuthors.length ? manualAuthors.join( manualAuthors.length === 2 ? ' and ' : ', ' ) : __( 'Author name', 'author-box-citation' ) );
				var showGroupImage = imageMode === 'single' && ( attributes.image || manualAuthors.length < 2 );
				previewBody = el(
					'div',
					{ className: 'ck-abc__inner' + ( showGroupImage ? '' : ' ck-abc__inner--no-image' ) },
					showGroupImage && el( 'div', { className: 'ck-abc__avatar' }, avatarPreview( combinedName, attributes.image || '' ) ),
					el( 'div', { className: 'ck-abc__body' },
						el( RichText, { tagName: 'h3', className: 'ck-abc__name', value: attributes.name, onChange: function ( value ) { setAttributes( { name: value } ); }, placeholder: combinedName, allowedFormats: [] } ),
						el( RichText, { tagName: 'div', className: 'ck-abc__tagline', value: attributes.tagline, onChange: function ( value ) { setAttributes( { tagline: value } ); }, placeholder: __( 'Optional tagline…', 'author-box-citation' ), allowedFormats: [] } ),
						el( RichText, { tagName: 'div', className: 'ck-abc__description', value: attributes.description, onChange: function ( value ) { setAttributes( { description: value } ); }, placeholder: __( 'Shared author or group description…', 'author-box-citation' ), allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ] } ),
						citePreview
					)
				);
			}

			var preview = el(
				'aside',
				{ className: rootClass },
				el( 'div', { className: 'ck-abc__eyebrow' }, editorAuthors.length > 1 ? __( 'About the authors', 'author-box-citation' ) : __( 'About the author', 'author-box-citation' ) ),
				previewBody
			);

			return el( Fragment, {}, inspector, el( 'div', blockProps, preview ) );
		},
		save: function () { return null; },
	} );
}( window.wp ) );
