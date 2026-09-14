<?php
/**
 * Reference-manager exports (BibTeX, RIS, CSL-JSON).
 *
 * Lets readers download the article as a portable reference for citation and
 * reference-management software. Part of the free plugin.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Exports {

	const FORMATS = array( 'bibtex', 'ris', 'csljson' );

	public static function defaults() {
		return array(
			'exports_enabled' => 1,
			'export_formats'  => array( 'bibtex', 'ris', 'csljson' ),
		);
	}

	public static function sanitize( array $input, array $available_post_types ) {
		$formats = isset( $input['export_formats'] ) && is_array( $input['export_formats'] )
			? array_map( 'sanitize_key', $input['export_formats'] )
			: array();

		return array(
			'exports_enabled' => empty( $input['exports_enabled'] ) ? 0 : 1,
			'export_formats'  => array_values( array_intersect( self::FORMATS, $formats ) ),
		);
	}

	public static function render_settings( array $options, array $post_types ) {
		?>
		<h2><?php esc_html_e( 'Reference-manager exports', 'author-box-citation' ); ?></h2>
		<p><?php esc_html_e( 'Let readers download the article as a portable reference they can import into citation and reference-management software.', 'author-box-citation' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Exports', 'author-box-citation' ); ?></th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[exports_enabled]" value="1" <?php checked( ! empty( $options['exports_enabled'] ) ); ?> /> <?php esc_html_e( 'Show export links in the citation dropdown.', 'author-box-citation' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Formats', 'author-box-citation' ); ?></th>
				<td>
					<?php foreach ( array( 'bibtex' => 'BibTeX', 'ris' => 'RIS', 'csljson' => 'CSL-JSON' ) as $format => $label ) : ?>
						<label style="margin-right:18px"><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[export_formats][]" value="<?php echo esc_attr( $format ); ?>" <?php checked( in_array( $format, (array) $options['export_formats'], true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_download' ), 0 );
	}

	/**
	 * Return enabled export formats.
	 *
	 * @return array
	 */
	public static function enabled_formats() {
		$options = get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() );
		if ( isset( $options['exports_enabled'] ) && empty( $options['exports_enabled'] ) ) {
			return array();
		}

		$formats = isset( $options['export_formats'] ) && is_array( $options['export_formats'] )
			? $options['export_formats']
			: self::FORMATS;

		return array_values( array_intersect( self::FORMATS, array_map( 'sanitize_key', $formats ) ) );
	}

	/**
	 * Normalize a user-supplied format list (string or array) into canonical
	 * format keys. Accepts friendly aliases so authors can write
	 * export="bib,ris,csl-json". Returns array() for an empty/none-ish value.
	 *
	 * @param string|array $raw Formats.
	 * @return array
	 */
	public static function normalize_formats( $raw ) {
		$aliases = array(
			'bib'      => 'bibtex',
			'bibtex'   => 'bibtex',
			'ris'      => 'ris',
			'csl'      => 'csljson',
			'csljson'  => 'csljson',
			'csl-json' => 'csljson',
			'json'     => 'csljson',
		);

		$tokens = is_array( $raw ) ? $raw : preg_split( '/[\s,;|]+/', (string) $raw );
		$out    = array();
		foreach ( (array) $tokens as $token ) {
			$key = str_replace( '_', '-', strtolower( trim( (string) $token ) ) );
			if ( isset( $aliases[ $key ] ) && ! in_array( $aliases[ $key ], $out, true ) ) {
				$out[] = $aliases[ $key ];
			}
		}

		return array_values( array_intersect( self::FORMATS, $out ) );
	}

	/**
	 * Whether a per-box export value explicitly means "hide all exports".
	 *
	 * @param string $raw Raw attribute value.
	 * @return bool
	 */
	public static function is_disabled_value( $raw ) {
		return in_array( strtolower( trim( (string) $raw ) ), array( 'none', 'false', '0', 'off', 'no' ), true );
	}

	/**
	 * Build a public download URL.
	 *
	 * @param string $format  Export format.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function url( $format, $post_id, $manual_authors = array() ) {
		$format = sanitize_key( $format );
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			return '';
		}

		$args = array(
			'citekit_abc_export' => $format,
			'citekit_abc_post'   => absint( $post_id ),
		);

		$manual = CITEKIT_ABC_Authors::normalize_manual( $manual_authors );
		if ( ! empty( $manual ) ) {
			$names = array();
			foreach ( $manual as $author ) {
				if ( ! empty( $author['display_name'] ) ) {
					$names[] = $author['display_name'];
				}
			}
			if ( ! empty( $names ) ) {
				$authors                     = implode( '|', $names );
				$args['citekit_abc_authors'] = $authors;
				$args['citekit_abc_sig']     = self::sign( $args['citekit_abc_post'], $authors );
			}
		}

		return add_query_arg( rawurlencode_deep( $args ), home_url( '/' ) );
	}

	/**
	 * Sign a manual author list so the public export endpoint only honours
	 * author names the site itself rendered into an export link.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $authors Pipe-separated author names.
	 * @return string
	 */
	private static function sign( $post_id, $authors ) {
		return wp_hash( 'citekit_abc_export|' . absint( $post_id ) . '|' . $authors );
	}

	/**
	 * Intercept export requests before theme output.
	 */
	public static function maybe_download() {
		if ( empty( $_GET['citekit_abc_export'] ) || empty( $_GET['citekit_abc_post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$format  = sanitize_key( wp_unslash( $_GET['citekit_abc_export'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post_id = absint( $_GET['citekit_abc_post'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if (
			! in_array( $format, self::enabled_formats(), true )
			|| ! $post_id
			|| ! is_post_publicly_viewable( $post_id )
			|| post_password_required( $post_id )
		) {
			status_header( 404 );
			nocache_headers();
			exit;
		}

		// Manual authors are only honoured with a valid signature; otherwise the
		// export falls back to the post's own resolved authors.
		$manual_authors = '';
		if ( isset( $_GET['citekit_abc_authors'], $_GET['citekit_abc_sig'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw_authors = (string) wp_unslash( $_GET['citekit_abc_authors'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified against the signature before use, then sanitized.
			$signature   = sanitize_text_field( wp_unslash( $_GET['citekit_abc_sig'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( hash_equals( self::sign( $post_id, $raw_authors ), $signature ) ) {
				$manual_authors = sanitize_textarea_field( $raw_authors );
			}
		}

		$data = CITEKIT_ABC_Citation::build( $manual_authors, $post_id );
		$slug = sanitize_title( get_the_title( $post_id ) );
		$slug = $slug ? $slug : 'citation';

		switch ( $format ) {
			case 'bibtex':
				$content_type = 'application/x-bibtex; charset=utf-8';
				$extension    = 'bib';
				$body         = self::bibtex( $data, $slug );
				break;
			case 'ris':
				$content_type = 'application/x-research-info-systems; charset=utf-8';
				$extension    = 'ris';
				$body         = self::ris( $data );
				break;
			default:
				$content_type = 'application/vnd.citationstyles.csl+json; charset=utf-8';
				$extension    = 'json';
				$body         = wp_json_encode( self::csl_json( $data, $slug ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				break;
		}

		// Public, non-personalised data: let browsers and page caches reuse it.
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'Content-Type: ' . $content_type );
		header( 'Content-Disposition: attachment; filename="' . $slug . '.' . $extension . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private static function bibtex( array $data, $slug ) {
		$key = preg_replace( '/[^A-Za-z0-9_-]/', '', $slug . ( isset( $data['year'] ) ? $data['year'] : '' ) );
		$key = $key ? $key : 'citekit';

		$corporate = isset( $data['author_type'] ) && 'organization' === $data['author_type'];
		$authors   = self::bibtex_authors( isset( $data['authors'] ) ? $data['authors'] : array(), $corporate );

		$fields = array(
			'title'        => isset( $data['title'] ) ? $data['title'] : '',
			'year'         => isset( $data['year'] ) ? $data['year'] : '',
			'howpublished' => isset( $data['site'] ) ? $data['site'] : '',
			'url'          => isset( $data['url'] ) ? $data['url'] : '',
			'doi'          => isset( $data['doi'] ) ? $data['doi'] : '',
			'volume'       => isset( $data['volume'] ) ? $data['volume'] : '',
			'number'       => isset( $data['issue'] ) ? $data['issue'] : '',
			'publisher'    => isset( $data['publisher'] ) ? $data['publisher'] : '',
		);

		$lines = array( '@misc{' . $key . ',' );
		if ( '' !== $authors ) {
			// Already escaped per name, so organization braces survive.
			$lines[] = '  author = {' . $authors . '},';
		}
		foreach ( $fields as $name => $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			$lines[] = '  ' . $name . ' = {' . self::bibtex_escape( $value ) . '},';
		}
		if ( count( $lines ) > 1 ) {
			$last = array_pop( $lines );
			$lines[] = rtrim( $last, ',' );
		}
		$lines[] = '}';
		return implode( "\n", $lines ) . "\n";
	}

	private static function ris( array $data ) {
		$lines = array( 'TY  - ELEC' );
		foreach ( isset( $data['authors'] ) && is_array( $data['authors'] ) ? $data['authors'] : array() as $author ) {
			$name = isset( $author['display_name'] ) ? trim( (string) $author['display_name'] ) : '';
			if ( $name ) {
				$lines[] = 'AU  - ' . self::single_line( $name );
			}
		}

		$map = array(
			'TI' => 'title',
			'T2' => 'site',
			'PY' => 'year',
			'DA' => 'date',
			'DO' => 'doi',
			'VL' => 'volume',
			'IS' => 'issue',
			'PB' => 'publisher',
			'UR' => 'url',
		);
		foreach ( $map as $tag => $key ) {
			if ( ! empty( $data[ $key ] ) ) {
				$lines[] = $tag . '  - ' . self::single_line( $data[ $key ] );
			}
		}
		$lines[] = 'ER  -';
		return implode( "\r\n", $lines ) . "\r\n";
	}

	private static function csl_json( array $data, $slug ) {
		$authors = array();
		foreach ( isset( $data['authors'] ) && is_array( $data['authors'] ) ? $data['authors'] : array() as $author ) {
			$given  = isset( $author['given_name'] ) ? trim( (string) $author['given_name'] ) : '';
			$family = isset( $author['family_name'] ) ? trim( (string) $author['family_name'] ) : '';
			$name   = isset( $author['display_name'] ) ? trim( (string) $author['display_name'] ) : '';
			if ( $given || $family ) {
				$item = array();
				if ( $given ) {
					$item['given'] = $given;
				}
				if ( $family ) {
					$item['family'] = $family;
				}
				$authors[] = $item;
			} elseif ( $name ) {
				$authors[] = array( 'literal' => $name );
			}
		}

		$out = array(
			'id'              => $slug,
			'type'            => 'webpage',
			'title'           => isset( $data['title'] ) ? $data['title'] : '',
			'author'          => $authors,
			'container-title' => isset( $data['site'] ) ? $data['site'] : '',
			'URL'             => isset( $data['url'] ) ? $data['url'] : '',
		);

		if ( ! empty( $data['date'] ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $data['date'], $m ) ) {
			$out['issued'] = array( 'date-parts' => array( array( (int) $m[1], (int) $m[2], (int) $m[3] ) ) );
		}
		foreach ( array( 'DOI' => 'doi', 'volume' => 'volume', 'issue' => 'issue', 'publisher' => 'publisher' ) as $out_key => $data_key ) {
			if ( ! empty( $data[ $data_key ] ) ) {
				$out[ $out_key ] = $data[ $data_key ];
			}
		}
		return $out;
	}

	/**
	 * BibTeX author list. Organization names are wrapped in an extra brace
	 * group so reference managers don't parse "Example Journal" as a person
	 * named Journal, E.
	 *
	 * @param array $authors   Resolved authors.
	 * @param bool  $corporate Whether the authors are organizations.
	 * @return string Escaped author field value.
	 */
	private static function bibtex_authors( array $authors, $corporate = false ) {
		$names = array();
		foreach ( $authors as $author ) {
			$is_org = $corporate || ( isset( $author['source'] ) && 'site' === $author['source'] );
			if ( ! $is_org && ! empty( $author['family_name'] ) ) {
				$name = trim( (string) $author['family_name'] . ', ' . ( isset( $author['given_name'] ) ? (string) $author['given_name'] : '' ), ', ' );
			} else {
				$name = isset( $author['display_name'] ) ? trim( (string) $author['display_name'] ) : '';
			}
			if ( '' === $name ) {
				continue;
			}
			$name    = self::bibtex_escape( $name );
			$names[] = $is_org ? '{' . $name . '}' : $name;
		}
		return implode( ' and ', $names );
	}

	private static function bibtex_escape( $value ) {
		return str_replace( array( '\\', '{', '}' ), array( '\\\\', '\\{', '\\}' ), self::single_line( $value ) );
	}

	private static function single_line( $value ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) ) );
	}
}
