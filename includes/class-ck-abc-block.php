<?php
/**
 * Gutenberg block registration.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Block {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
	}

	/**
	 * Register the editor-only author lookup used to label manual description
	 * override fields when authors are being resolved automatically.
	 */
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

	/**
	 * Render the Author Archive Header block.
	 *
	 * On an author archive it shows that author, unless a profile header has
	 * already been output on the page (one per page, first placement wins).
	 * In the editor's server-side preview, where there's no archive being
	 * viewed, it previews the signed-in user. Anywhere else it renders nothing.
	 */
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

	/**
	 * Render the citation-only block.
	 *
	 * Maps block attributes onto the same renderer entry point the
	 * [cite_this_article] shortcode uses, so both stay in step.
	 */
	public static function render_citation( $attributes ) {
		$a = is_array( $attributes ) ? $attributes : array();
		CITEKIT_ABC_Assets::mark_used();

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
				'author_layout'                => self::str( $a, 'authorLayout', 'combined' ),
				'image_mode'                   => self::str( $a, 'imageMode', 'single' ),
				'avatar_shape'                 => self::str( $a, 'avatarShape', 'round' ),
				'avatar_size'                  => self::str( $a, 'avatarSize', 'md' ),
				'citation_authors'             => sanitize_textarea_field( self::str( $a, 'citationAuthors' ) ),
				// Keep positions (empty slots included) so images line up with authors.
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
			)
		);
	}

	/**
	 * Read a string attribute. Block attributes come from post content and are
	 * not type-checked on render, so anything non-scalar falls back to $default.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $key        Attribute name.
	 * @param string $default    Fallback value.
	 * @return string
	 */
	private static function str( array $attributes, $key, $default = '' ) {
		return isset( $attributes[ $key ] ) && is_scalar( $attributes[ $key ] ) ? (string) $attributes[ $key ] : $default;
	}

	/**
	 * Read a list attribute, keeping only scalar entries as strings.
	 *
	 * @param array  $attributes      Block attributes.
	 * @param string $key             Attribute name.
	 * @param bool   $keep_positions  Replace non-scalars with '' instead of dropping them.
	 * @return string[]
	 */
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
