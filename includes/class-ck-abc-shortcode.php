<?php
/**
 * Shortcode handler for [citekit_author_box].
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Shortcode {

	public static function init() {
		add_shortcode( 'citekit_author_box', array( __CLASS__, 'render' ) );
	}

	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'name'        => '',
				'description' => '',
				'tagline'     => '',
				'image'       => '',
			),
			is_array( $atts ) ? $atts : array(),
			'citekit_author_box'
		);
		CITEKIT_ABC_Assets::mark_used();
		return CITEKIT_ABC_Renderer::render(
			array(
				'name'        => sanitize_text_field( $atts['name'] ),
				'description' => wp_kses_post( $atts['description'] ),
				'tagline'     => sanitize_text_field( $atts['tagline'] ),
				'image'       => esc_url_raw( $atts['image'] ),
			)
		);
	}
}