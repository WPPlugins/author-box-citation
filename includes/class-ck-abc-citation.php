<?php
/**
 * Citation builder.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation {

	/**
	 * Build citation data for the current or supplied post.
	 *
	 * @param array|string $manual_authors Optional manual citation author names.
	 * @param int          $post_id        Optional post ID.
	 * @return array<string,mixed>
	 */
	public static function build( $manual_authors = array(), $post_id = 0 ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		$is_post = $post_id && is_post_publicly_viewable( $post_id );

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

		$authors = CITEKIT_ABC_Authors::resolve( $is_post ? $post_id : 0, $manual_authors );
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

		// With no resolvable author the citation falls back to the site name,
		// which is an organization: never invert it or shorten it to initials.
		if ( 1 === count( $authors ) && isset( $authors[0]['source'] ) && 'site' === $authors[0]['source'] ) {
			$data['author_type'] = 'organization';
		}


		/**
		 * Filter normalized citation data before it is rendered or exported.
		 *
		 * @param array $data    Citation data.
		 * @param int   $post_id Post ID.
		 */
		$data = apply_filters( 'citekit_abc_citation_data', $data, $post_id );

		return $data;
	}

	/**
	 * Validate a post ID supplied by a shortcode or template tag.
	 *
	 * Only posts the public can view, or that the current user may read, can
	 * be cited — so a post_id attribute can't surface private, draft, or
	 * non-public post types.
	 *
	 * @param mixed $raw Raw post ID.
	 * @return int Post ID, or 0 when absent or not viewable.
	 */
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

	/**
	 * Apply explicit field overrides to built citation data.
	 *
	 * Lets a shortcode cite something the current post's own metadata does not
	 * describe — a syndicated piece, a PDF, an organizational report. Only
	 * non-empty overrides are applied, so partial overrides keep the resolved
	 * values for everything else.
	 *
	 * @param array $data      Citation data from build().
	 * @param array $overrides title, url, published, site, author_type.
	 * @return array
	 */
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
		if ( '' !== $published ) {
			// Check a bare year first: strtotime( '2019' ) reads as the time 20:19.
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
		}

		return $data;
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
