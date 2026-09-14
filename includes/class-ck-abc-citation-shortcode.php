<?php
/**
 * Citation-only shortcode.
 *
 * Renders the "Cite this article" citation on its own, with no author
 * presentation, for sites that already have their own author block.
 *
 * Tags:
 *   [cite_this_article]        Primary tag.
 *   [citekit_citation]         Namespaced alias, always registered.
 *
 * @package AuthorBoxCitation
 */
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

		// `author` is an alias of `authors`; either accepts a pipe-separated list.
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
	/**
	 * Template tag: return the citation markup for use in a theme template.
	 *
	 * Example:
	 *   <?php echo citekit_abc_citation(); ?>
	 *   <?php echo citekit_abc_citation( array( 'display' => 'text' ) ); ?>
	 *
	 * @param array $args See CITEKIT_ABC_Renderer::render_citation().
	 * @return string
	 */
	function citekit_abc_citation( $args = array() ) {
		if ( ! class_exists( 'CITEKIT_ABC_Renderer' ) ) {
			return '';
		}
		CITEKIT_ABC_Assets::mark_used();
		return CITEKIT_ABC_Renderer::render_citation( is_array( $args ) ? $args : array() );
	}
}

if ( ! function_exists( 'citekit_abc_author_archive_header' ) ) {
	/**
	 * Template tag: the author profile header for the author archive being
	 * viewed, with no citation. Returns '' outside author archives, and
	 * after a profile header has already been output on the page.
	 *
	 * For themes that place the header themselves in author.php. Declare
	 * add_theme_support( 'citekit-author-archive' ) so the automatic
	 * placement stands down, then:
	 *
	 *     echo citekit_abc_author_archive_header();
	 *
	 * @param array $args See CITEKIT_ABC_Renderer::render_archive_header().
	 * @return string
	 */
	function citekit_abc_author_archive_header( $args = array() ) {
		if ( ! class_exists( 'CITEKIT_ABC_Author_Archive' ) || ! is_author() ) {
			return '';
		}
		return CITEKIT_ABC_Author_Archive::render_once( is_array( $args ) ? $args : array() );
	}
}
