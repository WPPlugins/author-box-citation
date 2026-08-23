<?php
/**
 * Shared HTML renderer for the Author Box.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Renderer {

	const LAYOUTS        = array( 'horizontal', 'vertical' );
	const AUTHOR_LAYOUTS = array( 'combined', 'individual' );
	const IMAGE_MODES    = array( 'single', 'individual', 'none' );
	const AVATAR_SHAPES  = array( 'round', 'square' );
	const AVATAR_SIZES   = array( 'sm', 'md', 'lg' );

	const AVATAR_PX = array(
		'sm' => 64,
		'md' => 88,
		'lg' => 112,
	);

	/**
	 * Render an author box.
	 *
	 * Author presentation and citation generation intentionally share the same
	 * resolved author collection, while remaining independent renderers. This
	 * prevents a visual single-author field from replacing a multi-author
	 * citation byline.
	 *
	 * @param array $args Render arguments.
	 * @return string
	 */
	public static function render( array $args ) {
		$defaults = array(
			'name'            => '',
			'description'     => '',
			'tagline'         => '',
			'image'           => '',
			'layout'          => 'horizontal',
			'author_layout'   => 'combined',
			'image_mode'      => 'single',
			'avatar_shape'    => 'round',
			'avatar_size'     => 'md',
			'citation_authors'=> array(),
			'author_images'   => array(),
			'author_description_overrides' => array(),
			'title'           => '',
			'export'          => null,
			'post_id'         => 0,
		);
		$args = wp_parse_args( $args, $defaults );

		$name        = sanitize_text_field( (string) $args['name'] );
		$description = wp_kses_post( (string) $args['description'] );
		$tagline     = sanitize_text_field( (string) $args['tagline'] );
		$image       = esc_url_raw( (string) $args['image'] );
		$post_id     = absint( $args['post_id'] );
		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		$layout        = in_array( $args['layout'], self::LAYOUTS, true ) ? $args['layout'] : 'horizontal';
		$author_layout = in_array( $args['author_layout'], self::AUTHOR_LAYOUTS, true ) ? $args['author_layout'] : 'combined';
		$image_mode    = in_array( $args['image_mode'], self::IMAGE_MODES, true ) ? $args['image_mode'] : 'single';
		$avatar_shape  = in_array( $args['avatar_shape'], self::AVATAR_SHAPES, true ) ? $args['avatar_shape'] : 'round';
		$avatar_size   = in_array( $args['avatar_size'], self::AVATAR_SIZES, true ) ? $args['avatar_size'] : 'md';
		$avatar_px     = self::AVATAR_PX[ $avatar_size ];

		// Keep presentation combinations meaningful.
		if ( 'combined' === $author_layout && 'individual' === $image_mode ) {
			$image_mode = 'single';
		} elseif ( 'individual' === $author_layout && 'single' === $image_mode ) {
			$image_mode = 'individual';
		}

		$resolved_authors = CITEKIT_ABC_Authors::resolve( $post_id, $args['citation_authors'] );
		// Per-author image overrides belong to manually entered author lists.
		// Automatic WordPress/Co-Authors Plus authors should keep their own
		// profile avatars, even if stale manual image data remains in a block.
		if ( ! empty( CITEKIT_ABC_Authors::normalize_manual( $args['citation_authors'] ) ) ) {
			$resolved_authors = CITEKIT_ABC_Authors::apply_image_overrides( $resolved_authors, $args['author_images'] );
		}
		$resolved_authors = CITEKIT_ABC_Authors::apply_description_overrides(
			$resolved_authors,
			$args['author_description_overrides']
		);
		$author_count = count( $resolved_authors );

		$options      = get_option( 'citekit_abc_settings', array() );
		$auto_display = ! isset( $options['auto_display_authors'] ) || ! empty( $options['auto_display_authors'] );
		if ( '' === $name && $auto_display ) {
			$name = CITEKIT_ABC_Authors::display_list( $resolved_authors );
		}

		// Box heading: explicit title arg > global setting > automatic singular/plural.
		$box_title = sanitize_text_field( (string) $args['title'] );
		if ( '' === $box_title ) {
			$global_title = isset( $options['author_box_title'] ) ? (string) $options['author_box_title'] : '';
			$box_title    = '' !== trim( $global_title )
				? $global_title
				: ( $author_count > 1 ? __( 'About the authors', 'author-box-citation' ) : __( 'About the author', 'author-box-citation' ) );
		}

		// CiteKit link tied to the citation panel: the heading links out (default), a
		// visible reformat link, or none.
		$link_mode = isset( $options['citekit_link'] ) ? sanitize_key( (string) $options['citekit_link'] ) : 'heading';
		if ( ! in_array( $link_mode, array( 'heading', 'reformat', 'none' ), true ) ) {
			$link_mode = 'heading';
		}

		// Export formats: an explicit per-box export="…" wins; otherwise the
		// site-wide setting. export="none" hides them for this box.
		$export_raw = $args['export'];
		if ( null === $export_raw || '' === trim( (string) $export_raw ) || 'inherit' === strtolower( trim( (string) $export_raw ) ) ) {
			$export_formats = CITEKIT_ABC_Exports::enabled_formats();
		} elseif ( CITEKIT_ABC_Exports::is_disabled_value( $export_raw ) ) {
			$export_formats = array();
		} else {
			$export_formats = CITEKIT_ABC_Exports::normalize_formats( $export_raw );
		}

		$citation = CITEKIT_ABC_Citation::build( $args['citation_authors'], $post_id );
		$reformat = CITEKIT_ABC_Citation::reformat_url( $citation );

		// Resolve the combined/group avatar before building root classes so the
		// wrapper can accurately distinguish compact text-only presentations.
		$group_avatar = '';
		if ( 'combined' === $author_layout && 'single' === $image_mode ) {
			if ( ! empty( $image ) ) {
				$group_avatar = self::image_tag( $image, $name, $avatar_px );
			} elseif ( 1 === $author_count && ! empty( $resolved_authors[0] ) ) {
				$group_avatar = self::author_avatar( $resolved_authors[0], $avatar_px );
			}
		}
		$has_group_avatar = '' !== trim( $group_avatar );
		$is_compact       = (
			'combined' === $author_layout &&
			! $has_group_avatar &&
			'' === trim( $tagline ) &&
			'' === trim( wp_strip_all_tags( $description ) )
		);

		$panel_id      = 'ck-abc-panel-' . wp_unique_id();
		$eyebrow_label = $box_title;
		$root_classes  = sprintf(
			'ck-abc ck-abc--%1$s ck-abc--authors-%2$s ck-abc--images-%3$s ck-abc--avatar-%4$s ck-abc--avatar-%5$s%6$s',
			esc_attr( $layout ),
			esc_attr( $author_layout ),
			esc_attr( $image_mode ),
			esc_attr( $avatar_shape ),
			esc_attr( $avatar_size ),
			$is_compact ? ' ck-abc--compact' : ''
		);

		ob_start();
		?>
		<aside class="<?php echo esc_attr( $root_classes ); ?>" role="complementary" aria-label="<?php echo esc_attr( $eyebrow_label ); ?>">
			<div class="ck-abc__eyebrow"><?php echo esc_html( $eyebrow_label ); ?></div>

			<?php if ( 'individual' === $author_layout ) : ?>
				<?php echo self::render_individual_authors( $resolved_authors, $image_mode, $avatar_px, $layout, $tagline, $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="ck-abc__citation-area">
					<?php echo self::render_citation_controls( $panel_id, $citation, $reformat, $post_id, $args['citation_authors'], $link_mode, $export_formats ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php else : ?>
				<div class="ck-abc__inner<?php echo $has_group_avatar ? '' : ' ck-abc__inner--no-image'; ?>">
					<?php if ( $has_group_avatar ) : ?>
						<div class="ck-abc__avatar"><?php echo $group_avatar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
					<div class="ck-abc__body">
						<?php if ( ! empty( $name ) ) : ?>
							<h3 class="ck-abc__name"><?php echo esc_html( $name ); ?></h3>
						<?php endif; ?>
						<?php if ( ! empty( $tagline ) ) : ?>
							<div class="ck-abc__tagline"><?php echo esc_html( $tagline ); ?></div>
						<?php endif; ?>
						<?php if ( ! empty( $description ) ) : ?>
							<div class="ck-abc__description"><?php echo wp_kses_post( $description ); ?></div>
						<?php endif; ?>
					</div>
				</div>
				<div class="ck-abc__citation-area">
					<?php echo self::render_citation_controls( $panel_id, $citation, $reformat, $post_id, $args['citation_authors'], $link_mode, $export_formats ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render each resolved author as its own author card inside one author box.
	 *
	 * WordPress and Co-Authors Plus biographies are used automatically. Shared
	 * block tagline/description fields are retained as a fallback when there is
	 * only one resolved author, preserving the existing single-author workflow.
	 */
	private static function render_individual_authors( array $authors, $image_mode, $avatar_px, $layout, $shared_tagline, $shared_description ) {
		if ( empty( $authors ) ) {
			return '';
		}

		$count = count( $authors );
		ob_start();
		?>
		<div class="ck-abc__author-list">
			<?php foreach ( $authors as $author ) : ?>
				<?php
				$author_name = ! empty( $author['display_name'] ) ? sanitize_text_field( $author['display_name'] ) : '';
				$author_bio  = ! empty( $author['description'] ) ? wp_kses_post( $author['description'] ) : '';
				if ( 1 === $count && '' === trim( wp_strip_all_tags( $author_bio ) ) ) {
					$author_bio = $shared_description;
				}
				$author_tagline = 1 === $count ? $shared_tagline : '';
				$avatar_html    = 'individual' === $image_mode ? self::author_avatar( $author, $avatar_px ) : '';
				$has_avatar     = '' !== trim( $avatar_html );
				?>
				<div class="ck-abc__author<?php echo $has_avatar ? '' : ' ck-abc__author--no-image'; ?>">
					<?php if ( $has_avatar ) : ?>
						<div class="ck-abc__avatar"><?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
					<div class="ck-abc__author-body">
						<?php if ( $author_name ) : ?>
							<h3 class="ck-abc__name"><?php echo esc_html( $author_name ); ?></h3>
						<?php endif; ?>
						<?php if ( $author_tagline ) : ?>
							<div class="ck-abc__tagline"><?php echo esc_html( $author_tagline ); ?></div>
						<?php endif; ?>
						<?php if ( $author_bio ) : ?>
							<div class="ck-abc__description"><?php echo wp_kses_post( $author_bio ); ?></div>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the single citation toggle/panel shared by all author layouts.
	 */
	private static function render_citation_controls( $panel_id, array $citation, $reformat, $post_id, $manual_authors = array(), $link_mode = 'heading', $export_formats = array() ) {
		ob_start();
		?>
		<button
			type="button"
			class="ck-abc__cite-toggle"
			aria-expanded="false"
			aria-controls="<?php echo esc_attr( $panel_id ); ?>"
		>
			<span><?php esc_html_e( 'Cite this article', 'author-box-citation' ); ?></span>
			<svg class="ck-abc__cite-toggle-caret" viewBox="0 0 8 8" fill="none" aria-hidden="true" focusable="false"><path d="M1.5 3 L4 5.5 L6.5 3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
		</button>

		<div class="ck-abc__panel" id="<?php echo esc_attr( $panel_id ); ?>" hidden>
			<?php if ( 'heading' === $link_mode ) : ?>
				<?php $credit_url = apply_filters( 'citekit_abc_credit_url', 'https://citekit.com/' ); ?>
				<a class="ck-abc__panel-label ck-abc__panel-label--link" href="<?php echo esc_url( $credit_url ); ?>" rel="noopener"><?php esc_html_e( 'Citation', 'author-box-citation' ); ?></a>
			<?php else : ?>
				<div class="ck-abc__panel-label"><?php esc_html_e( 'Citation', 'author-box-citation' ); ?></div>
			<?php endif; ?>
			<div class="ck-abc__citation">
				<button
					type="button"
					class="ck-abc__copy"
					aria-label="<?php esc_attr_e( 'Copy citation to clipboard', 'author-box-citation' ); ?>"
					data-citation="<?php echo esc_attr( $citation['formatted'] ); ?>"
				>
					<span class="ck-abc__copy-icon" aria-hidden="true">
						<svg width="11" height="11" viewBox="0 0 16 16" fill="none" focusable="false"><rect x="4.25" y="4.25" width="8.5" height="9.5" rx="1.25" stroke="currentColor" stroke-width="1.3"/><path d="M3 11V3.5A1.5 1.5 0 0 1 4.5 2H11" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</span>
					<span class="ck-abc__copy-check" aria-hidden="true">
						<svg width="11" height="11" viewBox="0 0 16 16" fill="none" focusable="false"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</span>
					<span class="ck-abc__copy-label"><?php esc_html_e( 'Copy', 'author-box-citation' ); ?></span>
				</button>
				<p class="ck-abc__citation-text"><?php echo esc_html( $citation['formatted'] ); ?></p>
			</div>
			<?php if ( 'reformat' === $link_mode ) : ?>
				<a class="ck-abc__reformat" href="<?php echo esc_url( $reformat ); ?>" target="_blank" rel="noopener noreferrer">
					<span><?php esc_html_e( 'Reformat citation style', 'author-box-citation' ); ?></span>
					<svg class="ck-abc__reformat-arrow" width="12" height="10" viewBox="0 0 12 10" fill="none" aria-hidden="true" focusable="false"><path d="M1 5h10m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</a>
			<?php endif; ?>

			<?php if ( ! empty( $export_formats ) && $post_id ) : ?>
				<div class="ck-abc__exports" aria-label="<?php esc_attr_e( 'Export citation', 'author-box-citation' ); ?>">
					<span class="ck-abc__exports-label"><?php esc_html_e( 'Export', 'author-box-citation' ); ?></span>
					<?php foreach ( $export_formats as $format ) : ?>
						<?php $export_label = 'bibtex' === $format ? 'BibTeX' : ( 'ris' === $format ? 'RIS' : 'CSL-JSON' ); ?>
						<a class="ck-abc__export-link" href="<?php echo esc_url( CITEKIT_ABC_Exports::url( $format, $post_id, $manual_authors ) ); ?>"><?php echo esc_html( $export_label ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build an avatar for one resolved author.
	 */
	private static function author_avatar( array $author, $avatar_px ) {
		$name = ! empty( $author['display_name'] ) ? $author['display_name'] : '';

		// Explicit/manual image overrides win over profile sources.
		if ( ! empty( $author['avatar_override'] ) && ! empty( $author['avatar'] ) ) {
			return self::image_tag( $author['avatar'], $name, $avatar_px );
		}

		if ( ! empty( $author['coauthor_object'] ) && function_exists( 'coauthors_get_avatar' ) ) {
			$html = coauthors_get_avatar(
				$author['coauthor_object'],
				$avatar_px,
				'',
				$name,
				'ck-abc__avatar-img'
			);
			if ( $html ) {
				return wp_kses_post( $html );
			}
		}

		if ( ! empty( $author['avatar'] ) ) {
			return self::image_tag( $author['avatar'], $name, $avatar_px );
		}

		if ( ! empty( $author['user_id'] ) ) {
			$html = get_avatar(
				(int) $author['user_id'],
				$avatar_px,
				'',
				$name,
				array( 'class' => 'ck-abc__avatar-img' )
			);
			if ( $html ) {
				return wp_kses_post( $html );
			}
		}

		return self::placeholder_avatar( $name );
	}

	/**
	 * Build a sanitized image tag.
	 */
	private static function image_tag( $url, $alt, $size ) {
		$url = esc_url_raw( (string) $url );
		if ( ! $url ) {
			return '';
		}
		return sprintf(
			'<img src="%1$s" alt="%2$s" class="ck-abc__avatar-img" loading="lazy" decoding="async" width="%3$d" height="%3$d" />',
			esc_url( $url ),
			esc_attr( $alt ),
			absint( $size )
		);
	}

	private static function placeholder_avatar( $name ) {
		$initials = '';
		$name     = trim( (string) $name );
		if ( '' !== $name ) {
			$parts = preg_split( '/\s+/', $name );
			foreach ( $parts as $p ) {
				if ( '' !== $p ) {
					$initial = function_exists( 'mb_substr' ) ? mb_substr( $p, 0, 1 ) : substr( $p, 0, 1 );
					$initials .= function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial ) : strtoupper( $initial );
				}
				$length = function_exists( 'mb_strlen' ) ? mb_strlen( $initials ) : strlen( $initials );
				if ( $length >= 2 ) {
					break;
				}
			}
		}
		if ( '' === $initials ) {
			$initials = '?';
		}
		return sprintf(
			'<span class="ck-abc__avatar-fallback" aria-hidden="true">%s</span>',
			esc_html( $initials )
		);
	}
}
