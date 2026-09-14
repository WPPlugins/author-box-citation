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

	const TOGGLES = array( 'rule', 'boxed', 'inline', 'open' );

	const AVATAR_PX = array(
		'sm' => 64,
		'md' => 88,
		'lg' => 112,
	);

	/**
	 * Render the citation on its own, with no author presentation.
	 *
	 * Used by [cite_this_article] and citekit_abc_citation() for sites that
	 * already have their own author block and only need the citation. The
	 * citation itself is built from exactly the same resolved-author data as
	 * the full author box; only the presentation layer is dropped.
	 *
	 * @param array $args {
	 *     @type int          $post_id  Post to cite. Defaults to the current post.
	 *     @type array|string $authors  Optional manual citation author names.
	 *     @type string       $display  'panel' (collapsible box) or 'text' (bare string).
	 *     @type string       $label    Optional toggle label override.
	 *     @type string|null  $export   Export formats, 'none', or null to inherit.
	 * }
	 * @return string
	 */
	public static function render_citation( array $args = array() ) {
		$defaults = array(
			'post_id' => 0,
			'authors' => array(),
			'display' => 'panel',
			'label'   => '',
			'export'  => null,
			'style'   => '',
			'style_switcher' => null,
			'toggle'  => '',
			'author_type' => '',
			'title'   => '',
			'url'     => '',
			'published' => '',
			'site'    => '',
		);
		$args = wp_parse_args( $args, $defaults );

		$post_id = absint( $args['post_id'] );
		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		$display  = in_array( $args['display'], array( 'panel', 'text' ), true ) ? $args['display'] : 'panel';
		$citation = CITEKIT_ABC_Citation::build( $args['authors'], $post_id );
		$citation = CITEKIT_ABC_Citation::apply_overrides( $citation, $args );
		$options  = get_option( 'citekit_abc_settings', array() );

		$styles = self::resolve_styles( $args['style'], $options );

		if ( 'text' === $display ) {
			return sprintf(
				'<div class="ck-abc ck-abc--citation-only ck-abc--citation-text"><p class="ck-abc__citation-text">%s</p></div>',
				esc_html( CITEKIT_ABC_Styles::format( $styles[0], $citation ) )
			);
		}

		$switcher = self::resolve_switcher( $args['style_switcher'], $options );
		$toggle   = in_array( $args['toggle'], self::TOGGLES, true ) ? $args['toggle'] : 'rule';

		$link_mode = self::resolve_link_mode( $options );

		$export_raw = $args['export'];
		if ( null === $export_raw || '' === trim( (string) $export_raw ) || 'inherit' === strtolower( trim( (string) $export_raw ) ) ) {
			$export_formats = CITEKIT_ABC_Exports::enabled_formats();
		} elseif ( CITEKIT_ABC_Exports::is_disabled_value( $export_raw ) ) {
			$export_formats = array();
		} else {
			$export_formats = CITEKIT_ABC_Exports::normalize_formats( $export_raw );
		}

		$reformat = CITEKIT_ABC_Citation::reformat_url( $citation );
		$panel_id = 'ck-abc-panel-' . wp_unique_id();
		$label    = sanitize_text_field( (string) $args['label'] );

		$controls = self::render_citation_controls(
			$panel_id,
			$citation,
			$reformat,
			$post_id,
			$args['authors'],
			$link_mode,
			$export_formats,
			$label,
			$styles,
			$switcher,
			$toggle
		);

		return sprintf(
			'<div class="ck-abc ck-abc--citation-only"><div class="ck-abc__citation-area">%s</div></div>',
			$controls
		);
	}

	/**
	 * Render an author archive header: the archive author's profile with no
	 * citation, since an archive is a changing list of posts rather than an
	 * article anyone would cite.
	 *
	 * Used by the "author profile in the archive header" setting, the Author
	 * Archive Header block, and citekit_abc_author_archive_header().
	 *
	 * Markup is emitted without newlines, because classic themes often pass
	 * the archive description through wpautop(), which would otherwise
	 * scatter <p> and <br> tags through it.
	 *
	 * @param array $args {
	 *     @type array|null $author    Normalized author. Defaults to the author the
	 *                                 current archive belongs to.
	 *     @type bool       $show_name Show the eyebrow and name. Off when the
	 *                                 theme's own heading already shows the name.
	 *     @type string     $eyebrow   Label above the name. Defaults to "Author".
	 *     @type int        $level     Heading level for the name, 1–6.
	 * }
	 * @return string
	 */
	public static function render_archive_header( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'author'    => null,
				'show_name' => true,
				'eyebrow'   => '',
				'level'     => 1,
			)
		);

		$author = is_array( $args['author'] ) ? $args['author'] : CITEKIT_ABC_Authors::archive_author();
		if ( empty( $author ) || empty( $author['display_name'] ) ) {
			return '';
		}

		$show_name = (bool) $args['show_name'];
		$name      = sanitize_text_field( (string) $author['display_name'] );
		$level     = min( 6, max( 1, (int) $args['level'] ) );
		$eyebrow   = sanitize_text_field( (string) $args['eyebrow'] );
		if ( '' === $eyebrow ) {
			$eyebrow = __( 'Author', 'author-box-citation' );
		}
		/** Filters the label shown above the author's name on author archives. */
		$eyebrow = (string) apply_filters( 'citekit_abc_archive_eyebrow', $eyebrow, $author );

		$avatar     = self::author_avatar( $author, self::AVATAR_PX['lg'] );
		$has_avatar = '' !== trim( $avatar );

		$bio = isset( $author['description'] ) ? (string) $author['description'] : '';
		$bio = '' !== trim( wp_strip_all_tags( $bio ) ) ? wpautop( $bio ) : '';

		$website = CITEKIT_ABC_Authors::website( $author );
		$host    = $website ? (string) wp_parse_url( $website, PHP_URL_HOST ) : '';
		$host    = preg_replace( '/^www\./i', '', $host );
		$count   = CITEKIT_ABC_Authors::archive_post_count( $author );
		// No count for authors without posts: the theme's own "nothing found"
		// message already says so.
		if ( null !== $count && $count < 1 ) {
			$count = null;
		}

		// Nothing to add under a theme heading that already shows the name.
		if ( ! $show_name && ! $has_avatar && '' === $bio && '' === $host && null === $count ) {
			return '';
		}

		$tag     = $show_name ? 'header' : 'div';
		$classes = 'ck-abc ck-abc--archive ck-abc--avatar-round ck-abc--avatar-lg' . ( $show_name ? '' : ' ck-abc--archive-inline' );

		$html = '<' . $tag . ' class="' . esc_attr( $classes ) . '">';
		$html .= '<div class="ck-abc__inner' . ( $has_avatar ? '' : ' ck-abc__inner--no-image' ) . '">';
		if ( $has_avatar ) {
			$html .= '<div class="ck-abc__avatar">' . $avatar . '</div>';
		}
		$html .= '<div class="ck-abc__body">';
		if ( $show_name ) {
			$html .= '<div class="ck-abc__eyebrow">' . esc_html( $eyebrow ) . '</div>';
			$html .= '<h' . $level . ' class="ck-abc__name">' . esc_html( $name ) . '</h' . $level . '>';
		}
		if ( '' !== $bio ) {
			$html .= '<div class="ck-abc__description">' . wp_kses_post( $bio ) . '</div>';
		}
		if ( $host || null !== $count ) {
			$html .= '<p class="ck-abc__meta">';
			if ( $host ) {
				$html .= '<a class="ck-abc__meta-link" href="' . esc_url( $website ) . '" rel="me">' . esc_html( $host ) . '</a>';
			}
			if ( null !== $count ) {
				/* translators: %s: number of published posts. */
				$html .= '<span class="ck-abc__meta-count">' . esc_html( sprintf( _n( '%s post', '%s posts', $count, 'author-box-citation' ), number_format_i18n( $count ) ) ) . '</span>';
			}
			$html .= '</p>';
		}
		$html .= '</div></div></' . $tag . '>';

		// Classic themes may run this through wpautop(), which turns newlines
		// into <br> and wraps stray whitespace between block tags in <p>. So:
		// no newlines, and no whitespace next to block-level tags. Whitespace
		// between inline tags stays, since in a bio it separates words
		// ("<a>The Star</a> <em>and</em> CBC").
		$html = str_replace( array( "\r\n", "\r", "\n" ), ' ', $html );
		$html = preg_replace( '#\s*(</?(?:p|div|header|h[1-6]|ul|ol|li|blockquote|pre|figure|table)\b[^>]*>)\s*#i', '$1', $html );

		/** Filters the finished author archive header markup. */
		return (string) apply_filters( 'citekit_abc_archive_header_html', $html, $author, $args );
	}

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
			'style'           => '',
			'style_switcher'  => null,
			'toggle'          => '',
			'author_type'     => '',
			'citation_title'  => '',
			'citation_url'    => '',
			'published'       => '',
			'site'            => '',
			'post_id'         => 0,
			'show_more'       => null,
			'more_label'      => '',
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
		$link_mode = self::resolve_link_mode( $options );

		$box_styles   = self::resolve_styles( $args['style'], $options );
		$box_switcher = self::resolve_switcher( $args['style_switcher'], $options );
		$box_toggle   = in_array( $args['toggle'], self::TOGGLES, true ) ? $args['toggle'] : 'rule';

		// "More from …" links to each author's archive: an explicit
		// show_more="true|false" wins, otherwise the site-wide default.
		$more_links = self::resolve_show_more( $args['show_more'], $options )
			? self::more_links( $resolved_authors, $post_id )
			: array();
		$more_label = sanitize_text_field( (string) $args['more_label'] );
		if ( '' === $more_label ) {
			/* translators: %s: one or more linked author names. */
			$more_label = __( 'More from %s', 'author-box-citation' );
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
		$citation = CITEKIT_ABC_Citation::apply_overrides(
			$citation,
			array(
				'title'       => $args['citation_title'],
				'url'         => $args['citation_url'],
				'published'   => $args['published'],
				'site'        => $args['site'],
				'author_type' => $args['author_type'],
			)
		);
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
				<?php echo self::render_individual_authors( $resolved_authors, $image_mode, $avatar_px, $layout, $tagline, $description, $more_links, $more_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="ck-abc__citation-area">
					<?php echo self::render_citation_controls( $panel_id, $citation, $reformat, $post_id, $args['citation_authors'], $link_mode, $export_formats, '', $box_styles, $box_switcher, $box_toggle ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
						<?php echo self::more_html( array_values( $more_links ), $more_label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
				<div class="ck-abc__citation-area">
					<?php echo self::render_citation_controls( $panel_id, $citation, $reformat, $post_id, $args['citation_authors'], $link_mode, $export_formats, '', $box_styles, $box_switcher, $box_toggle ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
	private static function render_individual_authors( array $authors, $image_mode, $avatar_px, $layout, $shared_tagline, $shared_description, array $more_links = array(), $more_label = '' ) {
		if ( empty( $authors ) ) {
			return '';
		}

		$count = count( $authors );
		ob_start();
		?>
		<div class="ck-abc__author-list">
			<?php foreach ( $authors as $index => $author ) : ?>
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
						<?php echo isset( $more_links[ $index ] ) ? self::more_html( array( $more_links[ $index ] ), $more_label ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
	private static function render_citation_controls( $panel_id, array $citation, $reformat, $post_id, $manual_authors = array(), $link_mode = 'logo', $export_formats = array(), $toggle_label = '', $styles = array(), $show_switcher = false, $toggle = 'rule' ) {
		$toggle_label = '' !== trim( (string) $toggle_label )
			? (string) $toggle_label
			: __( 'Cite this article', 'author-box-citation' );

		$styles = ! empty( $styles ) ? CITEKIT_ABC_Styles::normalize_list( $styles ) : array( CITEKIT_ABC_Styles::DEFAULT_STYLE );
		$formatted = CITEKIT_ABC_Styles::format_all( $styles, $citation );
		$active    = $styles[0];
		$show_switcher = $show_switcher && count( $styles ) > 1;
		$toggle    = in_array( $toggle, self::TOGGLES, true ) ? $toggle : 'rule';
		$always_open = ( 'open' === $toggle );
		ob_start();
		?>
		<div class="ck-abc__cite-row ck-abc__cite-row--<?php echo esc_attr( $toggle ); ?>">
			<?php if ( in_array( $link_mode, array( 'logo', 'custom' ), true ) ) : ?>
				<?php echo self::brand_mark( $link_mode ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
			<?php if ( $always_open ) : ?>
				<span class="ck-abc__cite-heading"><?php echo esc_html( $toggle_label ); ?></span>
			<?php elseif ( 'inline' === $toggle ) : ?>
				<button
					type="button"
					class="ck-abc__cite-toggle ck-abc__cite-toggle--inline"
					aria-expanded="false"
					aria-controls="<?php echo esc_attr( $panel_id ); ?>"
				><span><?php echo esc_html( $toggle_label ); ?></span></button>
			<?php else : ?>
				<button
					type="button"
					class="ck-abc__cite-toggle ck-abc__cite-toggle--<?php echo esc_attr( $toggle ); ?>"
					aria-expanded="false"
					aria-controls="<?php echo esc_attr( $panel_id ); ?>"
				>
					<span><?php echo esc_html( $toggle_label ); ?></span>
					<svg class="ck-abc__cite-toggle-caret" viewBox="0 0 8 8" fill="none" aria-hidden="true" focusable="false"><path d="M1.5 3 L4 5.5 L6.5 3" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>
			<?php endif; ?>
		</div>

		<div class="ck-abc__panel" id="<?php echo esc_attr( $panel_id ); ?>"<?php echo $always_open ? '' : ' hidden'; ?>>
			<?php if ( 'heading' === $link_mode ) : ?>
				<?php $credit_url = apply_filters( 'citekit_abc_credit_url', 'https://citekit.com/' ); ?>
				<a class="ck-abc__panel-label ck-abc__panel-label--link" href="<?php echo esc_url( $credit_url ); ?>" rel="noopener"><?php esc_html_e( 'Citation', 'author-box-citation' ); ?></a>
			<?php elseif ( ! $show_switcher ) : ?>
				<div class="ck-abc__panel-label"><?php esc_html_e( 'Citation', 'author-box-citation' ); ?></div>
			<?php endif; ?>

			<?php if ( $show_switcher ) : ?>
				<div class="ck-abc__styles" role="group" aria-label="<?php esc_attr_e( 'Citation style', 'author-box-citation' ); ?>">
					<span class="ck-abc__styles-label"><?php esc_html_e( 'Style', 'author-box-citation' ); ?></span>
					<?php foreach ( $styles as $style_key ) : ?>
						<button
							type="button"
							class="ck-abc__style-btn<?php echo $style_key === $active ? ' is-active' : ''; ?>"
							data-style="<?php echo esc_attr( $style_key ); ?>"
							data-citation="<?php echo esc_attr( $formatted[ $style_key ] ); ?>"
							data-panel="<?php echo esc_attr( $panel_id ); ?>"
							aria-pressed="<?php echo $style_key === $active ? 'true' : 'false'; ?>"
						><?php echo esc_html( CITEKIT_ABC_Styles::label( $style_key ) ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="ck-abc__citation">
				<button
					type="button"
					class="ck-abc__copy"
					aria-label="<?php esc_attr_e( 'Copy citation to clipboard', 'author-box-citation' ); ?>"
					data-citation="<?php echo esc_attr( $formatted[ $active ] ); ?>"
				>
					<span class="ck-abc__copy-icon" aria-hidden="true">
						<svg width="11" height="11" viewBox="0 0 16 16" fill="none" focusable="false"><rect x="4.25" y="4.25" width="8.5" height="9.5" rx="1.25" stroke="currentColor" stroke-width="1.3"/><path d="M3 11V3.5A1.5 1.5 0 0 1 4.5 2H11" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
					</span>
					<span class="ck-abc__copy-check" aria-hidden="true">
						<svg width="11" height="11" viewBox="0 0 16 16" fill="none" focusable="false"><path d="M3 8l3 3 7-7" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
					</span>
					<span class="ck-abc__copy-label"><?php esc_html_e( 'Copy', 'author-box-citation' ); ?></span>
				</button>
				<p class="ck-abc__citation-text"><?php echo esc_html( $formatted[ $active ] ); ?></p>
			</div>
			<?php if ( 'reformat' === $link_mode ) : ?>
				<a class="ck-abc__reformat" href="<?php echo esc_url( $reformat ); ?>" target="_blank" rel="noopener noreferrer">
					<span><?php esc_html_e( 'Reformat citation style', 'author-box-citation' ); ?></span>
					<svg class="ck-abc__reformat-arrow" width="12" height="10" viewBox="0 0 12 10" fill="none" aria-hidden="true" focusable="false"><path d="M1 5h10m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</a>
			<?php endif; ?>

			<?php if ( ! empty( $export_formats ) && $post_id && is_post_publicly_viewable( $post_id ) ) : ?>
				<div class="ck-abc__exports" aria-label="<?php esc_attr_e( 'Export citation', 'author-box-citation' ); ?>">
					<span class="ck-abc__exports-label"><?php esc_html_e( 'Export', 'author-box-citation' ); ?></span>
					<?php foreach ( $export_formats as $format ) : ?>
						<?php $export_label = 'bibtex' === $format ? 'BibTeX' : ( 'ris' === $format ? 'RIS' : 'CSL-JSON' ); ?>
						<a class="ck-abc__export-link" href="<?php echo esc_url( CITEKIT_ABC_Exports::url( $format, $post_id, $manual_authors ) ); ?>" rel="nofollow"><?php echo esc_html( $export_label ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Resolve the style list: an explicit style="a|b|c" wins, else the setting.
	 */
	/**
	 * Whether this box shows "More from …" links.
	 *
	 * @param mixed $raw     Per-box value: true/false-like string, bool, or null to inherit.
	 * @param array $options Plugin settings.
	 * @return bool
	 */
	private static function resolve_show_more( $raw, array $options ) {
		if ( is_bool( $raw ) ) {
			return $raw;
		}
		$raw = strtolower( trim( (string) $raw ) );
		if ( in_array( $raw, array( 'true', '1', 'yes', 'on' ), true ) ) {
			return true;
		}
		if ( in_array( $raw, array( 'false', '0', 'no', 'off' ), true ) ) {
			return false;
		}
		return ! empty( $options['show_more'] );
	}

	/**
	 * Archive links for the authors who have one, keyed by author position.
	 *
	 * An author is skipped when their archive would only list the post being
	 * read, since "more from" would lead nowhere new.
	 *
	 * @param array $authors Resolved authors.
	 * @param int   $post_id Current post.
	 * @return array<int,array{name:string,url:string}>
	 */
	private static function more_links( array $authors, $post_id ) {
		$current_counts = $post_id && 'post' === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id );
		$links          = array();
		foreach ( $authors as $index => $author ) {
			$url  = CITEKIT_ABC_Authors::author_url( $author );
			$name = isset( $author['display_name'] ) ? trim( (string) $author['display_name'] ) : '';
			if ( '' === $url || '' === $name ) {
				continue;
			}
			$count = CITEKIT_ABC_Authors::archive_post_count( $author );
			if ( null !== $count && $count <= ( $current_counts ? 1 : 0 ) ) {
				continue;
			}
			$links[ $index ] = array( 'name' => $name, 'url' => $url );
		}
		return $links;
	}

	/**
	 * "More from …" markup. One author: the whole phrase is the link. Several:
	 * each name is its own link inside the phrase.
	 *
	 * @param array  $links List of name/url pairs.
	 * @param string $label Label containing %s for the name(s).
	 * @return string
	 */
	private static function more_html( array $links, $label ) {
		if ( empty( $links ) ) {
			return '';
		}
		if ( false === strpos( $label, '%s' ) ) {
			$label .= ' %s';
		}
		if ( 1 === count( $links ) ) {
			// str_replace, not sprintf: a label is user text and may contain a
			// stray "%" (e.g. "50% more from %s"), which sprintf rejects fatally.
			$text = str_replace( '%s', $links[0]['name'], $label );
			$html = '<a class="ck-abc__more-link" href="' . esc_url( $links[0]['url'] ) . '">' . esc_html( $text ) . '</a>';
		} else {
			$anchors = array();
			foreach ( $links as $link ) {
				$anchors[] = '<a class="ck-abc__more-link" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['name'] ) . '</a>';
			}
			$parts = explode( '%s', $label, 2 );
			$html  = esc_html( $parts[0] ) . wp_sprintf( '%l', $anchors ) . esc_html( $parts[1] );
		}
		return '<p class="ck-abc__more">' . $html . '</p>';
	}

	private static function resolve_styles( $raw, array $options ) {
		if ( '' !== trim( (string) $raw ) ) {
			return CITEKIT_ABC_Styles::normalize_list( $raw );
		}
		$saved = isset( $options['citation_styles'] ) ? $options['citation_styles'] : '';
		return CITEKIT_ABC_Styles::normalize_list( $saved );
	}

	/**
	 * Resolve whether the reader-facing style switcher shows.
	 */
	private static function resolve_switcher( $raw, array $options ) {
		if ( null !== $raw && '' !== trim( (string) $raw ) ) {
			return in_array( strtolower( trim( (string) $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return ! empty( $options['style_switcher'] );
	}

	/**
	 * CiteKit brand mark, linked to citekit.com.
	 *
	 * The mark sits before the "Cite this article" label and carries the
	 * outbound link, so the citation control reads as attribution rather than
	 * as a promotional line. Filterable for both URL and markup.
	 */
	public static function branding_unlocked() {
		/**
		 * Whether the CiteKit mark may be replaced with the site's own logo.
		 *
		 * Detected the same way as other premium capabilities: the premium
		 * placement module only exists in the premium build.
		 */
		return (bool) apply_filters( 'citekit_abc_branding_unlocked', class_exists( 'CITEKIT_ABC_Placement' ) );
	}

	/**
	 * Resolve the effective link mode, enforcing the branding gate.
	 *
	 * 'custom' (the site's own logo) is premium; on a free build, or after a
	 * downgrade with it still saved, it falls back to the mark. 'none' is
	 * available to everyone.
	 */
	public static function resolve_link_mode( array $options ) {
		$mode = isset( $options['citekit_link'] ) ? sanitize_key( (string) $options['citekit_link'] ) : 'logo';
		if ( ! in_array( $mode, array( 'logo', 'custom', 'heading', 'reformat', 'none' ), true ) ) {
			$mode = 'logo';
		}
		if ( 'custom' === $mode && ! self::branding_unlocked() ) {
			$mode = 'logo';
		}
		return $mode;
	}

	/**
	 * The site's own logo, used in place of the CiteKit mark (premium).
	 *
	 * Falls back to the explicit URL setting, then the theme's custom logo,
	 * then the site icon. With none of those available the CiteKit mark is
	 * used, so the control is never left with an empty slot.
	 */
	private static function site_mark() {
		$options = get_option( 'citekit_abc_settings', array() );
		$src     = isset( $options['brand_logo_url'] ) ? trim( (string) $options['brand_logo_url'] ) : '';

		if ( '' === $src ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
			if ( $logo_id ) {
				$img = wp_get_attachment_image_src( $logo_id, 'full' );
				if ( ! empty( $img[0] ) ) {
					$src = $img[0];
				}
			}
		}

		if ( '' === $src && function_exists( 'get_site_icon_url' ) ) {
			$src = get_site_icon_url( 64 );
		}

		if ( '' === $src ) {
			return '';
		}

		return sprintf(
			'<span class="ck-abc__brand ck-abc__brand--site"><img class="ck-abc__brand-img" src="%1$s" alt="%2$s" /></span>',
			esc_url( $src ),
			esc_attr( wp_strip_all_tags( get_bloginfo( 'name' ) ) )
		);
	}

	private static function brand_mark( $mode = 'logo' ) {
		if ( 'none' === $mode ) {
			return '';
		}

		if ( 'custom' === $mode ) {
			$site = self::site_mark();
			if ( '' !== $site ) {
				return apply_filters( 'citekit_abc_brand_mark', $site, '' );
			}
		}

		$url = apply_filters( 'citekit_abc_credit_url', 'https://citekit.com/' );
		// The current CiteKit [C] mark (rounded bracket corners), identical to the
		// bibliography footer mark in CiteKit Reference Manager.
		$svg = '<svg class="ck-abc__brand-icon" viewBox="0 0 400 400" width="16" height="16" aria-hidden="true" focusable="false">'
			. '<path fill="currentColor" d="M34 34 H122 C127 34 130 37 130 42 V46 C130 51 127 54 122 54 H84 C78 54 74 58 74 64 V332 C74 338 78 342 84 342 H122 C127 342 130 345 130 350 V354 C130 359 127 362 122 362 H34 C29 362 26 359 26 354 V42 C26 37 29 34 34 34 Z"/>'
			. '<path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/>'
			. '<path fill="currentColor" d="M366 34 H278 C273 34 270 37 270 42 V46 C270 51 273 54 278 54 H316 C322 54 326 58 326 64 V332 C326 338 322 342 316 342 H278 C273 342 270 345 270 350 V354 C270 359 273 362 278 362 H366 C371 362 374 359 374 354 V42 C374 37 371 34 366 34 Z"/>'
			. '</svg>';

		$html = sprintf(
			'<a class="ck-abc__brand" href="%1$s" rel="noopener" aria-label="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr__( 'Citation tools by CiteKit', 'author-box-citation' ),
			$svg
		);

		return apply_filters( 'citekit_abc_brand_mark', $html, $url );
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
