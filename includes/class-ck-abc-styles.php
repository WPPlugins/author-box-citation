<?php
/**
 * Citation style formatters.
 *
 * Each style receives the same normalized citation data produced by
 * CITEKIT_ABC_Citation::build(), so author resolution (WordPress, guest
 * authors, and supported author-plugin integrations) is identical across
 * every style. Only the presentation of that data differs.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Styles {

	const DEFAULT_STYLE = 'house';

	const STYLES = array(
		'house'   => 'House style',
		'apa'     => 'APA',
		'mla'     => 'MLA',
		'chicago' => 'Chicago',
		'harvard' => 'Harvard',
	);

	/**
	 * Whether more than one style is available on this install.
	 *
	 * SINGLE GATE POINT. Return a license check here to make multi-style a
	 * premium feature; returning true keeps every style available to all.
	 */
	public static function multi_style_available() {
		return (bool) apply_filters( 'citekit_abc_multi_style', true );
	}

	public static function label( $style ) {
		$style = self::normalize( $style );
		return isset( self::STYLES[ $style ] ) ? self::STYLES[ $style ] : self::STYLES[ self::DEFAULT_STYLE ];
	}

	public static function normalize( $style ) {
		$style = strtolower( trim( (string) $style ) );
		if ( 'chicago-ad' === $style || 'chicago author-date' === $style ) {
			$style = 'chicago';
		}
		return isset( self::STYLES[ $style ] ) ? $style : self::DEFAULT_STYLE;
	}

	/**
	 * Normalize a style list such as "chicago|apa|mla" or "apa, mla".
	 *
	 * The first valid entry is the style rendered by default; the full list is
	 * what a style switcher may offer. Invalid entries are dropped, duplicates
	 * are collapsed, and an empty result falls back to the default style.
	 *
	 * @param string|array $raw Style list.
	 * @return array<int,string>
	 */
	public static function normalize_list( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/[|,\s]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		}

		$out = array();
		foreach ( (array) $parts as $part ) {
			$key = strtolower( trim( (string) $part ) );
			if ( 'chicago-ad' === $key ) {
				$key = 'chicago';
			}
			if ( isset( self::STYLES[ $key ] ) && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}

		if ( empty( $out ) ) {
			$out = array( self::DEFAULT_STYLE );
		}

		if ( ! self::multi_style_available() ) {
			$out = array( $out[0] );
		}

		return $out;
	}

	/**
	 * Format citation data in the requested style.
	 *
	 * @param string $style    Style key.
	 * @param array  $citation Data from CITEKIT_ABC_Citation::build().
	 * @return string Plain text citation.
	 */
	public static function format( $style, array $citation ) {
		$style = self::normalize( $style );

		$names = self::author_names( $citation );
		$corporate = isset( $citation['author_type'] ) && 'organization' === $citation['author_type'];
		$title = self::clean( isset( $citation['title'] ) ? $citation['title'] : '' );
		$site  = self::clean( isset( $citation['site'] ) ? $citation['site'] : '' );
		$url   = trim( (string) ( isset( $citation['url'] ) ? $citation['url'] : '' ) );
		$year  = trim( (string) ( isset( $citation['year'] ) ? $citation['year'] : '' ) );
		$date  = isset( $citation['date'] ) ? (string) $citation['date'] : '';

		switch ( $style ) {
			case 'apa':
				$out = self::join( $corporate ? $names : array_map( array( __CLASS__, 'initials' ), $names ), ', ', ' & ' );
				$out = self::period( $out ) . ' (' . $year . '). ' . self::period( $title ) . ' ' . self::period( $site ) . ' ' . $url;
				break;

			case 'mla':
				$when = self::date_parts( $date, 'mla' );
				$when = '' !== $when ? $when : $year;
				$out  = self::period( $corporate ? self::join( $names, ', ', ', and ' ) : self::invert_first( $names, ', and ' ) );
				$out .= ' "' . self::period( $title ) . '" ' . self::period( $site, ',' );
				$out .= ( '' !== $when ? ' ' . $when . ',' : '' ) . ' ' . $url . '.';
				break;

			case 'chicago':
				$when = self::date_parts( $date, 'chicago' );
				$when = '' !== $when ? $when : $year;
				$out  = self::period( $corporate ? self::join( $names, ', ', ', and ' ) : self::invert_first( $names, ', and ' ) );
				$out .= ' "' . self::period( $title ) . '" ' . self::period( $site, ',' );
				$out .= ( '' !== $when ? ' ' . $when . '.' : '' ) . ' ' . $url . '.';
				break;

			case 'harvard':
				$out = self::join( $corporate ? $names : array_map( array( __CLASS__, 'initials' ), $names ), ', ', ' and ' );
				$out .= ' (' . $year . ') ' . "\u{2018}" . rtrim( $title, '.' ) . "\u{2019}" . ', ' . self::period( $site ) . ' Available at: ' . $url;
				break;

			case 'house':
			default:
				$out = self::period( self::join( $names, ', ', ' and ' ) ) . ' (' . $year . '). ' . self::period( $title ) . ' ' . self::period( $site ) . ' ' . $url;
				break;
		}

		$out = trim( preg_replace( '/\s+/', ' ', $out ) );

		/**
		 * Filter a formatted citation string.
		 *
		 * @param string $out      Formatted citation.
		 * @param string $style    Style key.
		 * @param array  $citation Citation data.
		 */
		return apply_filters( 'citekit_abc_formatted_citation', $out, $style, $citation );
	}

	/**
	 * Format every style in a list, keyed by style.
	 *
	 * @param array $styles   Style keys.
	 * @param array $citation Citation data.
	 * @return array<string,string>
	 */
	public static function format_all( array $styles, array $citation ) {
		$out = array();
		foreach ( $styles as $style ) {
			$out[ $style ] = self::format( $style, $citation );
		}
		return $out;
	}

	private static function author_names( array $citation ) {
		$names = array();
		if ( ! empty( $citation['authors'] ) && is_array( $citation['authors'] ) ) {
			foreach ( $citation['authors'] as $author ) {
				$name = '';
				if ( is_array( $author ) ) {
					$name = ! empty( $author['citation_name'] ) ? $author['citation_name'] : '';
					if ( '' === $name && ! empty( $author['display_name'] ) ) {
						$name = $author['display_name'];
					}
				} elseif ( is_string( $author ) ) {
					$name = $author;
				}
				$name = self::clean( $name );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}

		if ( empty( $names ) && ! empty( $citation['author'] ) ) {
			$names[] = self::clean( $citation['author'] );
		}
		if ( empty( $names ) && ! empty( $citation['site'] ) ) {
			$names[] = self::clean( $citation['site'] );
		}

		return $names;
	}

	private static function clean( $s ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s ) ) );
	}

	/**
	 * "Jane Smith" => "Smith, J."
	 */
	public static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $parts ) < 2 ) {
			return (string) $name;
		}
		$last     = array_pop( $parts );
		$initials = array();
		foreach ( $parts as $part ) {
			$first = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 );
			if ( '' !== $first ) {
				$initials[] = $first . '.';
			}
		}
		return $last . ', ' . implode( ' ', $initials );
	}

	/**
	 * "Jane Smith" => "Smith, Jane"
	 */
	public static function invert( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $parts ) < 2 ) {
			return (string) $name;
		}
		$last = array_pop( $parts );
		return $last . ', ' . implode( ' ', $parts );
	}

	/**
	 * MLA/Chicago: only the first author is inverted.
	 */
	private static function invert_first( array $names, $last_sep ) {
		if ( empty( $names ) ) {
			return '';
		}
		$list    = $names;
		$list[0] = self::invert( $list[0] );
		return self::join( $list, ', ', $last_sep );
	}

	private static function join( array $items, $sep, $last_sep ) {
		$items = array_values( array_filter( $items, 'strlen' ) );
		$count = count( $items );
		if ( 0 === $count ) {
			return '';
		}
		if ( 1 === $count ) {
			return $items[0];
		}
		if ( 2 === $count ) {
			return $items[0] . $last_sep . $items[1];
		}
		$last = array_pop( $items );
		return implode( $sep, $items ) . $last_sep . $last;
	}

	/**
	 * MLA uses "4 Mar. 2026"; Chicago uses "March 4, 2026".
	 */
	private static function date_parts( $date, $style ) {
		$ts = $date ? strtotime( $date ) : false;
		if ( ! $ts ) {
			return '';
		}
		if ( 'mla' === $style ) {
			$abbr  = array( 1 => 'Jan.', 'Feb.', 'Mar.', 'Apr.', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.' );
			$month = $abbr[ (int) gmdate( 'n', $ts ) ];
			return (int) gmdate( 'j', $ts ) . ' ' . $month . ' ' . gmdate( 'Y', $ts );
		}
		return gmdate( 'F', $ts ) . ' ' . (int) gmdate( 'j', $ts ) . ', ' . gmdate( 'Y', $ts );
	}

	private static function period( $s, $mark = '.' ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return $s;
		}
		$last = substr( $s, -1 );
		if ( in_array( $last, array( '.', '!', '?', ',' ), true ) ) {
			return ( ',' === $mark && '.' === $last ) ? substr( $s, 0, -1 ) . ',' : $s;
		}
		return $s . $mark;
	}
}
