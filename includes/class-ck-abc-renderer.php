<?php
/**
 * Shared HTML renderer for the Author Box.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Renderer {

	/**
	 * Allowed values for the configurable modifiers.
	 */
	const LAYOUTS       = array( 'horizontal', 'vertical' );
	const AVATAR_SHAPES = array( 'round', 'square' );
	const AVATAR_SIZES  = array( 'sm', 'md', 'lg' );

	/**
	 * Pixel sizes that correspond to each avatar-size token. Used for the
	 * <img> width/height attributes (CSS still drives the visual size, but
	 * width/height on the tag prevent CLS).
	 */
	const AVATAR_PX = array(
		'sm' => 64,
		'md' => 88,
		'lg' => 112,
	);

	public static function render( array $args ) {
		$defaults = array(
			'name'         => '',
			'description'  => '',
			'tagline'      => '',
			'image'        => '',
			'layout'       => 'horizontal',
			'avatar_shape' => 'round',
			'avatar_size'  => 'md',
		);
		$args = wp_parse_args( $args, $defaults );

		$name         = sanitize_text_field( (string) $args['name'] );
		$description  = wp_kses_post( (string) $args['description'] );
		$tagline      = sanitize_text_field( (string) $args['tagline'] );
		$image        = esc_url_raw( (string) $args['image'] );

		$layout       = in_array( $args['layout'],       self::LAYOUTS,       true ) ? $args['layout']       : 'horizontal';
		$avatar_shape = in_array( $args['avatar_shape'], self::AVATAR_SHAPES, true ) ? $args['avatar_shape'] : 'round';
		$avatar_size  = in_array( $args['avatar_size'],  self::AVATAR_SIZES,  true ) ? $args['avatar_size']  : 'md';
		$avatar_px    = self::AVATAR_PX[ $avatar_size ];

		$citation = CITEKIT_ABC_Citation::build( $name );
		$reformat = CITEKIT_ABC_Citation::reformat_url( $citation );

		$avatar_html = '';
		if ( ! empty( $image ) ) {
			$avatar_html = sprintf(
				'<img src="%1$s" alt="%2$s" class="ck-abc__avatar-img" loading="lazy" decoding="async" width="%3$d" height="%3$d" />',
				esc_url( $image ),
				esc_attr( $name ),
				$avatar_px
			);
		} else {
			$post_id = get_the_ID();
			if ( $post_id ) {
				$author_id = (int) get_post_field( 'post_author', $post_id );
				if ( $author_id ) {
					$avatar_html = get_avatar(
						$author_id,
						$avatar_px,
						'',
						$name,
						array( 'class' => 'ck-abc__avatar-img' )
					);
				}
			}
			if ( empty( $avatar_html ) ) {
				$avatar_html = self::placeholder_avatar( $name );
			}
		}

		$panel_id = 'ck-abc-panel-' . wp_unique_id();

		$root_classes = sprintf(
			'ck-abc ck-abc--%1$s ck-abc--avatar-%2$s ck-abc--avatar-%3$s',
			esc_attr( $layout ),
			esc_attr( $avatar_shape ),
			esc_attr( $avatar_size )
		);

		ob_start();
		?>
		<aside class="<?php echo esc_attr( $root_classes ); ?>" role="complementary" aria-label="<?php esc_attr_e( 'About the author', 'author-box-citation' ); ?>">
			<div class="ck-abc__eyebrow"><?php esc_html_e( 'About the author', 'author-box-citation' ); ?></div>
			<div class="ck-abc__inner">
				<div class="ck-abc__avatar"><?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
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
						<div class="ck-abc__panel-label"><?php esc_html_e( 'Citation', 'author-box-citation' ); ?></div>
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
						<a class="ck-abc__reformat" href="<?php echo esc_url( $reformat ); ?>" target="_blank" rel="noopener noreferrer">
							<span><?php esc_html_e( 'Reformat citation style', 'author-box-citation' ); ?></span>
							<svg class="ck-abc__reformat-arrow" width="12" height="10" viewBox="0 0 12 10" fill="none" aria-hidden="true" focusable="false"><path d="M1 5h10m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</a>
					</div>
				</div>
			</div>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	private static function placeholder_avatar( $name ) {
		$initials = '';
		$name     = trim( (string) $name );
		if ( '' !== $name ) {
			$parts = preg_split( '/\s+/', $name );
			foreach ( $parts as $p ) {
				if ( '' !== $p ) {
					$initials .= mb_strtoupper( mb_substr( $p, 0, 1 ) );
				}
				if ( mb_strlen( $initials ) >= 2 ) {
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
