<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Block {
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_mark' ) );
	}

	/** The mark shown beside "Cite this article", so the editor preview matches the published box. */
	public static function editor_mark() {
		$handle = function_exists( 'generate_block_asset_handle' )
			? generate_block_asset_handle( 'author-box-citation/cite-author-box', 'editorScript' )
			: 'author-box-citation-cite-author-box-editor-script';
		wp_add_inline_script(
			$handle,
			'window.citekitAbcMark = ' . wp_json_encode( array( 'html' => CITEKIT_ABC_Renderer::mark_html(), 'credit' => CITEKIT_ABC_Attribution::enabled( (array) get_option( 'citekit_abc_settings', array() ) ) ? CITEKIT_ABC_Attribution::label() : '', 'social' => CITEKIT_ABC_Social::editor_data() ) ) . ';',
			'before'
		);
	}

	public static function register_rest_routes() {
		register_rest_route(
			'cite-this-article/v1',
			'/authors/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_authors' ),
				'permission_callback' => array( __CLASS__, 'rest_authors_permissions' ),
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	public static function rest_authors_permissions( WP_REST_Request $request ) {
		$post_id = absint( $request['post_id'] );
		return $post_id && current_user_can( 'edit_post', $post_id );
	}

	public static function rest_authors( WP_REST_Request $request ) {
		$post_id = absint( $request['post_id'] );
		$authors = CITEKIT_ABC_Authors::resolve( $post_id );
		$data    = array();

		foreach ( $authors as $author ) {
			$name = isset( $author['display_name'] ) ? sanitize_text_field( (string) $author['display_name'] ) : '';
			if ( '' === $name ) {
				continue;
			}

			$data[] = array(
				'display_name' => $name,
				'description'  => isset( $author['description'] ) ? wp_kses_post( (string) $author['description'] ) : '',
				'avatar'       => isset( $author['avatar'] ) ? esc_url_raw( (string) $author['avatar'] ) : '',
				'social_links' => CITEKIT_ABC_Social::for_author( $author ),
				'source'       => isset( $author['source'] ) ? sanitize_key( (string) $author['source'] ) : '',
			);
		}

		return rest_ensure_response( $data );
	}

	public static function register() {
		$block_dir = CITEKIT_ABC_PLUGIN_DIR . 'blocks/cite-author-box';
		if ( file_exists( $block_dir . '/block.json' ) ) {
			register_block_type(
				$block_dir,
				array(
					'render_callback' => array( __CLASS__, 'render' ),
				)
			);
		}

		$citation_dir = CITEKIT_ABC_PLUGIN_DIR . 'blocks/cite-this-article';
		if ( file_exists( $citation_dir . '/block.json' ) ) {
			register_block_type(
				$citation_dir,
				array(
					'render_callback' => array( __CLASS__, 'render_citation' ),
				)
			);
		}

		$archive_dir = CITEKIT_ABC_PLUGIN_DIR . 'blocks/author-archive-header';
		if ( file_exists( $archive_dir . '/block.json' ) ) {
			register_block_type(
				$archive_dir,
				array(
					'render_callback' => array( __CLASS__, 'render_archive_header' ),
				)
			);
		}
	}

	public static function render_archive_header( $attributes ) {
		$author  = CITEKIT_ABC_Authors::archive_author();
		$preview = false;

		if ( null === $author && defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_theme_options' ) ) {
			$author  = CITEKIT_ABC_Authors::from_archive_object( wp_get_current_user() );
			$preview = true;
		}

		if ( empty( $author ) || ! CITEKIT_ABC_Author_Archive::available() || ( ! $preview && CITEKIT_ABC_Author_Archive::rendered() ) ) {
			return '';
		}

		$level = isset( $attributes['level'] ) ? (int) $attributes['level'] : 1;
		$html  = CITEKIT_ABC_Renderer::render_archive_header(
			array(
				'author' => $author,
				'level'  => in_array( $level, array( 1, 2, 3 ), true ) ? $level : 1,
			)
		);
		if ( '' === $html ) {
			return '';
		}
		if ( ! $preview ) {
			CITEKIT_ABC_Author_Archive::mark_rendered();
		}
		CITEKIT_ABC_Assets::mark_used();

		return sprintf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $html );
	}

	public static function render_citation( $attributes ) {
		$a = is_array( $attributes ) ? $attributes : array();
		CITEKIT_ABC_Assets::mark_used();

		$template = sanitize_text_field( self::str( $a, 'template' ) );
		if ( '' !== $template ) {
			$values = array();
			if ( isset( $a['templateValues'] ) && is_array( $a['templateValues'] ) ) {
				foreach ( $a['templateValues'] as $key => $value ) {
					$key = CITEKIT_ABC_Citation_Templates::normalize_key( $key );
					if ( '' !== $key && is_scalar( $value ) ) {
						$values[ $key ] = (string) $value;
					}
				}
			}
			return CITEKIT_ABC_Citation_Templates::render_instance(
				$template,
				$values,
				array(
					'display' => sanitize_key( self::str( $a, 'display', 'panel' ) ),
					'toggle'  => sanitize_key( self::str( $a, 'toggle', 'rule' ) ),
					'label'   => sanitize_text_field( self::str( $a, 'label' ) ),
					'post_id' => get_the_ID(),
				)
			);
		}

		$styles   = implode( '|', array_map( 'sanitize_key', self::scalars( $a, 'styles' ) ) );
		$switcher = '' !== $styles ? ( ! empty( $a['styleSwitcher'] ) ? 'true' : 'false' ) : null;

		return CITEKIT_ABC_Renderer::render_citation(
			array(
				'post_id'        => get_the_ID(),
				'display'        => sanitize_key( self::str( $a, 'display', 'panel' ) ),
				'toggle'         => sanitize_key( self::str( $a, 'toggle', 'rule' ) ),
				'label'          => sanitize_text_field( self::str( $a, 'label' ) ),
				'style'          => $styles,
				'style_switcher' => $switcher,
				'export'         => ! empty( $a['hideExports'] ) ? 'none' : null,
				'authors'        => sanitize_text_field( self::str( $a, 'author' ) ),
				'author_type'    => sanitize_key( self::str( $a, 'authorType' ) ),
				'title'          => sanitize_text_field( self::str( $a, 'citationTitle' ) ),
				'url'            => esc_url_raw( self::str( $a, 'citationUrl' ) ),
				'published'      => sanitize_text_field( self::str( $a, 'published' ) ),
				'site'           => sanitize_text_field( self::str( $a, 'site' ) ),
			)
		);
	}

	public static function render( $attributes ) {
		$a = is_array( $attributes ) ? $attributes : array();
		CITEKIT_ABC_Assets::mark_used();

		$styles = self::scalars( $a, 'citationStyles' );

		return CITEKIT_ABC_Renderer::render(
			array(
				'name'                         => sanitize_text_field( self::str( $a, 'name' ) ),
				'description'                  => wp_kses_post( self::str( $a, 'description' ) ),
				'tagline'                      => sanitize_text_field( self::str( $a, 'tagline' ) ),
				'image'                        => esc_url_raw( self::str( $a, 'image' ) ),
				'layout'                       => self::str( $a, 'layout', 'horizontal' ),
				'image_position'               => self::str( $a, 'imagePosition', 'left' ),
				'author_layout'                => self::str( $a, 'authorLayout', 'combined' ),
				'image_mode'                   => self::str( $a, 'imageMode', 'single' ),
				'avatar_shape'                 => self::str( $a, 'avatarShape', 'round' ),
				'avatar_size'                  => self::str( $a, 'avatarSize', 'md' ),
				'citation_authors'             => sanitize_textarea_field( self::str( $a, 'citationAuthors' ) ),

				'author_images'                => array_map( 'esc_url_raw', self::scalars( $a, 'authorImages', true ) ),
				'author_description_overrides' => self::sanitize_description_overrides( isset( $a['authorDescriptions'] ) ? $a['authorDescriptions'] : array() ),
				'style'                        => implode( '|', array_map( 'sanitize_key', $styles ) ),
				'style_switcher'               => ! empty( $styles ) ? ( ! empty( $a['styleSwitcher'] ) ? 'true' : 'false' ) : null,
				'toggle'                       => sanitize_key( self::str( $a, 'citeToggle', 'rule' ) ),
				'author_type'                  => sanitize_key( self::str( $a, 'authorType' ) ),
				'citation_title'               => sanitize_text_field( self::str( $a, 'citationTitle' ) ),
				'citation_url'                 => esc_url_raw( self::str( $a, 'citationUrl' ) ),
				'published'                    => sanitize_text_field( self::str( $a, 'published' ) ),
				'site'                         => sanitize_text_field( self::str( $a, 'site' ) ),
				'post_id'                      => get_the_ID(),
				'show_more'                    => sanitize_key( self::str( $a, 'showMore' ) ),
				'more_label'                   => sanitize_text_field( self::str( $a, 'moreLabel' ) ),
				'social_links' => self::str( $a, 'socialLinks' ),
				'author_social_links' => is_array( $a['authorSocialLinks'] ?? null ) ? $a['authorSocialLinks'] : array(),
				'social_show' => self::str( $a, 'socialShow' ),
				'social_display' => self::str( $a, 'socialDisplay' ),
				'social_size' => self::str( $a, 'socialSize' ),
				'social_color' => self::str( $a, 'socialColor' ),
				'social_custom_color' => self::str( $a, 'socialCustomColor' ),
			)
		);
	}

	private static function str( array $attributes, $key, $default = '' ) {
		return isset( $attributes[ $key ] ) && is_scalar( $attributes[ $key ] ) ? (string) $attributes[ $key ] : $default;
	}

	private static function scalars( array $attributes, $key, $keep_positions = false ) {
		if ( empty( $attributes[ $key ] ) || ! is_array( $attributes[ $key ] ) ) {
			return array();
		}
		$out = array();
		foreach ( array_values( $attributes[ $key ] ) as $value ) {
			if ( is_scalar( $value ) ) {
				$out[] = (string) $value;
			} elseif ( $keep_positions ) {
				$out[] = '';
			}
		}
		return $out;
	}

	private static function sanitize_description_overrides( $overrides ) {
		if ( ! is_array( $overrides ) ) {
			return array();
		}

		$clean = array();
		foreach ( $overrides as $author_name => $description ) {
			$author_name = sanitize_text_field( (string) $author_name );
			if ( '' === $author_name || ! is_scalar( $description ) ) {
				continue;
			}
			$clean[ $author_name ] = wp_kses_post( (string) $description );
		}
		return $clean;
	}
}
