<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Schema {
	private static $no_author = false;

	public static function init() {
		add_action( 'wp', array( __CLASS__, 'maybe_hook_output' ) );
	}

	public static function defaults() {
		return array( 'schema_enabled' => 1 );
	}

	public static function sanitize( array $input, array $available_post_types ) {
		return array( 'schema_enabled' => empty( $input['schema_enabled'] ) ? 0 : 1 );
	}

	public static function render_settings_row( array $options ) {
		if ( ! self::available() ) {
			return;
		}
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Author schema', 'author-box-citation' ); ?></th>
			<td>
				<label><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[schema_enabled]" value="1" <?php checked( ! empty( $options['schema_enabled'] ) ); ?> /> <?php esc_html_e( 'Enable author schema', 'author-box-citation' ); ?></label>
				<p class="description"><?php esc_html_e( 'Adds schema.org structured data describing each article and its authors, using the same authors the author box shows, including multiple authors, guest authors and organizations.', 'author-box-citation' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public static function available() {
		return (bool) apply_filters( 'citekit_abc_schema_available', true );
	}

	private static function options() {
		return wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
	}

	private static function enabled() {
		return self::available() && ! empty( self::options()['schema_enabled'] );
	}

	private static function post_types() {
		$saved = (array) ( self::options()['citation_metadata_post_types'] ?? array( 'post', 'page' ) );
		return CITEKIT_ABC_Citation_Metadata::allowed_post_types( array_map( 'sanitize_key', $saved ) );
	}

	public static function applies_to( $post_id ) {
		return self::enabled() && $post_id && in_array( get_post_type( $post_id ), self::post_types(), true );
	}

	public static function maybe_hook_output() {
		if ( is_admin() || is_feed() || ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id || 'publish' !== get_post_status( $post_id ) || post_password_required( $post_id ) || ! self::applies_to( $post_id ) ) {
			return;
		}

		add_action( 'wp_head', array( __CLASS__, 'output' ), 20 );
	}

	public static function output() {
		$post_id = get_queried_object_id();
		$authors = self::author_nodes( $post_id );
		if ( empty( $authors ) && ! self::$no_author ) {
			return;
		}
		$refs = array();
		foreach ( $authors as $author ) {
			$refs[] = array( '@id' => $author['@id'] );
		}
		$graph = array_merge( array( self::article_node( $post_id, $refs ) ), $authors );
		$graph = (array) apply_filters( 'citekit_abc_schema_graph', $graph, $post_id );

		$json = wp_json_encode(
			array( '@context' => 'https://schema.org', '@graph' => array_values( $graph ) ),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( $json ) {
			echo "<script type=\"application/ld+json\" class=\"citekit-abc-schema\">" . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded with JSON_HEX_TAG.
		}
	}

	public static function author_nodes( $post_id ) {
		$manual  = CITEKIT_ABC_Citation_Metadata::manual_authors_for_post( $post_id );
		$data    = CITEKIT_ABC_Citation::build( $manual, $post_id );

		$data    = CITEKIT_ABC_Citation::apply_overrides( $data, array( 'author_type' => self::declared_author_type( $post_id ) ) );
		self::$no_author = ! empty( $data['no_author'] );
		$authors = isset( $data['authors'] ) ? (array) $data['authors'] : array();
		$org     = isset( $data['author_type'] ) && 'organization' === $data['author_type'];
		$nodes   = array();

		foreach ( $authors as $author ) {
			$name = isset( $author['display_name'] ) ? trim( wp_strip_all_tags( (string) $author['display_name'] ) ) : '';
			if ( '' === $name ) {
				continue;
			}
			$is_site = 'site' === ( $author['source'] ?? '' );
			$type    = ( $org || $is_site ) ? 'Organization' : 'Person';
			$url     = $is_site ? home_url( '/' ) : CITEKIT_ABC_Authors::author_url( $author );

			if ( $is_site ) {
				$id = home_url( '/#organization' );
			} elseif ( '' !== $url ) {
				$id = $url . '#author';
			} else {
				$id = get_permalink( $post_id ) . '#author-' . sanitize_title( $name );
			}

			$node = array( '@type' => $type, '@id' => $id, 'name' => $name );
			if ( '' !== $url ) {
				$node['url'] = $url;
			}

			if ( 'Person' === $type ) {
				if ( ! empty( $author['given_name'] ) ) {
					$node['givenName'] = (string) $author['given_name'];
				}
				if ( ! empty( $author['family_name'] ) ) {
					$node['familyName'] = (string) $author['family_name'];
				}

				$avatar = ! empty( $author['avatar'] ) ? (string) $author['avatar'] : '';
				if ( '' !== $avatar && ! preg_match( '#^https?://([a-z0-9-]+\.)?gravatar\.com/#i', $avatar ) ) {
					$node['image'] = array( '@type' => 'ImageObject', 'url' => esc_url_raw( $avatar ) );
				}
				$bio = trim( wp_strip_all_tags( (string) ( $author['description'] ?? '' ) ) );
				if ( '' !== $bio ) {
					$node['description'] = wp_trim_words( $bio, 60, '…' );
				}
				$website = CITEKIT_ABC_Social::url( CITEKIT_ABC_Authors::website( $author ) );
				$identities = array_filter( array_merge( array( $website ), array_values( CITEKIT_ABC_Social::for_author( $author ) ) ) );
				$identities = array_values( array_unique( array_diff( $identities, array( $url ) ) ) );
				if ( $identities ) { $node['sameAs'] = $identities; }
			} elseif ( $is_site ) {
				$logo = self::site_logo_url();
				if ( '' !== $logo ) {
					$node['logo'] = array( '@type' => 'ImageObject', 'url' => $logo );
				}
			}

			$nodes[] = (array) apply_filters( 'citekit_abc_schema_author', $node, $author, $post_id );
		}

		return $nodes;
	}

	private static function declared_author_type( $post_id ) {
		$content = (string) get_post_field( 'post_content', $post_id );
		if ( '' === $content ) {
			return '';
		}
		if ( function_exists( 'parse_blocks' ) ) {
			$found = self::author_type_from_blocks( parse_blocks( $content ) );
			if ( '' !== $found ) {
				return $found;
			}
		}
		$regex = get_shortcode_regex( array( 'citekit_author_box', 'author_box', 'cite_this_article', 'citekit_citation' ) );
		if ( preg_match_all( '/' . $regex . '/s', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$atts = shortcode_parse_atts( isset( $match[3] ) ? $match[3] : '' );
				if ( is_array( $atts ) && ! empty( $atts['template'] ) ) {
					continue; // A publisher-template citation describes another object, not this article.
				}
				if ( is_array( $atts ) && ! empty( $atts['author_type'] ) ) {
					return sanitize_key( $atts['author_type'] );
				}
			}
		}
		return '';
	}

	private static function author_type_from_blocks( array $blocks ) {
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? $block['blockName'] : '';
			if ( ! empty( $block['attrs']['template'] ) ) {
				continue;
			}
			if ( in_array( $name, array( 'author-box-citation/cite-author-box', 'author-box-citation/cite-this-article' ), true )
				&& ! empty( $block['attrs']['authorType'] ) && is_scalar( $block['attrs']['authorType'] ) ) {
				return sanitize_key( (string) $block['attrs']['authorType'] );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::author_type_from_blocks( $block['innerBlocks'] );
				if ( '' !== $found ) {
					return $found;
				}
			}
		}
		return '';
	}

	private static function article_node( $post_id, array $author_refs ) {
		$data      = CITEKIT_ABC_Citation::build( CITEKIT_ABC_Citation_Metadata::manual_authors_for_post( $post_id ), $post_id );
		$url       = get_permalink( $post_id );
		$publisher = trim( wp_strip_all_tags( (string) ( $data['site'] ?? '' ) ) );
		$node      = array(
			'@type'            => 'Article',
			'@id'              => $url . '#article',
			'headline'         => self::headline( isset( $data['title'] ) ? $data['title'] : get_the_title( $post_id ) ),
			'url'              => $url,
			'mainEntityOfPage' => $url,
			'dateModified'     => get_post_modified_time( 'c', true, $post_id ),
			'publisher'        => array(
				'@type' => 'Organization',
				'name'  => '' !== $publisher ? $publisher : wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'url'   => home_url( '/' ),
			),
		);

		if ( ! empty( $author_refs ) ) {
			$node = array_slice( $node, 0, 5, true ) + array( 'author' => 1 === count( $author_refs ) ? $author_refs[0] : $author_refs ) + array_slice( $node, 5, null, true );
		}

		if ( empty( $data['no_date'] ) ) {
			$node['datePublished'] = get_post_time( 'c', true, $post_id );
		}
		$logo = self::site_logo_url();
		if ( '' !== $logo ) {
			$node['publisher']['logo'] = array( '@type' => 'ImageObject', 'url' => $logo );
		}
		$image = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $image ) {
			$node['image'] = $image;
		}
		return $node;
	}

	private static function headline( $title ) {
		$title = trim( wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' ) ) );
		return function_exists( 'mb_substr' ) && mb_strlen( $title ) > 110 ? rtrim( mb_substr( $title, 0, 109 ) ) . '…' : $title;
	}

	private static function site_logo_url() {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$url     = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		if ( ! $url ) {
			$url = get_site_icon_url( 512 );
		}
		return $url ? esc_url_raw( $url ) : '';
	}
}
