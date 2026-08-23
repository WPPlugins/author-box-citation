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
		if ( ! file_exists( $block_dir . '/block.json' ) ) {
			return;
		}
		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		CITEKIT_ABC_Assets::mark_used();
		return CITEKIT_ABC_Renderer::render(
			array(
				'name'             => isset( $attributes['name'] ) ? sanitize_text_field( $attributes['name'] ) : '',
				'description'      => isset( $attributes['description'] ) ? wp_kses_post( $attributes['description'] ) : '',
				'tagline'          => isset( $attributes['tagline'] ) ? sanitize_text_field( $attributes['tagline'] ) : '',
				'image'            => isset( $attributes['image'] ) ? esc_url_raw( $attributes['image'] ) : '',
				'layout'           => isset( $attributes['layout'] ) ? (string) $attributes['layout'] : 'horizontal',
				'author_layout'    => isset( $attributes['authorLayout'] ) ? (string) $attributes['authorLayout'] : 'combined',
				'image_mode'       => isset( $attributes['imageMode'] ) ? (string) $attributes['imageMode'] : 'single',
				'avatar_shape'     => isset( $attributes['avatarShape'] ) ? (string) $attributes['avatarShape'] : 'round',
				'avatar_size'      => isset( $attributes['avatarSize'] ) ? (string) $attributes['avatarSize'] : 'md',
				'citation_authors' => isset( $attributes['citationAuthors'] ) ? sanitize_textarea_field( $attributes['citationAuthors'] ) : '',
				'author_images'    => isset( $attributes['authorImages'] ) && is_array( $attributes['authorImages'] ) ? array_map( 'esc_url_raw', $attributes['authorImages'] ) : array(),
				'author_description_overrides' => self::sanitize_description_overrides( isset( $attributes['authorDescriptions'] ) ? $attributes['authorDescriptions'] : array() ),
				'post_id'          => get_the_ID(),
			)
		);
	}

	private static function sanitize_description_overrides( $overrides ) {
		if ( ! is_array( $overrides ) ) {
			return array();
		}

		$clean = array();
		foreach ( $overrides as $author_name => $description ) {
			$author_name = sanitize_text_field( (string) $author_name );
			if ( '' === $author_name ) {
				continue;
			}
			$clean[ $author_name ] = wp_kses_post( (string) $description );
		}
		return $clean;
	}
}
