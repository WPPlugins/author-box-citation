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

		$is_post = $post_id && 'publish' === get_post_status( $post_id );

		if ( $is_post ) {
			$title = wp_strip_all_tags( get_the_title( $post_id ) );
			$url   = get_permalink( $post_id );
			$date  = get_the_date( 'Y-m-d', $post_id );
			$year  = get_the_date( 'Y', $post_id );
		} else {
			$title = wp_strip_all_tags( get_bloginfo( 'name' ) );
			$url   = home_url( add_query_arg( null, null ) );
			$date  = gmdate( 'Y-m-d' );
			$year  = gmdate( 'Y' );
		}

		$authors = CITEKIT_ABC_Authors::resolve( $is_post ? $post_id : 0, $manual_authors );
		$author  = CITEKIT_ABC_Authors::citation_list( $authors );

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


		$data['formatted'] = sprintf(
			'%1$s (%2$s). %3$s %4$s. %5$s',
			self::ensure_trailing_period( $data['author'] ),
			$data['year'],
			self::ensure_trailing_period( $data['title'] ),
			$data['site'],
			$data['url']
		);

		/**
		 * Filter normalized citation data before it is rendered or exported.
		 *
		 * @param array $data    Citation data.
		 * @param int   $post_id Post ID.
		 */
		$data = apply_filters( 'citekit_abc_citation_data', $data, $post_id );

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

	private static function ensure_trailing_period( $s ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return $s;
		}
		$last = substr( $s, -1 );
		if ( in_array( $last, array( '.', '!', '?' ), true ) ) {
			return $s;
		}
		return $s . '.';
	}
}
