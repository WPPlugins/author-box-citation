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
				'name'         => isset( $attributes['name'] )        ? sanitize_text_field( $attributes['name'] )  : '',
				'description'  => isset( $attributes['description'] ) ? wp_kses_post( $attributes['description'] )  : '',
				'tagline'      => isset( $attributes['tagline'] )     ? sanitize_text_field( $attributes['tagline'] ) : '',
				'image'        => isset( $attributes['image'] )       ? esc_url_raw( $attributes['image'] )         : '',
				'layout'       => isset( $attributes['layout'] )       ? (string) $attributes['layout']       : 'horizontal',
				'avatar_shape' => isset( $attributes['avatarShape'] )  ? (string) $attributes['avatarShape']  : 'round',
				'avatar_size'  => isset( $attributes['avatarSize'] )   ? (string) $attributes['avatarSize']   : 'md',
			)
		);
	}
}
