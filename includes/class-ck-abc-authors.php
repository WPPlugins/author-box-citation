<?php
/**
 * Author resolution and normalization.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Authors {

	/**
	 * Resolve article authors for a post.
	 *
	 * Priority:
	 * 1. Explicit/manual authors passed by the block or shortcode.
	 * 2. Co-Authors Plus when enabled and available.
	 * 3. Native WordPress post author.
	 * 4. Site name fallback.
	 *
	 * @param int          $post_id Post ID.
	 * @param array|string $manual  Optional manual author names.
	 * @return array<int,array<string,mixed>>
	 */
	public static function resolve( $post_id = 0, $manual = array() ) {
		$manual_authors = self::normalize_manual( $manual );
		if ( ! empty( $manual_authors ) ) {
			return $manual_authors;
		}

		$post_id = absint( $post_id );
		$source  = self::get_author_source();

		if ( $post_id && 'wordpress' !== $source && self::coauthors_plus_available() ) {
			$coauthors = self::from_coauthors_plus( $post_id );
			if ( ! empty( $coauthors ) ) {
				return $coauthors;
			}
		}

		if ( $post_id ) {
			$wp_author = self::from_wordpress( $post_id );
			if ( ! empty( $wp_author ) ) {
				return $wp_author;
			}
		}

		return array(
			array(
				'display_name' => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'given_name'   => '',
				'family_name'  => '',
				'user_id'      => 0,
				'avatar'       => '',
				'description'  => '',
				'source'       => 'site',
			),
		);
	}

	/**
	 * Parse manual author input from an array or a newline/pipe/semicolon list.
	 *
	 * @param array|string $manual Raw manual authors.
	 * @return array<int,array<string,mixed>>
	 */
	public static function normalize_manual( $manual ) {
		if ( is_string( $manual ) ) {
			$manual = preg_split( '/(?:\r\n|\r|\n|\||;)+/', $manual );
		}

		if ( ! is_array( $manual ) ) {
			return array();
		}

		$authors = array();
		foreach ( $manual as $author ) {
			if ( is_array( $author ) ) {
				$name        = isset( $author['display_name'] ) ? sanitize_text_field( $author['display_name'] ) : '';
				$given       = isset( $author['given_name'] ) ? sanitize_text_field( $author['given_name'] ) : '';
				$family      = isset( $author['family_name'] ) ? sanitize_text_field( $author['family_name'] ) : '';
				$avatar      = isset( $author['avatar'] ) ? esc_url_raw( $author['avatar'] ) : '';
				$description = isset( $author['description'] ) ? wp_kses_post( $author['description'] ) : '';
				if ( '' === $name ) {
					$name = trim( $given . ' ' . $family );
				}
			} else {
				$name        = sanitize_text_field( (string) $author );
				$given       = '';
				$family      = '';
				$avatar      = '';
				$description = '';
			}

			if ( '' === $name ) {
				continue;
			}

			$authors[] = array(
				'display_name' => $name,
				'given_name'   => $given,
				'family_name'  => $family,
				'user_id'      => 0,
				'avatar'       => $avatar,
				'description'  => $description,
				'source'       => 'manual',
			);
		}

		return $authors;
	}

	/**
	 * Apply positional image overrides to resolved authors.
	 *
	 * This is primarily useful for manually entered authors, which do not have
	 * WordPress/Co-Authors Plus profile images to resolve automatically.
	 *
	 * @param array        $authors Resolved author objects.
	 * @param array|string $images  Image URLs, in author order.
	 * @return array<int,array<string,mixed>>
	 */
	public static function apply_image_overrides( array $authors, $images ) {
		$images = self::normalize_images( $images );
		if ( empty( $images ) ) {
			return $authors;
		}

		foreach ( $authors as $index => $author ) {
			if ( ! empty( $images[ $index ] ) ) {
				$authors[ $index ]['avatar'] = $images[ $index ];
				$authors[ $index ]['avatar_override'] = true;
			}
		}

		return $authors;
	}

	/**
	 * Apply per-author description overrides by display name.
	 *
	 * Blank override values intentionally fall back to the automatic WordPress
	 * or Co-Authors Plus profile description. Using names as keys means a stale
	 * override will fail closed if an author's display name changes instead of
	 * being applied to a different author by position.
	 *
	 * @param array $authors   Resolved author objects.
	 * @param mixed $overrides Associative array keyed by author display name.
	 * @return array<int,array<string,mixed>>
	 */
	public static function apply_description_overrides( array $authors, $overrides ) {
		if ( ! is_array( $overrides ) || empty( $overrides ) ) {
			return $authors;
		}

		$clean = array();
		foreach ( $overrides as $author_name => $description ) {
			$author_name = sanitize_text_field( (string) $author_name );
			if ( '' === $author_name ) {
				continue;
			}

			$description = wp_kses_post( (string) $description );
			if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
				continue;
			}

			$clean[ $author_name ] = wp_kses_post( wpautop( $description ) );
		}

		if ( empty( $clean ) ) {
			return $authors;
		}

		foreach ( $authors as $index => $author ) {
			$name = isset( $author['display_name'] ) ? sanitize_text_field( (string) $author['display_name'] ) : '';
			if ( '' !== $name && isset( $clean[ $name ] ) ) {
				$authors[ $index ]['description'] = $clean[ $name ];
				$authors[ $index ]['description_override'] = true;
			}
		}

		return $authors;
	}

	/**
	 * Normalize an array/string of author image URLs.
	 *
	 * @param array|string $images Raw image list.
	 * @return array<int,string>
	 */
	public static function normalize_images( $images ) {
		if ( is_string( $images ) ) {
			// Preserve empty positional slots (e.g. first| |third) so image
			// overrides continue to line up with the author order.
			$images = preg_split( '/\r\n|\r|\n|\||;/', $images );
		}
		if ( ! is_array( $images ) ) {
			return array();
		}

		$clean = array();
		foreach ( $images as $image ) {
			$url = esc_url_raw( (string) $image );
			$clean[] = ( $url && filter_var( $url, FILTER_VALIDATE_URL ) ) ? $url : '';
		}
		return $clean;
	}

	/**
	 * Convert Co-Authors Plus objects into Cite This Article author objects.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	private static function from_coauthors_plus( $post_id ) {
		$resolved  = array();
		$coauthors = get_coauthors( $post_id );

		if ( ! is_array( $coauthors ) ) {
			return $resolved;
		}

		foreach ( $coauthors as $author ) {
			$normalized = self::normalize_coauthor( $author );
			if ( null !== $normalized ) {
				$resolved[] = $normalized;
			}
		}

		return $resolved;
	}

	/**
	 * Normalize one Co-Authors Plus author object (a guest author or a mapped
	 * WordPress user) into a Cite This Article author.
	 *
	 * @param mixed $author Co-Authors Plus author object.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_coauthor( $author ) {
		if ( ! is_object( $author ) ) {
			return null;
		}

		$name = isset( $author->display_name ) ? sanitize_text_field( $author->display_name ) : '';
		if ( '' === $name ) {
			return null;
		}

		$user_id = isset( $author->ID ) ? absint( $author->ID ) : 0;
		$avatar  = '';
		if ( $user_id && ( ! isset( $author->type ) || 'guest-author' !== $author->type ) ) {
			$avatar = get_avatar_url( $user_id, array( 'size' => 192 ) );
		}

		$description = '';
		if ( isset( $author->description ) ) {
			$description = wp_kses_post( (string) $author->description );
		} elseif ( $user_id ) {
			$description = wp_kses_post( (string) get_the_author_meta( 'description', $user_id ) );
		}

		return array(
			'display_name'   => $name,
			'given_name'     => isset( $author->first_name ) ? sanitize_text_field( $author->first_name ) : '',
			'family_name'    => isset( $author->last_name ) ? sanitize_text_field( $author->last_name ) : '',
			'user_id'        => $user_id,
			'avatar'         => $avatar,
			'description'    => $description,
			'source'         => 'co-authors-plus',
			'coauthor_object'=> $author,
		);
	}

	/**
	 * Resolve the native WordPress author.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int,array<string,mixed>>
	 */
	private static function from_wordpress( $post_id ) {
		$author_id = (int) get_post_field( 'post_author', $post_id );
		if ( ! $author_id ) {
			return array();
		}
		$author = self::from_user( $author_id );
		return null === $author ? array() : array( $author );
	}

	/**
	 * Normalize a WordPress user into a Cite This Article author.
	 *
	 * @param int $user_id User ID.
	 * @return array<string,mixed>|null
	 */
	private static function from_user( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return null;
		}

		$name = get_the_author_meta( 'display_name', $user_id );
		if ( '' === (string) $name ) {
			return null;
		}

		return array(
			'display_name' => sanitize_text_field( $name ),
			'given_name'   => sanitize_text_field( get_the_author_meta( 'first_name', $user_id ) ),
			'family_name'  => sanitize_text_field( get_the_author_meta( 'last_name', $user_id ) ),
			'user_id'      => $user_id,
			'avatar'       => get_avatar_url( $user_id, array( 'size' => 192 ) ),
			'description'  => wp_kses_post( (string) get_the_author_meta( 'description', $user_id ) ),
			'source'       => 'wordpress',
		);
	}

	/**
	 * The author an author archive belongs to, normalized like any other
	 * author, or null when the current request isn't an author archive.
	 *
	 * Co-Authors Plus swaps the queried object for its own author object on
	 * guest-author archives (and on accounts linked to a guest profile), so
	 * that object is honoured whatever the author-source setting says: the
	 * archive belongs to that person either way.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function archive_author() {
		if ( ! is_author() ) {
			return null;
		}
		return self::from_archive_object( get_queried_object() );
	}

	/**
	 * Normalize an author archive's queried object.
	 *
	 * @param mixed $object WP_User or Co-Authors Plus author object.
	 * @return array<string,mixed>|null
	 */
	public static function from_archive_object( $object ) {
		if ( $object instanceof WP_User ) {
			return self::from_user( $object->ID );
		}
		if ( is_object( $object ) && isset( $object->type ) && 'guest-author' === $object->type ) {
			return self::normalize_coauthor( $object );
		}
		if ( is_object( $object ) && ! empty( $object->ID ) ) {
			return self::from_user( (int) $object->ID );
		}
		$author_id = absint( get_query_var( 'author' ) );
		return $author_id ? self::from_user( $author_id ) : null;
	}

	/**
	 * The author's archive URL ("all posts by this author"), or '' when the
	 * author has none: manual names and the site-name fallback don't.
	 *
	 * Co-Authors Plus filters author links, so passing the co-author's
	 * nicename yields the right URL for guest authors too.
	 *
	 * @param array $author Normalized author.
	 * @return string
	 */
	public static function author_url( array $author ) {
		$source = isset( $author['source'] ) ? $author['source'] : '';
		if ( 'co-authors-plus' === $source && ! empty( $author['coauthor_object'] ) && is_object( $author['coauthor_object'] ) ) {
			$o = $author['coauthor_object'];
			if ( ! empty( $o->ID ) && ! empty( $o->user_nicename ) ) {
				return (string) get_author_posts_url( (int) $o->ID, (string) $o->user_nicename );
			}
		}
		if ( in_array( $source, array( 'wordpress', 'co-authors-plus' ), true ) && ! empty( $author['user_id'] ) ) {
			return (string) get_author_posts_url( (int) $author['user_id'] );
		}
		return '';
	}

	/**
	 * The author's own website from their profile, or ''.
	 *
	 * @param array $author Normalized author.
	 * @return string
	 */
	public static function website( array $author ) {
		$url = '';
		if ( ! empty( $author['coauthor_object'] ) && is_object( $author['coauthor_object'] ) && ! empty( $author['coauthor_object']->website ) ) {
			$url = (string) $author['coauthor_object']->website;
		} elseif ( ! empty( $author['user_id'] ) && in_array( $author['source'] ?? '', array( 'wordpress', 'co-authors-plus' ), true ) ) {
			$url = (string) get_the_author_meta( 'user_url', (int) $author['user_id'] );
		}
		return esc_url_raw( $url );
	}

	/**
	 * How many published posts the author's archive lists, or null when it
	 * can't be counted (the link is then shown rather than hidden).
	 *
	 * @param array $author Normalized author.
	 * @return int|null
	 */
	public static function archive_post_count( array $author ) {
		$source = isset( $author['source'] ) ? $author['source'] : '';
		if ( 'co-authors-plus' === $source && ! empty( $author['coauthor_object'] ) ) {
			global $coauthors_plus;
			if ( is_object( $coauthors_plus ) && method_exists( $coauthors_plus, 'get_author_term' ) ) {
				$term = $coauthors_plus->get_author_term( $author['coauthor_object'] );
				if ( $term && isset( $term->count ) ) {
					return (int) $term->count;
				}
			}
			return null;
		}
		if ( 'wordpress' === $source && ! empty( $author['user_id'] ) ) {
			return (int) count_user_posts( (int) $author['user_id'], 'post', true );
		}
		return null;
	}

	/**
	 * Return a readable author list for the box/citation.
	 *
	 * @param array $authors Normalized authors.
	 * @return string
	 */
	public static function display_list( array $authors ) {
		$names = array();
		foreach ( $authors as $author ) {
			if ( ! empty( $author['display_name'] ) ) {
				$names[] = $author['display_name'];
			}
		}

		$count = count( $names );
		if ( 0 === $count ) {
			return '';
		}
		if ( 1 === $count ) {
			return $names[0];
		}
		if ( 2 === $count ) {
			return $names[0] . ' ' . __( 'and', 'author-box-citation' ) . ' ' . $names[1];
		}

		$last = array_pop( $names );
		return implode( ', ', $names ) . ', ' . __( 'and', 'author-box-citation' ) . ' ' . $last;
	}

	/**
	 * Whether Co-Authors Plus can currently provide authors.
	 *
	 * @return bool
	 */
	public static function coauthors_plus_available() {
		return function_exists( 'get_coauthors' );
	}

	/**
	 * Get configured automatic author source.
	 *
	 * @return string
	 */
	public static function get_author_source() {
		$options = get_option( 'citekit_abc_settings', array() );
		$source  = isset( $options['author_source'] ) ? sanitize_key( $options['author_source'] ) : 'automatic';
		return in_array( $source, array( 'automatic', 'wordpress', 'coauthors_plus' ), true ) ? $source : 'automatic';
	}
}
