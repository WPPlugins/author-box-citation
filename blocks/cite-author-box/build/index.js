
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
	var CheckboxControl = wp.components.CheckboxControl;
	var ToggleControl = wp.components.ToggleControl;
	var ToggleGroupControl = wp.components.__experimentalToggleGroupControl;
	var ToggleGroupOption = wp.components.__experimentalToggleGroupControlOption;
	var __ = wp.i18n.__;

	var CITATION_STYLES = [
		{ key: 'web-native', label: __( 'Web-Native', 'author-box-citation' ) },
		{ key: 'apa', label: __( 'APA', 'author-box-citation' ) },
		{ key: 'mla', label: __( 'MLA', 'author-box-citation' ) },
		{ key: 'chicago', label: __( 'Chicago', 'author-box-citation' ) },
		{ key: 'harvard', label: __( 'Harvard', 'author-box-citation' ) }
	];

	function toggleCitationStyle( current, key ) {
		var next = ( current || [] ).slice();
		var at = next.indexOf( key );
		if ( at > -1 ) {
			next.splice( at, 1 );
		} else {
			next.push( key );
		}
		return next;
	}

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
			var imagePosition = attributes.imagePosition === 'right' ? 'right' : 'left';
			var manualAuthors = parseAuthors( attributes.citationAuthors || '' );
			var authorImages = Array.isArray( attributes.authorImages ) ? attributes.authorImages.slice() : [];
			var authorDescriptions = attributes.authorDescriptions && typeof attributes.authorDescriptions === 'object'
				? Object.assign( {}, attributes.authorDescriptions )
				: {};
			var socialData = ( window.citekitAbcMark || {} ).social || {};
			var socialDefaults = socialData.settings || {};
			var socialPlatforms = socialData.platforms || {};
			var socialOverrides = attributes.authorSocialLinks || {};
			function socialSetting( attr, key, fallback ) { return attributes[attr] || socialDefaults[key] || fallback; }
			function setSocialOverride( name, value ) {
				var next = Object.assign( Object.create( null ), socialOverrides );
				if ( value.trim() ) { next[name] = value; } else { delete next[name]; }
				setAttributes( { authorSocialLinks: next } );
			}
			function socialMap( raw ) {
				var out = Object.create( null );
				if ( typeof raw === 'string' ) {
					raw.split( /[\r\n|]+/ ).forEach( function ( line ) {
						var i = line.indexOf( '=' );
						if ( i > 0 ) { out[line.slice(0,i).trim()] = line.slice(i+1).trim(); }
					} );
				} else { Object.assign( out, raw || {} ); }
				var clean = Object.create( null );
				Object.keys( out ).forEach( function( key ) {
					var k = key.indexOf('custom:') === 0 ? key : key.toLowerCase();
					if ( k === 'twitter' ) { k = 'x'; }
					if ( !Object.prototype.hasOwnProperty.call(socialPlatforms,k) && k.indexOf('custom:') !== 0 ) { return; }
					if ( typeof out[key] !== 'string' || !/^https?:\/\//i.test(out[key]) ) { return; }
					try { var u = new URL(out[key]); if (!u.hostname || u.username || u.password) { return; } } catch(e) { return; }
					if ( Object.values(clean).indexOf(out[key]) === -1 ) { clean[k] = out[key]; }
				} );
				return clean;
			}
			function socialPreview( author ) {
				if ( attributes.socialShow === 'false' || (!attributes.socialShow && socialDefaults.social_show === 0) ) { return null; }
				var name = author.display_name || '';
				var override = Object.prototype.hasOwnProperty.call(socialOverrides,name) ? socialOverrides[name] : (editorAuthors.length === 1 ? attributes.socialLinks : '');
				var links = socialMap( override || author.social_links );
				var keys = Object.keys(links);
				if (!keys.length) { return null; }
				var display = socialSetting('socialDisplay','social_display','icons');
				var size = socialSetting('socialSize','social_size','md');
				var color = socialSetting('socialColor','social_color','inherit');
				var custom = socialSetting('socialCustomColor','social_custom_color','#333333');
				return el('div', {className:'ck-abc__social ck-abc__social--'+display+' ck-abc__social--'+size+' ck-abc__social--'+color, style:color==='custom'?{'--ck-social-color':custom}:undefined, role:'group', 'aria-label':__('Author social links','author-box-citation')}, keys.map(function(key){
					var k = key.indexOf('custom:')===0?'custom':key;
					var label = socialPlatforms[key] || key.slice(7);
					var icon = (socialData.icons || {})[k];
					return el('span',{key:key,className:'ck-abc__social-link ck-abc__social-link--'+k,title:label,'aria-label':label}, display!=='text'&&icon?el('span',{className:'ck-abc__social-icon',dangerouslySetInnerHTML:{__html:icon}}):null, (display!=='icons'||!icon)?el('span',{},label):null);
				}));
			}
			function combinedSocialPreview() {
				return editorAuthors.map(function(author,index){ var row=socialPreview(author); return row && (editorAuthors.length>1?el('div',{className:'ck-abc__social-author',key:index},el('span',{className:'ck-abc__social-author-name'},author.display_name),row):row); });
			}
			function socialSelect( attr, label, values ) {
				return el(SelectControl,{label:label,value:attributes[attr]||'',options:[{value:'',label:__('Use site settings','author-box-citation')}].concat(values.map(function(pair){return {value:pair[0],label:pair[1]};})),onChange:function(value){var next={};next[attr]=value;setAttributes(next);}});
			}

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
				( layout === 'horizontal' && imagePosition === 'right' ) ? 'ck-abc--image-right' : '',
			].filter( Boolean ).join( ' ' );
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

				el(
					PanelBody,
					{ title: __( 'More posts link', 'author-box-citation' ), initialOpen: false },
					el( SelectControl, {
						label: __( 'Link to each author’s other posts', 'author-box-citation' ),
						value: attributes.showMore || '',
						options: [
							{ label: __( 'Use the site default', 'author-box-citation' ), value: '' },
							{ label: __( 'Show', 'author-box-citation' ), value: 'true' },
							{ label: __( 'Hide', 'author-box-citation' ), value: 'false' }
						],
						help: __( 'Authors with no other published posts, and authors typed in by hand, get no link.', 'author-box-citation' ),
						onChange: function ( value ) { setAttributes( { showMore: value } ); }
					} ),
					attributes.showMore !== 'false' && el( TextControl, {
						label: __( 'Link text', 'author-box-citation' ),
						value: attributes.moreLabel || '',
						placeholder: __( 'More from %s', 'author-box-citation' ),
						help: __( '%s is replaced with the author’s name.', 'author-box-citation' ),
						onChange: function ( value ) { setAttributes( { moreLabel: value } ); }
					} )
				),

				el(
					PanelBody,
					{ title: __( 'Citation style', 'author-box-citation' ), initialOpen: false },
					el(
						'p',
						{ style: { fontSize: '12px', margin: '0 0 8px' } },
						__( 'Leave all unchecked to use the site default. The first style you check is the one readers see.', 'author-box-citation' )
					),
					CITATION_STYLES.map( function ( style ) {
						var picked = ( attributes.citationStyles || [] ).indexOf( style.key ) > -1;
						var position = picked ? ( attributes.citationStyles || [] ).indexOf( style.key ) + 1 : null;
						return el( CheckboxControl, {
							key: style.key,
							label: picked && ( attributes.citationStyles || [] ).length > 1 ? style.label + ' (' + position + ')' : style.label,
							checked: picked,
							onChange: function () {
								var next = toggleCitationStyle( attributes.citationStyles, style.key );
								setAttributes( {
									citationStyles: next,
									styleSwitcher: next.length > 1 ? attributes.styleSwitcher : false
								} );
							}
						} );
					} ),
					el( ToggleControl, {
						label: __( 'Let readers switch styles', 'author-box-citation' ),
						checked: !! attributes.styleSwitcher && ( attributes.citationStyles || [] ).length > 1,
						disabled: ( attributes.citationStyles || [] ).length < 2,
						help: ( attributes.citationStyles || [] ).length > 1
							? __( 'Shows style buttons inside the citation panel.', 'author-box-citation' )
							: __( 'Check two or more styles to enable this.', 'author-box-citation' ),
						onChange: function ( value ) { setAttributes( { styleSwitcher: value } ); }
					} ),
					el( SelectControl, {
						label: __( 'Cite this article control', 'author-box-citation' ),
						value: attributes.citeToggle || 'rule',
						options: [
							{ label: __( 'Underlined label', 'author-box-citation' ), value: 'rule' },
							{ label: __( 'Boxed', 'author-box-citation' ), value: 'boxed' },
							{ label: __( 'Inline link', 'author-box-citation' ), value: 'inline' },
							{ label: __( 'Always open', 'author-box-citation' ), value: 'open' }
						],
						onChange: function ( value ) { setAttributes( { citeToggle: value } ); }
					} )
				),

				el(
					PanelBody,
					{ title: __( 'What to cite', 'author-box-citation' ), initialOpen: false },
					el(
						'p',
						{ style: { fontSize: '12px', margin: '0 0 8px' } },
						__( 'Leave blank to cite this post. Fill any field to override just that part of the citation.', 'author-box-citation' )
					),
					el( SelectControl, {
						label: __( 'Author type', 'author-box-citation' ),
						value: attributes.authorType || 'person',
						options: [
							{ label: __( 'People', 'author-box-citation' ), value: 'person' },
							{ label: __( 'Organization', 'author-box-citation' ), value: 'organization' },
							{ label: __( 'No author', 'author-box-citation' ), value: 'none' }
						],
						help: __( 'Organizations are never inverted or shortened to initials. No author cites the title first; the box still shows its authors.', 'author-box-citation' ),
						onChange: function ( value ) { setAttributes( { authorType: value } ); }
					} ),
					el( TextControl, {
						label: __( 'Title', 'author-box-citation' ),
						value: attributes.citationTitle || '',
						onChange: function ( value ) { setAttributes( { citationTitle: value } ); }
					} ),
					el( TextControl, {
						label: __( 'URL', 'author-box-citation' ),
						type: 'url',
						value: attributes.citationUrl || '',
						onChange: function ( value ) { setAttributes( { citationUrl: value } ); }
					} ),
					el( TextControl, {
						label: __( 'Published', 'author-box-citation' ),
						value: attributes.published || '',
						placeholder: 'YYYY-MM-DD',
						help: __( 'A full date or a bare year.', 'author-box-citation' ),
						onChange: function ( value ) { setAttributes( { published: value } ); }
					} ),
					el( TextControl, {
						label: __( 'Site name', 'author-box-citation' ),
						value: attributes.site || '',
						onChange: function ( value ) { setAttributes( { site: value } ); }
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

				el( PanelBody, { title: __( 'Author social links', 'author-box-citation' ), initialOpen: false },
					socialSelect('socialShow', __('Visibility','author-box-citation'), [['true',__('Show','author-box-citation')],['false',__('Hide','author-box-citation')]]),
					socialSelect('socialDisplay', __('Display','author-box-citation'), [['icons',__('Icons only','author-box-citation')],['labels',__('Icons and labels','author-box-citation')],['text',__('Text only','author-box-citation')]]),
					socialSelect('socialSize', __('Size','author-box-citation'), [['sm',__('Small','author-box-citation')],['md',__('Medium','author-box-citation')],['lg',__('Large','author-box-citation')]]),
					socialSelect('socialColor', __('Color','author-box-citation'), [['inherit',__('Monochrome','author-box-citation')],['brand',__('Platform colors','author-box-citation')],['custom',__('Custom','author-box-citation')]]),
					socialSetting('socialColor','social_color','inherit')==='custom' && el(TextControl,{label:__('Custom color (hex)','author-box-citation'),value:attributes.socialCustomColor||'',placeholder:socialDefaults.social_custom_color||'#333333',onChange:function(value){setAttributes({socialCustomColor:value});}}),
					el('p',{},__('Profile links are inherited from Users → Profile. Enter one platform=URL per line to replace them for an author, or enter none to hide that author’s links. Blank uses the profile.','author-box-citation')),
					el('p',{className:'components-base-control__help'},Object.keys(socialPlatforms).join(', ')+', custom:Portfolio'),
					(editorAuthors.length<=1) && el(TextareaControl,{label:__('Single-author links','author-box-citation'),value:attributes.socialLinks||'',placeholder:'linkedin=https://www.linkedin.com/in/example',onChange:function(value){setAttributes({socialLinks:value});}}),
					editorAuthors.map(function(author,index){var name=author.display_name;return el(TextareaControl,{key:name+'-'+index,label:name,value:Object.prototype.hasOwnProperty.call(socialOverrides,name)?socialOverrides[name]:'',placeholder:Object.keys(author.social_links||{}).map(function(k){return k+'='+author.social_links[k];}).join('\n')||'custom:Portfolio=https://example.com',onChange:function(value){setSocialOverride(name,value);}});})
				),

				el(
					PanelBody,
					{ title: __( 'Style', 'author-box-citation' ), initialOpen: false },
					segmented( {
						label: __( 'Card orientation', 'author-box-citation' ), value: layout,
						onChange: function ( value ) { setAttributes( { layout: value || 'horizontal' } ); },
						options: [ { value: 'horizontal', label: __( 'Horizontal', 'author-box-citation' ) }, { value: 'vertical', label: __( 'Vertical', 'author-box-citation' ) } ],
					} ),
					layout === 'horizontal' && el( 'div', { style: { height: '14px' } } ),
					layout === 'horizontal' && segmented( {
						label: __( 'Image position', 'author-box-citation' ), value: imagePosition,
						onChange: function ( value ) { setAttributes( { imagePosition: value || 'left' } ); },
						options: [ { value: 'left', label: __( 'Left', 'author-box-citation' ) }, { value: 'right', label: __( 'Right', 'author-box-citation' ) } ],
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

			// The mark beside "Cite this article" follows the site's setting, as on the published box.
			var markHtml = window.citekitAbcMark && window.citekitAbcMark.html ? String( window.citekitAbcMark.html ) : '';
			var citeToggle = el(
				'div',
				{ className: 'ck-abc__cite-toggle', 'aria-hidden': 'true' },
				el( 'span', {}, __( 'Cite this article', 'author-box-citation' ) ),
				el( 'svg', { className: 'ck-abc__cite-toggle-caret', viewBox: '0 0 8 8', fill: 'none', 'aria-hidden': 'true' },
					el( 'path', { d: 'M1.5 3 L4 5.5 L6.5 3', stroke: 'currentColor', strokeWidth: '1.3', strokeLinecap: 'round', strokeLinejoin: 'round' } )
				)
			);
			var citePreview = markHtml
				? el( 'div', { className: 'ck-abc__cite-row ck-abc__cite-row--' + ( attributes.citeToggle || 'rule' ), style: { pointerEvents: 'none' } },
					el( wp.element.RawHTML, { style: { display: 'contents' } }, markHtml ),
					citeToggle
				)
				: citeToggle;
			var credit = ( window.citekitAbcMark || {} ).credit;

			var moreLabel = attributes.moreLabel || __( 'More from %s', 'author-box-citation' );
			if ( moreLabel.indexOf( '%s' ) === -1 ) { moreLabel += ' %s'; }
			var morePreview = function ( names ) {
				if ( attributes.showMore !== 'true' || ! names.length ) { return null; }
				return el( 'p', { className: 'ck-abc__more' },
					el( 'a', { className: 'ck-abc__more-link', href: '#', onClick: function ( e ) { e.preventDefault(); } },
						moreLabel.replace( '%s', names.join( names.length === 2 ? ' and ' : ', ' ) )
					)
				);
			};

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
									socialPreview(author),
									! manualAuthors.length && author.source !== 'placeholder' && morePreview( [ authorName ] ),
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
						combinedSocialPreview(),
						! manualAuthors.length && morePreview( editorAuthors.map( function ( a ) { return a.display_name; } ).filter( Boolean ) ),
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

			if ( credit ) {
				preview = el( 'div', { className: 'ck-abc-credit-wrap' }, preview, el( 'div', { className: 'ck-abc__credit' }, el( 'span', {}, credit ) ) );
			}

			return el( Fragment, {}, inspector, el( 'div', blockProps, preview ) );
		},
		save: function () { return null; },
	} );
}( window.wp ) );
