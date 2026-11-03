<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation_Shortcode {
	const TAG       = 'citekit_citation';
	const ALIAS_TAG = 'cite_this_article';

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		if ( ! shortcode_exists( self::ALIAS_TAG ) ) {
			add_shortcode( self::ALIAS_TAG, array( __CLASS__, 'render' ) );
		}
	}

	public static function render( $atts = array(), $content = null, $tag = '' ) {
		if ( is_array( $atts ) && isset( $atts['template'] ) && is_scalar( $atts['template'] ) && '' !== trim( (string) $atts['template'] ) ) {
			return self::render_template( $atts );
		}

		$defaults = array(
			'post_id' => '',
			'authors' => '',
			'display' => 'panel',
			'label'   => '',
			'export'  => '',
			'style'   => '',
			'style_switcher' => '',
			'toggle'  => '',
			'author'      => '',
			'author_type' => '',
			'title'       => '',
			'url'         => '',
			'published'   => '',
			'site'        => '',
			'site_name'   => '',
		);

		$atts = shortcode_atts(
			$defaults,
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$post_id = CITEKIT_ABC_Citation::citable_post_id( $atts['post_id'] );

		$authors = '' !== trim( (string) $atts['authors'] ) ? (string) $atts['authors'] : (string) $atts['author'];
		$site    = '' !== trim( (string) $atts['site'] ) ? (string) $atts['site'] : (string) $atts['site_name'];

		if ( CITEKIT_ABC_Citation::is_no_author( $authors ) ) {
			$authors             = '';
			$atts['author_type'] = 'none';
		}

		CITEKIT_ABC_Assets::mark_used();

		return CITEKIT_ABC_Renderer::render_citation(
			array(
				'post_id' => $post_id,
				'authors' => $authors,
				'display' => strtolower( trim( (string) $atts['display'] ) ),
				'label'   => sanitize_text_field( (string) $atts['label'] ),
				'export'  => '' === (string) $atts['export'] ? null : (string) $atts['export'],
				'style'   => (string) $atts['style'],
				'style_switcher' => (string) $atts['style_switcher'],
				'toggle'  => strtolower( trim( (string) $atts['toggle'] ) ),
				'author_type' => (string) $atts['author_type'],
				'title'   => (string) $atts['title'],
				'url'     => (string) $atts['url'],
				'published' => (string) $atts['published'],
				'site'    => $site,
			)
		);
	}

	/**
	 * [cite_this_article template="slug" key="value" …] — a publisher template
	 * citation. Values come only from the attributes the template declares; the
	 * surrounding article's metadata is never used unless a field is explicitly
	 * set to inherit from the post.
	 */
	private static function render_template( array $atts ) {
		$ref      = (string) $atts['template'];
		$template = CITEKIT_ABC_Citation_Templates::find( $ref );
		$values   = null !== $template ? CITEKIT_ABC_Citation_Templates::values_from_atts( $template, $atts ) : array();

		CITEKIT_ABC_Assets::mark_used();

		return CITEKIT_ABC_Citation_Templates::render_instance(
			$ref,
			$values,
			array(
				'display' => isset( $atts['display'] ) ? strtolower( trim( (string) $atts['display'] ) ) : 'panel',
				'toggle'  => isset( $atts['toggle'] ) ? strtolower( trim( (string) $atts['toggle'] ) ) : '',
				'label'   => isset( $atts['label'] ) ? (string) $atts['label'] : '',
				'post_id' => get_the_ID(),
			)
		);
	}
}

if ( ! function_exists( 'citekit_abc_citation' ) ) {
	function citekit_abc_citation( $args = array() ) {
		if ( ! class_exists( 'CITEKIT_ABC_Renderer' ) ) {
			return '';
		}
		CITEKIT_ABC_Assets::mark_used();
		return CITEKIT_ABC_Renderer::render_citation( is_array( $args ) ? $args : array() );
	}
}

if ( ! function_exists( 'citekit_abc_author_archive_header' ) ) {
	function citekit_abc_author_archive_header( $args = array() ) {
		if ( ! class_exists( 'CITEKIT_ABC_Author_Archive' ) || ! is_author() ) {
			return '';
		}
		return CITEKIT_ABC_Author_Archive::render_once( is_array( $args ) ? $args : array() );
	}
}
