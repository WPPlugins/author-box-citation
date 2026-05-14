<?php
/**
 * Shared HTML renderer for the Author Box.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Renderer {

    public static function render( array $args ) {
        $defaults = array(
            'name'        => '',
            'description' => '',
            'tagline'     => '',
            'image'       => '',
        );
        $args = wp_parse_args( $args, $defaults );

        $name        = sanitize_text_field( (string) $args['name'] );
        $description = wp_kses_post( (string) $args['description'] );
        $tagline     = sanitize_text_field( (string) $args['tagline'] );
        $image       = esc_url_raw( (string) $args['image'] );

        $citation = CITEKIT_ABC_Citation::build( $name );
        $reformat = CITEKIT_ABC_Citation::reformat_url( $citation );

        $avatar_html = '';
        if ( ! empty( $image ) ) {
            $avatar_html = sprintf(
                '<img src="%1$s" alt="%2$s" class="citekit-abc-avatar-img" loading="lazy" decoding="async" width="72" height="72" />',
                esc_url( $image ),
                esc_attr( $name )
            );
        } else {
            $post_id = get_the_ID();
            if ( $post_id ) {
                $author_id = (int) get_post_field( 'post_author', $post_id );
                if ( $author_id ) {
                    $avatar_html = get_avatar( $author_id, 72, '', $name, array( 'class' => 'citekit-abc-avatar-img' ) );
                }
            }
            if ( empty( $avatar_html ) ) {
                $avatar_html = self::placeholder_avatar( $name );
            }
        }

        $panel_id = 'citekit-abc-panel-' . wp_unique_id();

        ob_start();
        ?>
        <aside class="citekit-abc-box" role="complementary" aria-label="<?php esc_attr_e( 'About the author', 'author-box-citation' ); ?>">
            <div class="citekit-abc-box__inner">
                <div class="citekit-abc-avatar"><?php echo $avatar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
                <div class="citekit-abc-body">
                    <?php if ( ! empty( $name ) ) : ?>
                        <h3 class="citekit-abc-name"><?php echo esc_html( $name ); ?></h3>
                    <?php endif; ?>
                    <?php if ( ! empty( $tagline ) ) : ?>
                        <div class="citekit-abc-tagline"><?php echo esc_html( $tagline ); ?></div>
                    <?php endif; ?>
                    <?php if ( ! empty( $description ) ) : ?>
                        <div class="citekit-abc-description"><?php echo wp_kses_post( $description ); ?></div>
                    <?php endif; ?>

                    <button
                        type="button"
                        class="citekit-abc-cite-toggle"
                        aria-expanded="false"
                        aria-controls="<?php echo esc_attr( $panel_id ); ?>"
                    >
                        <svg class="citekit-abc-cite-toggle__icon" width="14" height="14" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 3h2v4H4c-.55 0-1 .45-1 1v1H2V8a2 2 0 0 1 2-2V3zm6 0h2v4h-2c-.55 0-1 .45-1 1v1H8V8a2 2 0 0 1 2-2V3z" fill="currentColor"/></svg>
                        <span class="citekit-abc-cite-toggle__label"><?php esc_html_e( 'Cite this article', 'author-box-citation' ); ?></span>
                        <svg class="citekit-abc-cite-toggle__caret" width="12" height="12" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>

                    <div class="citekit-abc-panel" id="<?php echo esc_attr( $panel_id ); ?>" hidden>
                        <div class="citekit-abc-citation-box">
                            <button
                                type="button"
                                class="citekit-abc-copy-btn"
                                aria-label="<?php esc_attr_e( 'Copy citation to clipboard', 'author-box-citation' ); ?>"
                                data-citation="<?php echo esc_attr( $citation['formatted'] ); ?>"
                            >
                                <svg class="citekit-abc-copy-btn__icon" width="15" height="15" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><rect x="4" y="4" width="9" height="10" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M3 11V3.5A1.5 1.5 0 0 1 4.5 2H11" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                                <span class="citekit-abc-copy-btn__check" aria-hidden="true">
                                    <svg width="15" height="15" viewBox="0 0 16 16" focusable="false"><path d="M3 8l3 3 7-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="citekit-abc-copy-btn__label"><?php esc_html_e( 'Copy', 'author-box-citation' ); ?></span>
                            </button>
                            <p class="citekit-abc-citation-text"><?php echo esc_html( $citation['formatted'] ); ?></p>
                        </div>
                        <a class="citekit-abc-reformat-link" href="<?php echo esc_url( $reformat ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e( 'Reformat citation style', 'author-box-citation' ); ?> &rarr;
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
            '<span class="citekit-abc-avatar-fallback" aria-hidden="true">%s</span>',
            esc_html( $initials )
        );
    }
}