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
