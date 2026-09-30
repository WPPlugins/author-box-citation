<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation_Metadata {
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output_meta_tags' ), 5 );
	}

	public static function defaults() {
		return array(
			'citation_metadata_enabled'    => 1,
			'citation_metadata_post_types' => array( 'post', 'page' ),
		);
	}

	private static function cpt_supported() {
		return class_exists( 'CITEKIT_ABC_Placement' );
	}

	public static function allowed_post_types( array $available ) {
		return self::cpt_supported() ? $available : array_values( array_intersect( $available, array( 'post', 'page' ) ) );
	}

	public static function sanitize( array $input, array $available_post_types ) {
		$post_types = isset( $input['citation_metadata_post_types'] ) && is_array( $input['citation_metadata_post_types'] )
			? array_map( 'sanitize_key', $input['citation_metadata_post_types'] )
			: array();

		$allowed = self::allowed_post_types( $available_post_types );

		return array(
			'citation_metadata_enabled'    => empty( $input['citation_metadata_enabled'] ) ? 0 : 1,
			'citation_metadata_post_types' => array_values( array_intersect( $allowed, $post_types ) ),
		);
	}

	public static function render_settings( array $options, array $post_types ) {
		?>
		<h2><?php esc_html_e( 'Page metadata', 'author-box-citation' ); ?></h2>
		<p><?php esc_html_e( 'Help reference managers and search engines understand who wrote each article.', 'author-box-citation' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Citation metadata', 'author-box-citation' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[citation_metadata_enabled]" value="1" <?php checked( ! empty( $options['citation_metadata_enabled'] ) ); ?> /> <?php esc_html_e( 'Output citation metadata', 'author-box-citation' ); ?></label>
					<p class="description"><?php esc_html_e( 'Adds the article’s title, authors, date, URL and publisher as citation_* meta tags, so tools such as Zotero save it accurately.', 'author-box-citation' ); ?></p>
				</td>
			</tr>
			<?php
			if ( class_exists( 'CITEKIT_ABC_Schema' ) ) {
				CITEKIT_ABC_Schema::render_settings_row( $options );
			}
			?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Content types', 'author-box-citation' ); ?></th>
				<td>
					<?php $allowed = self::allowed_post_types( array_keys( $post_types ) ); ?>
					<?php foreach ( $post_types as $post_type => $label ) : ?>
						<?php if ( ! in_array( $post_type, $allowed, true ) ) { continue; } ?>
						<label style="display:inline-block;margin:0 18px 8px 0"><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[citation_metadata_post_types][]" value="<?php echo esc_attr( $post_type ); ?>" <?php checked( in_array( $post_type, (array) $options['citation_metadata_post_types'], true ) ); ?> /> <?php echo esc_html( $label ); ?> <code><?php echo esc_html( $post_type ); ?></code></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Citation metadata and author schema are added to these content types.', 'author-box-citation' ); ?></p>
				</td>
			</tr>
			<?php if ( class_exists( 'CITEKIT_ABC_Citation_Details' ) ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Per-page details', 'author-box-citation' ); ?></th>
				<td>
					<p class="description" style="margin-top:0">
						<?php esc_html_e( 'Every post and page has a “Citation details” panel in the editor sidebar: author, author type, title, date and site name. Whatever is set there drives the citation box, the citation metadata and the author schema together, so they cannot disagree.', 'author-box-citation' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'Pages are cited as the site, as an organization, with no date — the date WordPress stores for a page is when someone created the draft, not when the work was published. Any page can say otherwise in its own panel.', 'author-box-citation' ); ?>
					</p>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	public static function output_meta_tags() {
		if ( is_admin() || is_feed() || ! is_singular() ) {
			return;
		}

		$options = wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
		if ( empty( $options['citation_metadata_enabled'] ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id || 'publish' !== get_post_status( $post_id ) || post_password_required( $post_id ) ) {
			return;
		}

		$post_type = get_post_type( $post_id );
		$allowed   = isset( $options['citation_metadata_post_types'] ) && is_array( $options['citation_metadata_post_types'] )
			? array_map( 'sanitize_key', $options['citation_metadata_post_types'] )
			: array( 'post' );
		if ( ! in_array( $post_type, $allowed, true ) ) {
			return;
		}

		$manual_authors = self::manual_authors_for_post( $post_id );
		$data           = CITEKIT_ABC_Citation::build( $manual_authors, $post_id );

		if ( empty( $data['title'] ) ) {
			return;
		}

		$url      = isset( $data['url'] ) ? (string) $data['url'] : '';
		$site     = isset( $data['site'] ) ? (string) $data['site'] : '';
		$iso      = isset( $data['date'] ) ? (string) $data['date'] : '';
		$date     = str_replace( '-', '/', $iso );
		$modified = get_post_modified_time( 'Y-m-d', true, $post_id );

		self::meta( 'citation_title', $data['title'] );

		$names = array();
		foreach ( (array) $data['authors'] as $author ) {
			$name = isset( $author['display_name'] ) ? trim( (string) $author['display_name'] ) : '';
			if ( '' !== $name ) {
				$names[] = $name;
				self::meta( 'citation_author', $name );
			}
		}

		if ( '' !== $date ) {
			self::meta( 'citation_date', $date );
			self::meta( 'citation_publication_date', $date );
			self::meta( 'citation_online_date', $date );
		}
		if ( $modified && $modified !== $iso ) {
			self::meta( 'citation_last_modified_date', str_replace( '-', '/', $modified ) );
		}
		self::meta( 'citation_public_url', $url );
		self::meta( 'citation_fulltext_html_url', $url );
		self::meta( 'citation_publisher', $site );
		self::meta( 'citation_language', get_bloginfo( 'language' ) );

		self::meta( 'DC.title', $data['title'] );
		foreach ( $names as $name ) {
			self::meta( 'DC.creator', $name );
		}
		if ( '' !== $iso ) {
			self::meta( 'DC.date', $iso );
			self::meta( 'DC.issued', $iso );
		}
		if ( $modified ) {
			self::meta( 'DC.modified', $modified );
		}
		self::meta( 'DC.publisher', $site );
		self::meta( 'DC.identifier', $url );
		self::meta( 'DC.language', get_bloginfo( 'language' ) );
		self::meta( 'DC.type', 'Text' );

		if ( $names ) {
			self::meta( 'author', implode( ', ', $names ) );
		}

		if ( '' !== $iso ) {
			self::property( 'article:published_time', get_post_time( 'c', true, $post_id ) );
		}
		if ( $modified ) {
			self::property( 'article:modified_time', get_post_modified_time( 'c', true, $post_id ) );
		}
	}

	private static function property( $property, $content ) {
		$content = trim( wp_strip_all_tags( (string) $content ) );
		if ( '' === $content ) {
			return;
		}
		echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
	}

	public static function manual_authors_for_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		$content = (string) $post->post_content;
		if ( function_exists( 'parse_blocks' ) ) {
			$authors = self::manual_authors_from_blocks( parse_blocks( $content ) );
			if ( '' !== $authors ) {
				return $authors;
			}
		}

		if ( function_exists( 'get_shortcode_regex' ) && function_exists( 'shortcode_parse_atts' ) ) {
			$regex = get_shortcode_regex( array( 'citekit_author_box', 'author_box' ) );
			if ( preg_match( '/' . $regex . '/s', $content, $match ) ) {
				$atts = shortcode_parse_atts( isset( $match[3] ) ? $match[3] : '' );
				if ( is_array( $atts ) && ! empty( $atts['authors'] ) ) {
					return sanitize_textarea_field( $atts['authors'] );
				}
			}
		}

		return '';
	}

	private static function manual_authors_from_blocks( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( isset( $block['blockName'] ) && 'author-box-citation/cite-author-box' === $block['blockName'] ) {
				$authors = isset( $block['attrs']['citationAuthors'] ) ? sanitize_textarea_field( $block['attrs']['citationAuthors'] ) : '';
				if ( '' !== trim( $authors ) ) {
					return $authors;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$authors = self::manual_authors_from_blocks( $block['innerBlocks'] );
				if ( '' !== $authors ) {
					return $authors;
				}
			}
		}
		return '';
	}

	private static function meta( $name, $content ) {
		$content = trim( wp_strip_all_tags( (string) $content ) );
		if ( '' === $content ) {
			return;
		}
		echo '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $content ) . '">' . "\n";
	}
}
