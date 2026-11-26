<?php
/** Getting Started admin screen. */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Getting_Started {
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options = wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
		$styles = CITEKIT_ABC_Styles::normalize_list( $options['citation_styles'] );
		$user = wp_get_current_user();
		$settings = CITEKIT_ABC_Admin::settings_url();
		$latest = null;
		$found = null;
		$recent = get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'numberposts' => 30, 'no_found_rows' => true, 'ignore_sticky_posts' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false ) );
		foreach ( $recent as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) || ! empty( $post->post_password ) ) {
				continue;
			}
			if ( ! $latest ) { $latest = $post; }
			if ( has_block( 'author-box-citation/cite-author-box', $post ) || has_block( 'author-box-citation/cite-this-article', $post ) || has_shortcode( $post->post_content, 'citekit_author_box' ) || has_shortcode( $post->post_content, 'citekit_citation' ) || has_shortcode( $post->post_content, 'author_box' ) || has_shortcode( $post->post_content, 'cite_this_article' ) ) {
				$found = $post;
				break;
			}
		}
		$edit = $latest ? get_edit_post_link( $latest->ID, 'raw' ) : admin_url( 'post-new.php' );
		?>
		<div id="ck-abc-start">
			<header class="gs-mast"><div><span class="dashicons dashicons-editor-quote" aria-hidden="true"></span> <strong>Cite This Article</strong><small><?php esc_html_e( 'Author Box & Citation', 'author-box-citation' ); ?></small></div><nav><a class="gs-btn secondary" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Settings', 'author-box-citation' ); ?></a> <a class="gs-btn secondary" href="https://citekit.com/docs/author-box-citation-for-wordpress/"><?php esc_html_e( 'Docs', 'author-box-citation' ); ?></a></nav></header>
			<div class="gs-hero"><h1><?php esc_html_e( 'Make your articles easier to cite.', 'author-box-citation' ); ?></h1><p><?php esc_html_e( 'Add author information and reader-facing citations in five steps. Citation metadata can work independently of visible placement.', 'author-box-citation' ); ?></p></div>
			<div class="gs-layout"><main class="gs-steps">
			<section><span class="gs-num">1</span><div><h2><?php esc_html_e( 'Choose what to display', 'author-box-citation' ); ?></h2><p><?php esc_html_e( 'Choose a display method. This changes the instructions below, not your saved settings.', 'author-box-citation' ); ?></p>
			<fieldset class="gs-choices"><legend class="screen-reader-text"><?php esc_html_e( 'Display method', 'author-box-citation' ); ?></legend>
			<?php foreach ( array( 'both' => __( 'Author box and citation', 'author-box-citation' ), 'cite' => __( 'Citation only', 'author-box-citation' ), 'archive' => __( 'Author profile only (archive)', 'author-box-citation' ) ) as $mode => $label ) : ?>
			<label class="gs-choice"><input type="radio" name="ck-abc-start-mode" value="<?php echo esc_attr( $mode ); ?>" <?php checked( 'both', $mode ); ?>><strong><?php echo esc_html( $label ); ?></strong><span class="gs-mini" aria-hidden="true"><?php if ( 'cite' !== $mode ) : ?><span class="gs-avatar"></span><span class="gs-line"></span><?php endif; ?><?php if ( 'archive' !== $mode ) : ?><span class="gs-cite">Cite this article<span class="gs-line"></span></span><?php endif; ?></span></label>
			<?php endforeach; ?></fieldset></div></section>
			<section><span class="gs-num">2</span><div><h2><?php esc_html_e( 'Add it to your website', 'author-box-citation' ); ?></h2>
			<p><?php echo esc_html( $found ? __( 'CTA markup detected in a recent published post or page.', 'author-box-citation' ) : __( 'CTA markup was not detected in the latest 30 published posts and pages. Template placement and older content are not checked.', 'author-box-citation' ) ); ?></p>
			<?php foreach ( array( 'both' => array( 'Author Box with Citation', '[citekit_author_box]' ), 'cite' => array( 'Cite This Article', '[citekit_citation]' ) ) as $mode => $instructions ) : ?>
			<div class="gs-ways" data-mode="<?php echo esc_attr( $mode ); ?>" <?php if ( 'cite' === $mode ) { echo 'hidden'; } ?>>
			<div class="gs-card"><h3><?php esc_html_e( 'Block editor', 'author-box-citation' ); ?></h3><p><?php esc_html_e( 'Search for this block in the inserter:', 'author-box-citation' ); ?></p><strong class="gs-chip"><?php echo esc_html( $instructions[0] ); ?></strong><p><a class="gs-btn" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Open editor', 'author-box-citation' ); ?></a></p></div>
			<div class="gs-card"><h3><?php esc_html_e( 'Classic editor or shortcode block', 'author-box-citation' ); ?></h3><p><?php esc_html_e( 'Paste this shortcode where the citation or author box should appear.', 'author-box-citation' ); ?></p><div class="gs-copy"><input type="text" readonly aria-label="<?php esc_attr_e( 'Shortcode', 'author-box-citation' ); ?>" value="<?php echo esc_attr( $instructions[1] ); ?>"><button type="button" class="gs-btn secondary" data-copy><?php esc_html_e( 'Copy', 'author-box-citation' ); ?></button></div></div></div>
			<?php endforeach; ?>
			<div class="gs-card" data-mode="archive" hidden><p><?php esc_html_e( 'For an author profile without a citation, enable the author archive header in Settings. This applies to author archive pages, not individual articles.', 'author-box-citation' ); ?></p><a class="gs-btn" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Open Settings', 'author-box-citation' ); ?></a></div>
			<p class="gs-status" role="status" data-copy-status data-success="<?php esc_attr_e( 'Shortcode copied.', 'author-box-citation' ); ?>" data-failure="<?php esc_attr_e( 'Select and copy the shortcode manually.', 'author-box-citation' ); ?>"></p>
			<?php if ( function_exists( 'abc_fs' ) && abc_fs()->is_not_paying() ) : ?><div class="gs-premium"><strong><?php esc_html_e( 'Automatic placement — Premium', 'author-box-citation' ); ?></strong><p><?php esc_html_e( 'Display author boxes and citations automatically using placement settings.', 'author-box-citation' ); ?></p><a class="gs-btn secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . CITEKIT_ABC_Admin::UPGRADE_SLUG ) ); ?>"><?php esc_html_e( 'See Premium', 'author-box-citation' ); ?></a></div><?php endif; ?></div></section>
			<section><span class="gs-num">3</span><div><h2><?php esc_html_e( 'Check your authors', 'author-box-citation' ); ?></h2><p><?php esc_html_e( 'CTA can use WordPress profiles, manual authors and Co-Authors Plus. Photos and bios are optional.', 'author-box-citation' ); ?></p><div class="gs-card"><strong><?php echo esc_html( $user->display_name ); ?></strong><p><?php echo esc_html( trim( $user->description ) ? __( 'Your profile has a biography.', 'author-box-citation' ) : __( 'Your profile has no biography yet.', 'author-box-citation' ) ); ?></p><a href="<?php echo esc_url( admin_url( 'profile.php' ) ); ?>"><?php esc_html_e( 'Edit your profile', 'author-box-citation' ); ?></a></div><?php if ( CITEKIT_ABC_Authors::coauthors_plus_available() ) : ?><p><?php esc_html_e( 'Co-Authors Plus is active.', 'author-box-citation' ); ?></p><?php endif; ?><p><a href="https://citekit.com/docs/author-box-citation-for-wordpress/multiple-authors/"><?php esc_html_e( 'Multiple and guest authors, bios and images', 'author-box-citation' ); ?></a></p></div></section>
			<section><span class="gs-num">4</span><div><h2><?php esc_html_e( 'Configure your citations', 'author-box-citation' ); ?></h2><p><?php esc_html_e( 'Your current global citation styles:', 'author-box-citation' ); ?></p><div class="gs-styles"><?php foreach ( CITEKIT_ABC_Styles::STYLES as $key => $label ) : ?><span class="<?php echo in_array( $key, $styles, true ) ? 'selected' : ''; ?>"><?php echo esc_html( $label ); ?><?php if ( in_array( $key, $styles, true ) ) { echo ' &#10003;'; } ?></span><?php endforeach; ?></div><p><?php echo esc_html( ! empty( $options['style_switcher'] ) ? __( 'Reader style switcher is enabled in global settings.', 'author-box-citation' ) : __( 'Reader style switcher is disabled in global settings.', 'author-box-citation' ) ); ?></p>
			<?php if ( $latest ) : ?><div class="gs-sample"><?php echo esc_html( CITEKIT_ABC_Styles::format( $styles[0], CITEKIT_ABC_Citation::build( array(), $latest->ID ) ) ); ?></div><?php endif; ?><p><a class="gs-btn secondary" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Change styles in Settings', 'author-box-citation' ); ?></a></p><div class="gs-card"><h3><?php esc_html_e( 'Citation details', 'author-box-citation' ); ?></h3><p><?php esc_html_e( 'In the post or page editor, use Citation details to override authors, author type, title, publication date and site name. These details also feed citation metadata.', 'author-box-citation' ); ?></p></div></div></section>
			<section><span class="gs-num">5</span><div><h2><?php esc_html_e( 'See it on a post', 'author-box-citation' ); ?></h2><p><?php esc_html_e( 'Check the published author information, formatted citation and enabled export options.', 'author-box-citation' ); ?></p><?php if ( $found ) : ?><div class="gs-card"><strong><?php echo esc_html( get_the_title( $found ) ); ?></strong><p><a class="gs-btn" href="<?php echo esc_url( get_permalink( $found ) ); ?>"><?php esc_html_e( 'View published content', 'author-box-citation' ); ?></a></p></div><?php else : ?><p><?php esc_html_e( 'Add a block or shortcode, publish your changes, then return here to find a recent example.', 'author-box-citation' ); ?></p><?php endif; ?></div></section>
			</main><aside class="gs-side"><h2><?php esc_html_e( 'Help', 'author-box-citation' ); ?></h2><a href="https://citekit.com/docs/author-box-citation-for-wordpress/"><?php esc_html_e( 'Documentation', 'author-box-citation' ); ?></a><a href="https://citekit.com/author-box-citation-for-wordpress/demo/"><?php esc_html_e( 'Live demo', 'author-box-citation' ); ?></a><a href="https://citekit.com/wordpress-shortcode-reference-sheet/"><?php esc_html_e( 'Shortcode reference', 'author-box-citation' ); ?></a><a href="https://citekit.com/support/"><?php esc_html_e( 'Support', 'author-box-citation' ); ?></a><div class="gs-card"><h3><?php esc_html_e( 'Good to know', 'author-box-citation' ); ?></h3><p><?php esc_html_e( 'Avoid adding CTA both in your single post template and in individual posts to prevent duplicate display.', 'author-box-citation' ); ?></p></div></aside></div>
		</div>
		<?php
	}
}
