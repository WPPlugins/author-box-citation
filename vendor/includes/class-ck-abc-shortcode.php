<?php
/**
 * Shortcode handler for the author box.
 *
 * Tags:
 *   [author_box]            Friendly tag when available.
 *   [citekit_author_box]    Namespaced alias, always registered.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Shortcode {

	const TAG       = 'citekit_author_box';
	const ALIAS_TAG = 'author_box';

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		if ( ! shortcode_exists( self::ALIAS_TAG ) ) {
			add_shortcode( self::ALIAS_TAG, array( __CLASS__, 'render' ) );
		}
	}

	public static function render( $atts = array(), $content = null, $tag = '' ) {
		$defaults = array(
			'name'          => '',
			'description'   => '',
			'tagline'       => '',
			'image'         => '',
			'image_id'      => '',
			'layout'        => 'horizontal',
			'author_layout' => 'combined',
			'image_mode'    => 'single',
			'avatar_shape'  => 'round',
			'avatar_size'   => 'md',
			'post_id'       => '',
			'authors'       => '',
			'author_images' => '',
			'title'         => '',
			'export'        => '',
		);

		$atts = shortcode_atts(
			$defaults,
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$image_url   = self::resolve_image( $atts['image_id'], $atts['image'] );
		$description = self::resolve_description( $atts['description'], $content );
		$post_id     = self::resolve_post_id( $atts['post_id'] );

		CITEKIT_ABC_Assets::mark_used();

		$render_args = array(
			'name'             => sanitize_text_field( $atts['name'] ),
			'description'      => $description,
			'tagline'          => sanitize_text_field( $atts['tagline'] ),
			'image'            => $image_url,
			'layout'           => (string) $atts['layout'],
			'author_layout'    => (string) $atts['author_layout'],
			'image_mode'       => (string) $atts['image_mode'],
			'avatar_shape'     => (string) $atts['avatar_shape'],
			'avatar_size'      => (string) $atts['avatar_size'],
			'citation_authors' => (string) $atts['authors'],
			'author_images'    => (string) $atts['author_images'],
			'title'            => sanitize_text_field( (string) $atts['title'] ),
			'export'           => (string) $atts['export'],
			'post_id'          => $post_id,
		);

		if ( $post_id ) {
			return self::render_in_post_context( $post_id, $render_args );
		}

		return CITEKIT_ABC_Renderer::render( $render_args );
	}

	private static function resolve_image( $image_id, $image_url ) {
		$image_id = is_numeric( $image_id ) ? (int) $image_id : 0;
		if ( $image_id > 0 ) {
			$resolved = wp_get_attachment_image_url( $image_id, 'medium' );
			if ( $resolved ) {
				return $resolved;
			}
		}

		$image_url = (string) $image_url;
		if ( '' === $image_url ) {
			return '';
		}

		$clean = esc_url_raw( $image_url );
		if ( $clean && filter_var( $clean, FILTER_VALIDATE_URL ) ) {
			return $clean;
		}
		return '';
	}

	private static function resolve_description( $attr_description, $content ) {
		$has_content = is_string( $content ) && '' !== trim( wp_strip_all_tags( $content ) );
		if ( $has_content ) {
			return wp_kses_post( wpautop( do_shortcode( $content ) ) );
		}
		if ( '' !== (string) $attr_description ) {
			return wp_kses_post( (string) $attr_description );
		}
		return '';
	}

	private static function resolve_post_id( $raw ) {
		if ( '' === (string) $raw || ! is_numeric( $raw ) ) {
			return 0;
		}
		$id = (int) $raw;
		if ( $id <= 0 ) {
			return 0;
		}
		return get_post_status( $id ) ? $id : 0;
	}

	private static function render_in_post_context( $post_id, array $render_args ) {
		global $post;
		$previous = $post;
		$post     = get_post( $post_id );
		setup_postdata( $post );

		$output = CITEKIT_ABC_Renderer::render( $render_args );

		$post = $previous;
		if ( $previous ) {
			setup_postdata( $previous );
		}
		return $output;
	}
}
