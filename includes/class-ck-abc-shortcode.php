<?php
/**
 * Shortcode handler for the author box.
 *
 * Tags:
 *   [author_box]            Primary, friendly tag.
 *   [citekit_author_box]    Namespaced alias, always registered for safety
 *                           against rare collisions with other plugins that
 *                           may have claimed [author_box].
 *
 * Usage:
 *   Self-closing (simple bios):
 *       [author_box name="Jane Doe" tagline="..." description="..." image="..."]
 *
 *   Enclosing form (rich HTML description with paragraphs, links, formatting):
 *       [author_box name="Jane Doe" tagline="Climate scientist"]
 *           Multi-paragraph description goes here.
 *
 *           A second paragraph with <a href="...">a link</a> works too.
 *       [/author_box]
 *
 * Supported attributes:
 *   name           Author display name.
 *   tagline        Short tagline shown under the name.
 *   description    Bio text. Overridden by enclosing content when present.
 *   image          Direct URL to the avatar image. Validated; falls back to
 *                  the post author's Gravatar or initials when invalid/empty.
 *   image_id       WordPress media-library attachment ID. Takes precedence
 *                  over `image` if both are given. Auto-resolves to the
 *                  medium-sized URL for sharp retina output.
 *   layout         horizontal (default) | vertical
 *   avatar_shape   round (default) | square
 *   avatar_size    sm | md (default) | lg
 *   post_id        Render the citation/avatar using a specific post's
 *                  metadata instead of the current post in the loop.
 *
 * @package AuthorBoxCitation
 */

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Shortcode {

	const TAG       = 'citekit_author_box';
	const ALIAS_TAG = 'author_box';

	public static function init() {
		// Namespaced tag always registered — guarantees the shortcode is
		// available even if another plugin has claimed the friendly alias.
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );

		// Friendly alias, only when it's free.
		if ( ! shortcode_exists( self::ALIAS_TAG ) ) {
			add_shortcode( self::ALIAS_TAG, array( __CLASS__, 'render' ) );
		}
	}

	public static function render( $atts = array(), $content = null, $tag = '' ) {
		$defaults = array(
			'name'         => '',
			'description'  => '',
			'tagline'      => '',
			'image'        => '',
			'image_id'     => '',
			'layout'       => 'horizontal',
			'avatar_shape' => 'round',
			'avatar_size'  => 'md',
			'post_id'      => '',
		);

		$atts = shortcode_atts(
			$defaults,
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		// Resolve image: prefer image_id (attachment lookup), fall back to URL.
		$image_url = self::resolve_image( $atts['image_id'], $atts['image'] );

		// Resolve description: enclosing content beats the attribute.
		$description = self::resolve_description( $atts['description'], $content );

		// Resolve target post context, if any.
		$post_id = self::resolve_post_id( $atts['post_id'] );

		CITEKIT_ABC_Assets::mark_used();

		$render_args = array(
			'name'         => sanitize_text_field( $atts['name'] ),
			'description'  => $description, // already kses-cleaned
			'tagline'      => sanitize_text_field( $atts['tagline'] ),
			'image'        => $image_url,
			'layout'       => (string) $atts['layout'],
			'avatar_shape' => (string) $atts['avatar_shape'],
			'avatar_size'  => (string) $atts['avatar_size'],
		);

		if ( $post_id ) {
			return self::render_in_post_context( $post_id, $render_args );
		}

		return CITEKIT_ABC_Renderer::render( $render_args );
	}

	/**
	 * Resolve the avatar image URL from either an attachment ID or a raw URL.
	 * Returns '' when neither yields a usable image, letting the renderer
	 * fall through to its Gravatar / initials fallback.
	 */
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
		// esc_url_raw sanitizes but doesn't truly validate — strings like
		// "javascript:..." pass through as empty, but malformed URLs like
		// "not a url" survive. FILTER_VALIDATE_URL catches those so we
		// don't render <img src="not a url">.
		if ( $clean && filter_var( $clean, FILTER_VALIDATE_URL ) ) {
			return $clean;
		}

		return '';
	}

	/**
	 * Resolve the description, preferring enclosing shortcode content over
	 * the `description` attribute. Returns kses-cleaned HTML ready for
	 * direct output by the renderer.
	 */
	private static function resolve_description( $attr_description, $content ) {
		$has_content = is_string( $content ) && '' !== trim( wp_strip_all_tags( $content ) );

		if ( $has_content ) {
			// Run nested shortcodes, then auto-paragraph so blank lines in
			// the editor become <p> tags the reader expects.
			$processed = wpautop( do_shortcode( $content ) );
			return wp_kses_post( $processed );
		}

		if ( '' !== (string) $attr_description ) {
			return wp_kses_post( (string) $attr_description );
		}

		return '';
	}

	/**
	 * Resolve a post_id attribute. Returns 0 when invalid or missing.
	 */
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

	/**
	 * Render the box with the global $post temporarily set to a specific
	 * post, so the citation builder and the avatar fallback use that post's
	 * metadata instead of the surrounding loop's.
	 */
	private static function render_in_post_context( $post_id, array $render_args ) {
		global $post;
		$previous = $post;
		$post     = get_post( $post_id );
		setup_postdata( $post );

		$output = CITEKIT_ABC_Renderer::render( $render_args );

		// Restore prior state without wp_reset_postdata() — we may not be
		// inside the main query (e.g. shortcode rendered in a widget).
		$post = $previous;
		if ( $previous ) {
			setup_postdata( $previous );
		}

		return $output;
	}
}
