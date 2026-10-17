<?php
/**
 * Publisher citation templates: storage, lookup and rendering.
 *
 * Templates are created and edited with the Premium template builder. Rendering
 * lives here, in the shared code, so citations that are already published keep
 * displaying if a licence lapses; only management is gated.
 *
 * @package AuthorBoxCitation
 */

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation_Templates {
	const OPTION         = 'citekit_abc_citation_templates';
	const SCHEMA_VERSION = 1;

	const FIELD_TYPES  = array( 'text', 'date', 'url', 'number' );
	const DATE_FORMATS = array( 'as_entered', 'Y', 'Y-m-d', 'F j, Y', 'j F Y', 'F Y' );
	const INHERIT      = array( '', 'post_title', 'post_url', 'post_date', 'post_year', 'post_authors', 'site_name' );
	const SEGMENT_WHEN = array( 'between', 'always' );

	const MAX_TEMPLATES   = 50;
	const MAX_FIELDS      = 30;
	const MAX_SEGMENTS    = 60;
	const MAX_KEY_LENGTH  = 40;
	const MAX_VALUE_CHARS = 2000;
	const MAX_TEXT_CHARS  = 200;

	/**
	 * Attribute names that already mean something to [cite_this_article] or to
	 * the block, so they can never be used as template attribute keys.
	 */
	const RESERVED_KEYS = array(
		'template', 'post_id', 'authors', 'author', 'author_type', 'display', 'label',
		'export', 'style', 'style_switcher', 'toggle', 'title', 'url', 'published',
		'site', 'site_name', 'id', 'class', 'type', 'format', 'values', 'template_values',
	);

	private static $cache = null;

	/* --------------------------------------------------------------------
	 * Storage
	 * ----------------------------------------------------------------- */

	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( self::OPTION, array() );
		$list   = ( is_array( $stored ) && isset( $stored['templates'] ) && is_array( $stored['templates'] ) ) ? $stored['templates'] : array();

		$out = array();
		foreach ( $list as $id => $template ) {
			if ( is_array( $template ) && ! empty( $template['id'] ) && ! empty( $template['slug'] ) ) {
				$out[ (string) $template['id'] ] = self::normalize_stored( $template );
			}
		}
		self::$cache = $out;
		return $out;
	}

	public static function save_all( array $templates ) {
		$clean = array();
		foreach ( $templates as $template ) {
			if ( is_array( $template ) && ! empty( $template['id'] ) ) {
				$clean[ (string) $template['id'] ] = $template;
			}
		}
		self::$cache = null;
		$ok = update_option(
			self::OPTION,
			array(
				'schema'    => self::SCHEMA_VERSION,
				'templates' => $clean,
			),
			true
		);
		self::$cache = null;
		return $ok;
	}

	public static function flush_cache() {
		self::$cache = null;
	}

	public static function get( $id ) {
		$all = self::all();
		$id  = (string) $id;
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Resolve a template reference from a shortcode or block: current slug,
	 * then any previous slug, then the stable id.
	 */
	public static function find( $ref ) {
		$ref = strtolower( trim( (string) $ref ) );
		if ( '' === $ref ) {
			return null;
		}
		$all = self::all();
		foreach ( $all as $template ) {
			if ( $template['slug'] === $ref ) {
				return $template;
			}
		}
		foreach ( $all as $template ) {
			if ( in_array( $ref, $template['previous_slugs'], true ) ) {
				return $template;
			}
		}
		return isset( $all[ $ref ] ) ? $all[ $ref ] : null;
	}

	public static function new_id() {
		$all = self::all();
		do {
			$id = 'tpl_' . strtolower( wp_generate_password( 10, false, false ) );
		} while ( isset( $all[ $id ] ) );
		return $id;
	}

	/**
	 * Defensive normalization of a stored template, so a hand-edited or
	 * partially written option can never produce warnings at render time.
	 */
	public static function normalize_stored( array $t ) {
		$fields = array();
		foreach ( isset( $t['fields'] ) && is_array( $t['fields'] ) ? $t['fields'] : array() as $f ) {
			if ( ! is_array( $f ) || empty( $f['key'] ) || ! self::valid_key_format( $f['key'] ) ) {
				continue;
			}
			$fields[] = array(
				'key'         => (string) $f['key'],
				'label'       => isset( $f['label'] ) ? (string) $f['label'] : (string) $f['key'],
				'type'        => isset( $f['type'] ) && in_array( $f['type'], self::FIELD_TYPES, true ) ? $f['type'] : 'text',
				'required'    => ! empty( $f['required'] ),
				'default'     => isset( $f['default'] ) ? (string) $f['default'] : '',
				'date_format' => isset( $f['date_format'] ) && in_array( $f['date_format'], self::DATE_FORMATS, true ) ? $f['date_format'] : 'as_entered',
				'inherit'     => isset( $f['inherit'] ) && in_array( $f['inherit'], self::INHERIT, true ) ? $f['inherit'] : '',
				'help'        => isset( $f['help'] ) ? (string) $f['help'] : '',
				'sample'      => isset( $f['sample'] ) ? (string) $f['sample'] : '',
			);
		}

		$segments = array();
		foreach ( isset( $t['segments'] ) && is_array( $t['segments'] ) ? $t['segments'] : array() as $s ) {
			if ( ! is_array( $s ) || empty( $s['type'] ) ) {
				continue;
			}
			if ( 'field' === $s['type'] && ! empty( $s['field'] ) ) {
				$segments[] = array(
					'type'     => 'field',
					'field'    => (string) $s['field'],
					'prefix'   => isset( $s['prefix'] ) ? (string) $s['prefix'] : '',
					'suffix'   => isset( $s['suffix'] ) ? (string) $s['suffix'] : '',
					'fallback' => isset( $s['fallback'] ) ? (string) $s['fallback'] : '',
				);
			} elseif ( 'text' === $s['type'] && isset( $s['text'] ) && '' !== (string) $s['text'] ) {
				$segments[] = array(
					'type' => 'text',
					'text' => (string) $s['text'],
					'when' => isset( $s['when'] ) && in_array( $s['when'], self::SEGMENT_WHEN, true ) ? $s['when'] : 'between',
				);
			}
		}

		return array(
			'id'             => (string) $t['id'],
			'name'           => isset( $t['name'] ) ? (string) $t['name'] : (string) $t['slug'],
			'slug'           => (string) $t['slug'],
			'previous_slugs' => isset( $t['previous_slugs'] ) && is_array( $t['previous_slugs'] ) ? array_values( array_map( 'strval', $t['previous_slugs'] ) ) : array(),
			'description'    => isset( $t['description'] ) ? (string) $t['description'] : '',
			'output_label'   => isset( $t['output_label'] ) ? (string) $t['output_label'] : '',
			'fields'         => $fields,
			'segments'       => $segments,
			'version'        => isset( $t['version'] ) ? (int) $t['version'] : self::SCHEMA_VERSION,
			'revision'       => isset( $t['revision'] ) ? (int) $t['revision'] : 1,
			'created'        => isset( $t['created'] ) ? (int) $t['created'] : 0,
			'modified'       => isset( $t['modified'] ) ? (int) $t['modified'] : 0,
			'modified_by'    => isset( $t['modified_by'] ) ? (int) $t['modified_by'] : 0,
		);
	}

	/* --------------------------------------------------------------------
	 * Keys
	 * ----------------------------------------------------------------- */

	public static function normalize_key( $raw ) {
		$key = strtolower( trim( (string) $raw ) );
		$key = preg_replace( '/[\s\-]+/', '_', $key );
		$key = preg_replace( '/[^a-z0-9_]/', '', $key );
		$key = preg_replace( '/_+/', '_', $key );
		return trim( $key, '_' );
	}

	public static function valid_key_format( $key ) {
		$key = (string) $key;
		return (bool) preg_match( '/^[a-z][a-z0-9_]*$/', $key ) && strlen( $key ) <= self::MAX_KEY_LENGTH;
	}

	public static function is_reserved_key( $key ) {
		return in_array( (string) $key, self::RESERVED_KEYS, true );
	}

	/* --------------------------------------------------------------------
	 * Values
	 * ----------------------------------------------------------------- */

	/**
	 * Plain-text cleaning for a supplied value. Entities are decoded first so
	 * &quot; &#91; &#93; work inside shortcode attributes; tags are stripped and
	 * whitespace collapsed. Output is escaped later, at render time.
	 */
	public static function clean_text( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = wp_check_invalid_utf8( $value, true );
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/[\x00-\x1F\x7F]/u', ' ', $value );
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return trim( (string) $value );
	}

	/**
	 * Like clean_text(), but keeps a single leading/trailing space, because
	 * prefixes, suffixes and literal text are where publishers put spacing.
	 */
	public static function clean_affix( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = wp_check_invalid_utf8( $value, true );
		// wp_strip_all_tags() trims, which would eat meaningful spacing here.
		$value = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $value );
		$value = strip_tags( (string) $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		return (string) $value;
	}

	public static function strlen( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * Validate and format one value for a field.
	 *
	 * @return array{ok:bool,value:string,reason:string}
	 */
	public static function format_value( array $field, $raw ) {
		$value = self::clean_text( $raw );
		if ( '' === $value ) {
			return array( 'ok' => true, 'value' => '', 'reason' => '' );
		}
		if ( self::strlen( $value ) > self::MAX_VALUE_CHARS ) {
			return array( 'ok' => false, 'value' => '', 'reason' => 'too_long' );
		}

		switch ( $field['type'] ) {
			case 'number':
				if ( ! preg_match( '/^-?\d+(?:[.,]\d+)*$/', $value ) ) {
					return array( 'ok' => false, 'value' => '', 'reason' => 'not_a_number' );
				}
				return array( 'ok' => true, 'value' => $value, 'reason' => '' );

			case 'url':
				$parts = wp_parse_url( $value );
				if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
					return array( 'ok' => false, 'value' => '', 'reason' => 'not_a_url' );
				}
				$url = esc_url_raw( $value, array( 'http', 'https' ) );
				if ( '' === $url ) {
					return array( 'ok' => false, 'value' => '', 'reason' => 'not_a_url' );
				}
				return array( 'ok' => true, 'value' => $url, 'reason' => '' );

			case 'date':
				$date = self::format_date( $value, isset( $field['date_format'] ) ? $field['date_format'] : 'as_entered' );
				if ( null === $date ) {
					return array( 'ok' => false, 'value' => '', 'reason' => 'not_a_date' );
				}
				return array( 'ok' => true, 'value' => $date, 'reason' => '' );

			case 'text':
			default:
				return array( 'ok' => true, 'value' => $value, 'reason' => '' );
		}
	}

	/**
	 * Accepts YYYY, YYYY-MM or YYYY-MM-DD. Partial dates are never padded with
	 * an invented month or day: a format that needs more precision than the
	 * value has falls back to the precision the value does have.
	 *
	 * @return string|null Null when the value is not a valid date.
	 */
	public static function format_date( $value, $format ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{4})(?:-(\d{1,2})(?:-(\d{1,2}))?)?$/', $value, $m ) ) {
			return null;
		}
		$y = (int) $m[1];
		$mo = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$d = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;

		if ( $mo && ( $mo < 1 || $mo > 12 ) ) {
			return null;
		}
		if ( $d && ! checkdate( $mo, $d, $y ) ) {
			return null;
		}
		if ( 'as_entered' === $format ) {
			return $value;
		}

		$tz = new DateTimeZone( 'UTC' );
		if ( ! $mo ) {
			return (string) $y;
		}
		if ( 'Y' === $format ) {
			return (string) $y;
		}
		if ( ! $d ) {
			if ( 'Y-m-d' === $format ) {
				return sprintf( '%04d-%02d', $y, $mo );
			}
			$ts = gmmktime( 0, 0, 0, $mo, 1, $y );
			return wp_date( 'F Y', $ts, $tz );
		}
		$ts = gmmktime( 0, 0, 0, $mo, $d, $y );
		return wp_date( $format, $ts, $tz );
	}

	/**
	 * Explicit, per-field inheritance from the current post. Only used when a
	 * field is configured to inherit and the editor supplied no value.
	 */
	public static function inherited_value( $source, $post_id ) {
		$post_id = absint( $post_id );
		if ( 'site_name' === $source ) {
			return wp_strip_all_tags( get_bloginfo( 'name' ) );
		}
		if ( ! $post_id || ! get_post( $post_id ) ) {
			return '';
		}
		switch ( $source ) {
			case 'post_title':
				return wp_strip_all_tags( get_the_title( $post_id ) );
			case 'post_url':
				return (string) get_permalink( $post_id );
			case 'post_date':
				return (string) get_the_date( 'Y-m-d', $post_id );
			case 'post_year':
				return (string) get_the_date( 'Y', $post_id );
			case 'post_authors':
				return CITEKIT_ABC_Authors::display_list( CITEKIT_ABC_Authors::resolve( $post_id ) );
		}
		return '';
	}

	/* --------------------------------------------------------------------
	 * Rendering
	 * ----------------------------------------------------------------- */

	/**
	 * Build the citation text for a template and a set of supplied values.
	 *
	 * @return array{text:string,complete:bool,missing:array,invalid:array,unknown:array,resolved:array}
	 */
	public static function build_text( array $template, array $values, $post_id = 0 ) {
		$resolved = array();
		$missing  = array();
		$invalid  = array();
		$known    = array();

		foreach ( $template['fields'] as $field ) {
			$key           = $field['key'];
			$known[ $key ] = true;
			$raw           = isset( $values[ $key ] ) ? $values[ $key ] : '';
			$result        = self::format_value( $field, $raw );

			if ( ! $result['ok'] ) {
				$invalid[ $key ] = $result['reason'];
			}
			$value = $result['ok'] ? $result['value'] : '';

			if ( '' === $value && '' !== $field['inherit'] ) {
				$inherited = self::format_value( $field, self::inherited_value( $field['inherit'], $post_id ) );
				$value     = $inherited['ok'] ? $inherited['value'] : '';
			}
			if ( '' === $value && '' !== $field['default'] ) {
				$default = self::format_value( $field, $field['default'] );
				$value   = $default['ok'] ? $default['value'] : '';
			}
			if ( '' === $value && $field['required'] ) {
				$missing[] = $key;
			}
			$resolved[ $key ] = $value;
		}

		$unknown = array();
		foreach ( array_keys( $values ) as $supplied ) {
			if ( ! isset( $known[ $supplied ] ) ) {
				$unknown[] = (string) $supplied;
			}
		}

		$complete = empty( $missing );
		$text     = $complete ? self::assemble( $template['segments'], $resolved ) : '';

		if ( '' === $text ) {
			$complete = false;
		}

		return array(
			'text'     => $text,
			'complete' => $complete,
			'missing'  => $missing,
			'invalid'  => $invalid,
			'unknown'  => $unknown,
			'resolved' => $resolved,
		);
	}

	/**
	 * Join ordered segments. A field segment with no value disappears together
	 * with its prefix and suffix (unless it has fallback text). A literal text
	 * segment marked "between" only appears when visible field output exists on
	 * both sides of it. Punctuation at the joins is repaired so an omitted
	 * optional part never leaves ". ." or ", ." behind.
	 */
	public static function assemble( array $segments, array $resolved ) {
		$items = array();
		foreach ( $segments as $segment ) {
			if ( 'field' === $segment['type'] ) {
				$value = isset( $resolved[ $segment['field'] ] ) ? (string) $resolved[ $segment['field'] ] : '';
				if ( '' === $value ) {
					$value = (string) $segment['fallback'];
				}
				if ( '' === $value ) {
					$items[] = null;
					continue;
				}
				$items[] = array(
					'field' => true,
					'text'  => self::join( array( $segment['prefix'], $value, $segment['suffix'] ) ),
				);
			} else {
				$items[] = array(
					'field' => false,
					'text'  => (string) $segment['text'],
					'when'  => $segment['when'],
				);
			}
		}

		$count = count( $items );
		$parts = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$item = $items[ $i ];
			if ( null === $item ) {
				continue;
			}
			if ( ! $item['field'] && 'between' === $item['when'] ) {
				$before = false;
				$after  = false;
				for ( $j = 0; $j < $i; $j++ ) {
					if ( null !== $items[ $j ] && $items[ $j ]['field'] ) {
						$before = true;
						break;
					}
				}
				for ( $j = $i + 1; $j < $count; $j++ ) {
					if ( null !== $items[ $j ] && $items[ $j ]['field'] ) {
						$after = true;
						break;
					}
				}
				if ( ! $before || ! $after ) {
					continue;
				}
			}
			$parts[] = $item['text'];
		}

		$text = self::join( $parts );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = preg_replace( '/^\s*(?:[,;:.]\s+)+/u', '', $text );
		$text = preg_replace( '/[\s,;:]+$/u', '', $text );
		return trim( (string) $text );
	}

	/**
	 * Concatenate pieces, repairing punctuation at each join only — never
	 * inside a value.
	 */
	public static function join( array $pieces ) {
		$out = '';
		foreach ( $pieces as $piece ) {
			$piece = (string) $piece;
			if ( '' === $piece ) {
				continue;
			}
			if ( '' === $out ) {
				$out = $piece;
				continue;
			}
			$lead = ltrim( $piece );
			// Only separator punctuation (followed by a space or the end) is
			// repaired, so a value such as ".NET" is never touched.
			if ( preg_match( '/^[.,;:](?:[\s"\'\x{201D}\x{2019})\]]|$)/u', $lead ) ) {
				$tail = rtrim( $out );
				$last = '' === $tail ? '' : substr( $tail, -1 );
				if ( '' !== $last && false !== strpos( '.!?', $last ) ) {
					// "Inc." + ". " → "Inc. " ; "Why?" + ", " → "Why? "
					$piece = substr( $lead, 1 );
					$out   = $tail;
				} elseif ( '' !== $last && false !== strpos( ',;:', $last ) ) {
					// "Title, " + ". " → "Title. "
					$out   = substr( $tail, 0, -1 );
					$piece = $lead;
				} else {
					// "Title " + ". " → "Title. "
					$out   = $tail;
					$piece = $lead;
				}
			}
			$out .= $piece;
		}
		return $out;
	}

	/* --------------------------------------------------------------------
	 * Instance rendering (shortcode + block)
	 * ----------------------------------------------------------------- */

	/**
	 * Whether template management (builder, block picker) is available.
	 * Single gate point, mirroring CITEKIT_ABC_Renderer::branding_unlocked().
	 */
	public static function management_unlocked() {
		return (bool) apply_filters( 'citekit_abc_citation_templates_unlocked', class_exists( 'CITEKIT_ABC_Template_Builder' ) );
	}

	/**
	 * Values from shortcode attributes: only keys the template declares, with
	 * the hyphenated spelling of a key accepted as well.
	 */
	public static function values_from_atts( array $template, array $atts ) {
		$values = array();
		$known  = array();
		foreach ( $template['fields'] as $field ) {
			$key           = $field['key'];
			$known[ $key ] = true;
			$alt           = str_replace( '_', '-', $key );
			if ( isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ) {
				$values[ $key ] = (string) $atts[ $key ];
			} elseif ( isset( $atts[ $alt ] ) && is_scalar( $atts[ $alt ] ) ) {
				$values[ $key ] = (string) $atts[ $alt ];
			}
		}
		// Report anything left over (minus reserved control attributes) as unknown.
		foreach ( $atts as $name => $value ) {
			if ( ! is_string( $name ) ) {
				continue;
			}
			$norm = str_replace( '-', '_', $name );
			if ( isset( $known[ $norm ] ) || self::is_reserved_key( $norm ) ) {
				continue;
			}
			$values[ $norm ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $values;
	}

	/**
	 * Render one template citation through the standard citation panel.
	 *
	 * @param string $ref     Template slug, previous slug or id.
	 * @param array  $values  Attribute values keyed by template field key.
	 * @param array  $display display / toggle / label controls.
	 */
	public static function render_instance( $ref, array $values, array $display = array() ) {
		$display = wp_parse_args(
			$display,
			array(
				'display' => 'panel',
				'toggle'  => '',
				'label'   => '',
				'post_id' => 0,
			)
		);

		$post_id  = absint( $display['post_id'] ) ? absint( $display['post_id'] ) : (int) get_the_ID();
		$template = self::find( $ref );

		if ( null === $template ) {
			return self::diagnostic(
				$post_id,
				/* translators: %s: template slug as written in the shortcode or block. */
				sprintf( __( 'Citation not shown: there is no publisher citation template called “%s”.', 'author-box-citation' ), (string) $ref )
			);
		}

		$built = self::build_text( $template, $values, $post_id );
		$notes = self::diagnostic_notes( $template, $built );

		if ( ! $built['complete'] ) {
			return self::diagnostic( $post_id, implode( ' ', $notes ) );
		}

		$label = self::clean_text( $display['label'] );
		if ( '' === $label ) {
			$label = '' !== $template['output_label'] ? $template['output_label'] : __( 'Citation', 'author-box-citation' );
		}

		$html = CITEKIT_ABC_Renderer::render_custom_citation(
			$built['text'],
			array(
				'display'  => $display['display'],
				'toggle'   => $display['toggle'],
				'label'    => $label,
				'template' => $template['slug'],
			)
		);

		if ( ! empty( $notes ) ) {
			$html .= self::diagnostic( $post_id, implode( ' ', $notes ), 'notice' );
		}
		return $html;
	}

	private static function diagnostic_notes( array $template, array $built ) {
		$notes = array();
		if ( ! empty( $built['missing'] ) ) {
			$notes[] = sprintf(
				/* translators: 1: template name, 2: comma-separated attribute keys. */
				__( 'Citation not shown: “%1$s” needs a value for %2$s.', 'author-box-citation' ),
				$template['name'],
				implode( ', ', $built['missing'] )
			);
		}
		if ( ! empty( $built['invalid'] ) ) {
			$bits = array();
			foreach ( $built['invalid'] as $key => $reason ) {
				$bits[] = $key . ' (' . self::reason_label( $reason ) . ')';
			}
			$notes[] = sprintf(
				/* translators: %s: list of attribute keys with reasons. */
				__( 'Ignored invalid values: %s.', 'author-box-citation' ),
				implode( ', ', $bits )
			);
		}
		if ( ! empty( $built['unknown'] ) ) {
			$notes[] = sprintf(
				/* translators: %s: comma-separated attribute names. */
				__( 'Unknown attributes ignored: %s.', 'author-box-citation' ),
				implode( ', ', array_map( 'sanitize_key', $built['unknown'] ) )
			);
		}
		if ( empty( $built['missing'] ) && '' === $built['text'] ) {
			$notes[] = __( 'Citation not shown: the template produced no text.', 'author-box-citation' );
		}
		return $notes;
	}

	public static function reason_label( $reason ) {
		$labels = array(
			'too_long'     => __( 'too long', 'author-box-citation' ),
			'not_a_number' => __( 'not a number', 'author-box-citation' ),
			'not_a_url'    => __( 'not an http or https address', 'author-box-citation' ),
			'not_a_date'   => __( 'use YYYY, YYYY-MM or YYYY-MM-DD', 'author-box-citation' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : (string) $reason;
	}

	/**
	 * Problems are shown only to people who can edit the post (and in the
	 * editor preview). Readers get nothing rather than a broken citation.
	 */
	public static function can_see_diagnostics( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id ) {
			return current_user_can( 'edit_post', $post_id );
		}
		return current_user_can( 'edit_posts' );
	}

	private static function diagnostic( $post_id, $message, $kind = 'error' ) {
		if ( '' === trim( (string) $message ) || ! self::can_see_diagnostics( $post_id ) ) {
			return '';
		}
		return sprintf(
			'<p class="ck-abc-template-note ck-abc-template-note--%1$s" role="note">%2$s</p>',
			esc_attr( 'notice' === $kind ? 'notice' : 'error' ),
			esc_html( str_replace( array( '[', ']' ), '', (string) $message ) )
		);
	}

	/**
	 * Data handed to the block editor: what an editor needs to fill in values,
	 * never the rendering rules.
	 */
	public static function editor_data() {
		$out = array();
		foreach ( self::all() as $template ) {
			$fields = array();
			foreach ( $template['fields'] as $field ) {
				$fields[] = array(
					'key'      => $field['key'],
					'label'    => $field['label'],
					'type'     => $field['type'],
					'required' => (bool) $field['required'],
					'default'  => $field['default'],
					'inherit'  => $field['inherit'],
					'help'     => $field['help'],
				);
			}
			$out[] = array(
				'id'          => $template['id'],
				'slug'        => $template['slug'],
				'name'        => $template['name'],
				'description' => $template['description'],
				'label'       => $template['output_label'],
				'fields'      => $fields,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return $out;
	}
}
