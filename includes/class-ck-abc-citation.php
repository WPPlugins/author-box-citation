<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation {
	public static function build( $manual_authors = array(), $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		$is_post = $post_id && is_post_publicly_viewable( $post_id );

		$details = class_exists( 'CITEKIT_ABC_Citation_Details' )
			? CITEKIT_ABC_Citation_Details::values( $is_post ? $post_id : 0 )
			: array();

		if ( $is_post ) {
			$title = wp_strip_all_tags( get_the_title( $post_id ) );
			$url   = get_permalink( $post_id );
			$date  = get_the_date( 'Y-m-d', $post_id );
			$year  = get_the_date( 'Y', $post_id );
		} else {
			$title = wp_strip_all_tags( get_bloginfo( 'name' ) );
			$url   = home_url( '/' );
			$date  = gmdate( 'Y-m-d' );
			$year  = gmdate( 'Y' );
		}

		// Authors given by a block or shortcode win over "No author" in the post's details.
		if ( ! empty( CITEKIT_ABC_Authors::normalize_manual( $manual_authors ) ) && isset( $details['author_type'] ) && 'none' === $details['author_type'] ) {
			unset( $details['author_type'] );
		}

		$manual = ( empty( $manual_authors ) && ! empty( $details['author'] ) && ! ( isset( $details['author_type'] ) && 'none' === $details['author_type'] ) )
			? (string) $details['author']
			: $manual_authors;

		$resolve_id = $is_post ? $post_id : 0;
		if ( empty( $manual ) && isset( $details['author_source'] ) && 'site' === $details['author_source'] ) {
			$resolve_id = 0;
		}

		$authors = CITEKIT_ABC_Authors::resolve( $resolve_id, $manual );
		$author  = CITEKIT_ABC_Authors::display_list( $authors );

		$data = array(
			'author'    => $author,
			'authors'   => $authors,
			'year'      => $year,
			'title'     => $title,
			'site'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'url'       => $url,
			'date'      => $date,
			'doi'       => '',
			'volume'    => '',
			'issue'     => '',
			'publisher' => '',
		);

		if ( 1 === count( $authors ) && isset( $authors[0]['source'] ) && 'site' === $authors[0]['source'] ) {
			$data['author_type'] = 'organization';
		}

		$data = self::apply_overrides( $data, $details );

		$data = apply_filters( 'citekit_abc_citation_data', $data, $post_id );

		return $data;
	}

	public static function citable_post_id( $raw ) {
		if ( ! is_numeric( $raw ) ) {
			return 0;
		}
		$id = (int) $raw;
		if ( $id <= 0 || ! get_post( $id ) ) {
			return 0;
		}
		return ( is_post_publicly_viewable( $id ) || current_user_can( 'read_post', $id ) ) ? $id : 0;
	}

	public static function apply_overrides( array $data, array $overrides ) {
		$title = isset( $overrides['title'] ) ? wp_strip_all_tags( (string) $overrides['title'] ) : '';
		if ( '' !== trim( $title ) ) {
			$data['title'] = trim( $title );
		}

		$url = isset( $overrides['url'] ) ? esc_url_raw( trim( (string) $overrides['url'] ) ) : '';
		if ( '' !== $url ) {
			$data['url'] = $url;
		}

		$site = isset( $overrides['site'] ) ? wp_strip_all_tags( (string) $overrides['site'] ) : '';
		if ( '' !== trim( $site ) ) {
			$data['site'] = trim( $site );
		}

		$published = isset( $overrides['published'] ) ? trim( (string) $overrides['published'] ) : '';

		$no_date = ! empty( $overrides['no_date'] )
			|| in_array( strtolower( $published ), array( 'n.d.', 'nd', 'none', 'no date', 'undated' ), true );
		if ( $no_date ) {
			$data['year']    = 'n.d.';
			$data['date']    = '';
			$data['no_date'] = true;
			$published       = '';
		}

		if ( '' !== $published ) {
			$data['no_date'] = false;

			if ( preg_match( '/^\d{4}$/', $published ) ) {
				$data['year'] = $published;
				$data['date'] = '';
			} else {
				$ts = strtotime( $published );
				if ( $ts ) {
					$data['date'] = gmdate( 'Y-m-d', $ts );
					$data['year'] = gmdate( 'Y', $ts );
				}
			}
		}

		$type = isset( $overrides['author_type'] ) ? strtolower( trim( (string) $overrides['author_type'] ) ) : '';
		if ( in_array( $type, array( 'organization', 'organisation', 'org', 'corporate', 'group' ), true ) ) {
			$data['author_type'] = 'organization';
		} elseif ( in_array( $type, array( 'person', 'people', 'individual' ), true ) ) {
			$data['author_type'] = 'person';
		} elseif ( self::is_no_author( $type ) ) {
			$data['author_type'] = 'none';
		}

		if ( isset( $data['author_type'] ) && 'none' === $data['author_type'] ) {
			$data['authors']   = array();
			$data['author']    = '';
			$data['no_author'] = true;
		}

		return $data;
	}

	/**
	 * "none", "no author" and similar: the work is cited title first, with no author.
	 */
	public static function is_no_author( $value ) {
		$value = strtolower( trim( (string) $value ) );
		return in_array( $value, array( 'none', 'no author', 'no-author', 'no_author', 'noauthor', 'anonymous' ), true );
	}

	public static function reformat_url( array $data ) {
		$args = array(
			'type'   => 'webpage',
			'title'  => isset( $data['title'] ) ? $data['title'] : '',
			'url'    => isset( $data['url'] ) ? $data['url'] : '',
			'author' => isset( $data['author'] ) ? $data['author'] : '',
			'date'   => isset( $data['date'] ) ? $data['date'] : '',
		);
		if ( ! empty( $data['doi'] ) ) {
			$args['doi'] = $data['doi'];
		}

		return add_query_arg( $args, 'https://citekit.com/citation-generator/' );
	}
}
