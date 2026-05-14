<?php
/**
 * Citation builder.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation {

    public static function build( $author_override = '' ) {
        $post_id = get_the_ID();
        $is_post = $post_id && 'publish' === get_post_status( $post_id );

        if ( $is_post ) {
            $title = wp_strip_all_tags( get_the_title( $post_id ) );
            $url   = get_permalink( $post_id );
            $date  = get_the_date( 'Y-m-d', $post_id );
            $year  = get_the_date( 'Y', $post_id );
            if ( ! empty( $author_override ) ) {
                $author = $author_override;
            } else {
                $author_id   = (int) get_post_field( 'post_author', $post_id );
                $author_name = $author_id ? get_the_author_meta( 'display_name', $author_id ) : '';
                $author      = $author_name ? $author_name : get_bloginfo( 'name' );
            }
        } else {
            $title  = wp_strip_all_tags( get_bloginfo( 'name' ) );
            $url    = home_url( add_query_arg( null, null ) );
            $date   = gmdate( 'Y-m-d' );
            $year   = gmdate( 'Y' );
            $author = ! empty( $author_override ) ? $author_override : get_bloginfo( 'name' );
        }

        $site      = wp_strip_all_tags( get_bloginfo( 'name' ) );
        $formatted = sprintf(
            '%1$s (%2$s). %3$s. %4$s. %5$s',
            self::ensure_trailing_period( $author ),
            $year,
            self::ensure_trailing_period( $title ),
            $site,
            $url
        );

        return array(
            'author'    => $author,
            'year'      => $year,
            'title'     => $title,
            'site'      => $site,
            'url'       => $url,
            'date'      => $date,
            'formatted' => $formatted,
        );
    }

    public static function reformat_url( array $data ) {
        return add_query_arg(
            array(
                'type'   => 'webpage',
                'title'  => rawurlencode( $data['title'] ),
                'url'    => rawurlencode( $data['url'] ),
                'author' => rawurlencode( $data['author'] ),
                'date'   => rawurlencode( $data['date'] ),
            ),
            'https://citekit.com/citation-generator/'
        );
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