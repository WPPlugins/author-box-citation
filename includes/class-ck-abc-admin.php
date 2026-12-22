<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Admin {
	const START_SLUG   = 'cite-this-article-getting-started';
	const PAGE_SLUG    = 'cite-this-article-settings';
	const UPGRADE_SLUG = 'cite-this-article-upgrade';
	const OPTION_KEY   = 'citekit_abc_settings';

	private static $page_hooks = array();

	public static function init() {
		add_filter( 'fs_pricing_url_author-box-citation', array( __CLASS__, 'upgrade_url' ) );
		add_action( 'admin_init', array( __CLASS__, 'route_pricing' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'filter_admin_footer_text' ), 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( CITEKIT_ABC_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function defaults() {
		$defaults = array(
			'author_source'        => 'automatic',
			'auto_display_authors' => 1,
			'author_box_title'     => '',
			'citekit_link'         => 'none',
			'show_citekit_credit'  => 0,
			'affiliate_url'        => '',
			'brand_logo_url'       => '',
			'citation_styles'      => 'web-native',
			'style_switcher'       => 0,
			'show_more'            => 0,
			'label_style'          => 'normal',
			'delete_on_uninstall'  => 0,
		);

		foreach ( self::feature_classes() as $class ) {
			if ( method_exists( $class, 'defaults' ) ) {
				$defaults = array_merge( $defaults, (array) call_user_func( array( $class, 'defaults' ) ) );
			}
		}

		return $defaults;
	}

	private static function feature_classes() {
		$classes = array(
			'CITEKIT_ABC_Exports',
			'CITEKIT_ABC_Citation_Metadata',
			'CITEKIT_ABC_Schema',
			'CITEKIT_ABC_Author_Archive',
			'CITEKIT_ABC_Social',
			'CITEKIT_ABC_Placement',
			'CITEKIT_ABC_Profiles',
		);

		return array_values( array_filter( $classes, 'class_exists' ) );
	}

	public static function register_menu() {
		self::$page_hooks['start'] = add_menu_page(
			__( 'Cite This Article – Author Box & Citation', 'author-box-citation' ),
			__( 'Cite This Article', 'author-box-citation' ),
			'manage_options',
			self::START_SLUG,
			array( 'CITEKIT_ABC_Getting_Started', 'render' ),
			'dashicons-editor-quote',
			58
		);

		add_submenu_page( self::START_SLUG, __( 'Getting Started', 'author-box-citation' ), __( 'Getting Started', 'author-box-citation' ), 'manage_options', self::START_SLUG, array( 'CITEKIT_ABC_Getting_Started', 'render' ) );

		self::$page_hooks['settings'] = add_submenu_page(
			self::START_SLUG,
			__( 'Cite This Article Settings', 'author-box-citation' ),
			__( 'Settings', 'author-box-citation' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		if ( function_exists( 'abc_fs' ) && abc_fs()->is_not_paying() ) {
			self::$page_hooks['upgrade'] = add_submenu_page(
				self::START_SLUG,
				__( 'Upgrade to Premium', 'author-box-citation' ),
				__( 'Upgrade', 'author-box-citation' ),
				'manage_options',
				self::UPGRADE_SLUG,
				array( __CLASS__, 'render_upgrade_page' )
			);
		}
	}

	/** Replace the standard left footer only on this plugin's registered admin pages. */
	public static function filter_admin_footer_text( $footer_text ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return $footer_text;
		}
		$hooks = array_filter( self::$page_hooks );
		if ( class_exists( 'CITEKIT_ABC_Template_Builder' ) ) {
			$hooks[] = get_plugin_page_hookname( CITEKIT_ABC_Template_Builder::PAGE, self::START_SLUG );
		}
		if ( ! in_array( $screen->id, $hooks, true ) ) {
			return $footer_text;
		}
		$review_url = 'https://wordpress.org/support/plugin/author-box-citation/reviews/#new-post';
		$label = esc_attr__( 'Leave a 5-star rating', 'author-box-citation' );
		$link = '<a href="' . esc_url( $review_url ) . '" title="' . $label . '" aria-label="' . $label . '" target="_blank" rel="noopener noreferrer" style="letter-spacing:1px;white-space:nowrap;text-decoration:none;"><span aria-hidden="true">★★★★★</span></a>';
		return sprintf(
		    /* translators: %s: clickable rating stars. */
		    esc_html__( 'Finding Cite This Article useful? Rate it %s on WordPress.org and help other publishers discover it. Thank you for your support!', 'author-box-citation' ),
		    $link
		);
	}

	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array_filter( self::$page_hooks ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'citekit-abc-admin',
			CITEKIT_ABC_PLUGIN_URL . 'assets/admin.css',
			array(),
			CITEKIT_ABC_Assets::version( 'assets/admin.css' )
		);

		if ( self::$page_hooks['start'] === $hook_suffix ) {
			wp_enqueue_style( 'citekit-abc-getting-started', CITEKIT_ABC_PLUGIN_URL . 'assets/getting-started.css', array( 'citekit-abc-admin' ), CITEKIT_ABC_VERSION );
			wp_enqueue_script( 'citekit-abc-getting-started', CITEKIT_ABC_PLUGIN_URL . 'assets/getting-started.js', array(), CITEKIT_ABC_VERSION, true );
		}

		if ( isset( self::$page_hooks['settings'] ) && self::$page_hooks['settings'] === $hook_suffix ) {
			CITEKIT_ABC_Companion::enqueue();
			wp_enqueue_script( 'citekit-abc-affiliate-onboarding', CITEKIT_ABC_PLUGIN_URL . 'assets/affiliate-onboarding.js', array(), CITEKIT_ABC_Assets::version( 'assets/affiliate-onboarding.js' ), true );
		}

		if ( isset( self::$page_hooks['upgrade'] ) && self::$page_hooks['upgrade'] === $hook_suffix ) {
			wp_enqueue_script( 'freemius-checkout', 'https://checkout.freemius.com/js/v1/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_script(
				'citekit-abc-admin-upgrade',
				CITEKIT_ABC_PLUGIN_URL . 'assets/admin-upgrade.js',
				array( 'freemius-checkout' ),
				CITEKIT_ABC_Assets::version( 'assets/admin-upgrade.js' ),
				true
			);
		}
	}

	public static function register_settings() {
		register_setting(
			'citekit_abc_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$source = isset( $input['author_source'] ) ? sanitize_key( $input['author_source'] ) : 'automatic';
		if ( ! in_array( $source, array( 'automatic', 'wordpress' ), true ) ) { // "coauthors_plus" was a second name for Automatic.
			$source = 'automatic';
		}

		$citekit_link = CITEKIT_ABC_Renderer::resolve_link_mode( $input );
		$previous = (array) get_option( self::OPTION_KEY, array() );
		$affiliate_url = CITEKIT_ABC_Attribution::sanitize_user_id( $input['affiliate_url'] ?? CITEKIT_ABC_Attribution::user_id( $previous['affiliate_url'] ?? '' ), $previous['affiliate_url'] ?? '' );

		$styles_in = isset( $input['citation_styles'] ) ? $input['citation_styles'] : array(); // An array from the form, or the saved "apa|mla" string when WordPress sanitizes a new option twice.
		$styles    = implode( '|', CITEKIT_ABC_Styles::normalize_list( $styles_in ) );

		$sanitized = array(
			'author_source'        => $source,
			'auto_display_authors' => empty( $input['auto_display_authors'] ) ? 0 : 1,
			'author_box_title'     => isset( $input['author_box_title'] ) ? sanitize_text_field( wp_unslash( $input['author_box_title'] ) ) : '',
			'citekit_link'         => $citekit_link,
			'show_citekit_credit'  => CITEKIT_ABC_Attribution::enabled( $input ) ? 1 : 0,
			'affiliate_url'        => $affiliate_url,
			'brand_logo_url'       => isset( $input['brand_logo_url'] ) ? esc_url_raw( trim( (string) $input['brand_logo_url'] ) ) : '',
			'citation_styles'      => $styles,
			'style_switcher'       => empty( $input['style_switcher'] ) ? 0 : 1,
			'show_more'            => empty( $input['show_more'] ) ? 0 : 1,
			'label_style'          => ( isset( $input['label_style'] ) && 'caps' === $input['label_style'] ) ? 'caps' : 'normal',
			'delete_on_uninstall'  => empty( $input['delete_on_uninstall'] ) ? 0 : 1,
		);

		$available_post_types = array_keys( self::public_post_types() );
		foreach ( self::feature_classes() as $class ) {
			if ( method_exists( $class, 'sanitize' ) ) {
				$feature_values = call_user_func( array( $class, 'sanitize' ), $input, $available_post_types );
				if ( is_array( $feature_values ) ) {
					$sanitized = array_merge( $sanitized, $feature_values );
				}
			}
		}

		return $sanitized;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$options    = wp_parse_args( get_option( self::OPTION_KEY, array() ), self::defaults() );
		$cap_active = CITEKIT_ABC_Authors::coauthors_plus_available();
		$post_types = self::public_post_types();

		?>
		<div id="ck-abc-set">
			<header class="masthead">
				<div class="mast-id">
					<span class="mast-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="36" height="36" role="img" aria-label="Cite This Article – Author Box & Citation"><path fill="currentColor" d="M26 34 H126 V54 H74 V342 H126 V362 H26 Z"/><path fill="currentColor" d="M253 105L246 107L239 113L233 113L220 107L204 104L174 107L163 111L146 121L136 130L126 143L118 159L112 181L111 202L114 224L119 239L128 255L142 270L162 282L184 288L217 288L235 283L253 273L268 256L273 243L273 233L266 230L261 234L254 246L246 254L236 260L221 264L210 264L190 258L175 245L169 236L163 221L159 197L160 170L167 146L173 136L181 128L195 121L210 120L229 126L245 141L258 164L264 166L269 164L272 160L272 156L258 110Z"/><path fill="currentColor" d="M374 34 H274 V54 H326 V342 H274 V362 H374 Z"/></svg></span>
					<div class="mast-name">Cite This Article – Author Box & Citation</div>
				</div>
				<span class="mast-plan mono">SETTINGS</span>
			</header>

			<div class="ck-abc-set-body">
				<?php settings_errors(); ?>
				<form action="options.php" method="post">
					<?php settings_fields( 'citekit_abc_settings_group' ); ?>

					<section class="ck-abc-attribution-settings" aria-labelledby="ck-abc-attribution-title">
						<h2 id="ck-abc-attribution-title"><?php esc_html_e( 'Powered by CiteKit', 'author-box-citation' ); ?></h2>
						<label class="ck-abc-credit-optin"><input id="ck-abc-credit-enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_citekit_credit]" value="1" <?php checked( CITEKIT_ABC_Attribution::enabled( $options ) ); ?> /> <?php esc_html_e( '1. Enable the CiteKit badge below citations', 'author-box-citation' ); ?></label>
						<p class="description"><?php esc_html_e( 'Displays “Citation generated by CiteKit” beneath the author box or standalone citation. Optional; citations work without it.', 'author-box-citation' ); ?></p>
						<div class="ck-abc-affiliate-settings">
							<label class="ck-abc-affiliate-label" for="ck-abc-affiliate-url"><?php esc_html_e( 'Affiliate User ID (optional)', 'author-box-citation' ); ?></label>
							<p><strong><?php esc_html_e( 'Earn when you promote CiteKit to your readers.', 'author-box-citation' ); ?></strong></p>
							<?php
$ck_affiliate_join = ( function_exists( 'abc_fs' ) && abc_fs()->has_affiliate_program() && ! abc_fs()->is_activation_mode() ) ? abc_fs()->_get_admin_page_url( 'affiliation' ) : '';
?>
<div class="ck-affiliate-flow" data-ck-affiliate-flow data-checkbox="ck-abc-credit-enabled" data-input="ck-abc-affiliate-url" data-saved-enabled="<?php echo CITEKIT_ABC_Attribution::enabled( $options ) ? '1' : '0'; ?>" data-saved-url="<?php echo esc_attr( CITEKIT_ABC_Attribution::user_id( $options['affiliate_url'] ) ); ?>" data-redirect="https://citekit.com/recommend/citation-generator/" data-direct="<?php echo esc_url( add_query_arg( ['utm_source' => 'citekit-badge', 'utm_medium' => 'referral'], 'https://citekit.com/' ) ); ?>" data-off="<?php esc_attr_e( 'Badge is off. No public link will appear.', 'author-box-citation' ); ?>" data-on="<?php esc_attr_e( 'Badge is on in this preview. Save settings to apply.', 'author-box-citation' ); ?>" data-invalid="<?php esc_attr_e( 'Enter a valid numeric User ID (not your Affiliate ID).', 'author-box-citation' ); ?>" data-basic="<?php esc_attr_e( 'Direct CiteKit link — no affiliate commissions.', 'author-box-citation' ); ?>" data-draft="<?php esc_attr_e( 'User ID entered. Enable the badge and save settings to apply.', 'author-box-citation' ); ?>" data-saved="<?php esc_attr_e( 'Saved User ID is ready to test.', 'author-box-citation' ); ?>">
    <p class="ck-affiliate-steps"><strong>2.</strong> <?php esc_html_e( 'Join the affiliate program, then enter the User ID associated with your approved account. No account is required to display the badge.', 'author-box-citation' ); ?></p>
    <?php if ( $ck_affiliate_join ) : ?>
    <p class="ck-affiliate-actions"><a class="button button-secondary" href="<?php echo esc_url( $ck_affiliate_join ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Affiliate Program', 'author-box-citation' ); ?> &rarr;</a></p>
    <?php else : ?>
    <p class="ck-affiliate-small"><?php esc_html_e( 'The affiliate application is unavailable. Complete plugin setup and check the Affiliate Program menu.', 'author-box-citation' ); ?></p>
    <?php endif; ?>
    <p class="ck-affiliate-small"><?php esc_html_e( 'After approval, open Affiliate Program to retrieve your User ID. Review the ID below and save your settings.', 'author-box-citation' ); ?></p>

							<input id="ck-abc-affiliate-url" type="text" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[affiliate_url]" value="<?php echo esc_attr( apply_filters( 'ck_abc_partner_prefill', CITEKIT_ABC_Attribution::user_id( $options['affiliate_url'] ) ) ); ?>" placeholder="Enter your User ID" inputmode="numeric" pattern="[1-9][0-9]{0,19}" maxlength="20" autocomplete="off" aria-describedby="ck-abc-affiliate-hint" />
							<p id="ck-abc-affiliate-hint" class="description"><?php esc_html_e( 'Enter your numeric User ID. Leave blank to link directly to CiteKit. Only used when the badge is enabled.', 'author-box-citation' ); ?></p>
<div class="ck-affiliate-preview" aria-label="<?php esc_attr_e( 'Live attribution preview', 'author-box-citation' ); ?>">
    <strong>3. <?php esc_html_e( 'Preview and save', 'author-box-citation' ); ?></strong>
    <div class="ck-affiliate-example ck-affiliate-cta"><div class="ck-affiliate-example-body"><strong><?php esc_html_e( 'Example author', 'author-box-citation' ); ?></strong><p><?php esc_html_e( 'Author biography appears here.', 'author-box-citation' ); ?></p><span><?php esc_html_e( 'Cite this article', 'author-box-citation' ); ?> &#9662;</span></div><div class="ck-affiliate-example-credit" data-ck-preview-credit hidden><span><?php esc_html_e( 'Citation generated by CiteKit', 'author-box-citation' ); ?></span></div></div>
    <p data-ck-preview-state class="ck-affiliate-small" role="status"></p>
    <p data-ck-link-state class="ck-affiliate-small"></p>
    <p class="ck-affiliate-actions"><a data-ck-test class="button button-secondary" target="_blank" rel="noopener" aria-disabled="true"><?php esc_html_e( 'Test link', 'author-box-citation' ); ?></a><button class="button button-primary" type="submit"><?php esc_html_e( 'Save settings', 'author-box-citation' ); ?></button></p>
    <p class="ck-affiliate-small"><?php esc_html_e( 'Testing opens your recommendation link in a new tab, even before saving. It does not verify approval, commission eligibility or a completed sale.', 'author-box-citation' ); ?></p>
    <noscript><p><?php esc_html_e( 'Enable JavaScript to preview and test links before saving.', 'author-box-citation' ); ?></p></noscript>
</div>
</div>
							<p class="description"><?php esc_html_e( 'If you use an affiliate link, clearly disclose your commission relationship to readers near the badge where required.', 'author-box-citation' ); ?></p>
						</div>
					</section>

					<h2><?php esc_html_e( 'Author resolution', 'author-box-citation' ); ?></h2>
					<p><?php esc_html_e( 'These settings preserve the free plugin’s native WordPress and Co-Authors Plus author workflow.', 'author-box-citation' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="citekit-abc-author-source"><?php esc_html_e( 'Automatic author source', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-author-source" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[author_source]">
									<option value="automatic" <?php selected( $options['author_source'], 'automatic' ); ?>><?php esc_html_e( 'Automatic — Co-Authors Plus first, then WordPress author', 'author-box-citation' ); ?></option>
									<option value="wordpress" <?php selected( $options['author_source'], 'wordpress' ); ?>><?php esc_html_e( 'WordPress post author only', 'author-box-citation' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Manual citation authors entered in a block or shortcode always take priority.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Author box fallback', 'author-box-citation' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_display_authors]" value="1" <?php checked( ! empty( $options['auto_display_authors'] ) ); ?> /> <?php esc_html_e( 'When the Name field is blank, show the resolved article author names automatically.', 'author-box-citation' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Co-Authors Plus', 'author-box-citation' ); ?></th>
							<td><strong><?php echo $cap_active ? esc_html__( 'Detected and active', 'author-box-citation' ) : esc_html__( 'Not detected', 'author-box-citation' ); ?></strong></td>
						</tr>
					</table>

					<h2><?php esc_html_e( 'Author box', 'author-box-citation' ); ?></h2>
					<p><?php esc_html_e( 'Presentation shared by every author box, whether placed automatically, via the block, or via the shortcode.', 'author-box-citation' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="citekit-abc-box-title"><?php esc_html_e( 'Heading', 'author-box-citation' ); ?></label></th>
							<td>
								<input id="citekit-abc-box-title" class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[author_box_title]" value="<?php echo esc_attr( $options['author_box_title'] ); ?>" placeholder="<?php esc_attr_e( 'About the author', 'author-box-citation' ); ?>" />
								<p class="description"><?php esc_html_e( 'Text shown above the author box. Leave blank to use “About the author” or “About the authors” automatically. The block and shortcode can override this per box with a title attribute.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="citekit-abc-label-style"><?php esc_html_e( 'Label style', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-label-style" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[label_style]">
									<option value="normal" <?php selected( isset( $options['label_style'] ) ? $options['label_style'] : 'normal', 'normal' ); ?>><?php esc_html_e( 'Normal (Cite this article)', 'author-box-citation' ); ?></option>
									<option value="caps" <?php selected( isset( $options['label_style'] ) ? $options['label_style'] : 'normal', 'caps' ); ?>><?php esc_html_e( 'Spaced capitals (CITE THIS ARTICLE)', 'author-box-citation' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'How labels such as “About the author”, “Cite this article”, the style buttons, Copy and Export are written.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'More posts link', 'author-box-citation' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[show_more]" value="1" <?php checked( ! empty( $options['show_more'] ) ); ?> /> <?php esc_html_e( 'Add a “More from …” link to each author’s other posts.', 'author-box-citation' ); ?></label>
								<p class="description"><?php esc_html_e( 'Authors with no other published posts, and authors typed in by hand, get no link. A box can override this with show_more="true" or show_more="false".', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Citation style', 'author-box-citation' ); ?></th>
							<td>
								<?php
								$selected_styles = CITEKIT_ABC_Styles::normalize_list( isset( $options['citation_styles'] ) ? $options['citation_styles'] : '' );
								$multi_styles    = CITEKIT_ABC_Styles::multi_style_available();
								foreach ( CITEKIT_ABC_Styles::STYLES as $style_key => $style_label ) :
									if ( ! $multi_styles && ! in_array( $style_key, $selected_styles, true ) ) {
										continue;
									}
									?>
									<label style="display:inline-block;margin:0 1.2em 0.4em 0;">
										<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[citation_styles][]" value="<?php echo esc_attr( $style_key ); ?>" <?php checked( in_array( $style_key, $selected_styles, true ) ); ?> />
										<?php echo esc_html( $style_label ); ?>
									</label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Styles available on this site. The first selected style is the one readers see. A shortcode can override this with style="chicago|apa|mla".', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Style switcher', 'author-box-citation' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[style_switcher]" value="1" <?php checked( ! empty( $options['style_switcher'] ) ); ?> /> <?php esc_html_e( 'Let readers switch between the selected styles.', 'author-box-citation' ); ?></label>
								<p class="description"><?php esc_html_e( 'Only shows when more than one style is selected.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="citekit-abc-citekit-link"><?php esc_html_e( 'Citation controls', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-citekit-link" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[citekit_link]">
									<option value="mark" <?php selected( $options['citekit_link'], 'mark' ); ?>><?php esc_html_e( 'Show the CiteKit mark beside “Cite this article”', 'author-box-citation' ); ?></option>
									<option value="heading" <?php selected( $options['citekit_link'], 'heading' ); ?>><?php esc_html_e( 'Link the citation heading to CiteKit', 'author-box-citation' ); ?></option>
									<option value="none" <?php selected( CITEKIT_ABC_Renderer::resolve_link_mode( $options ), 'none' ); ?>><?php esc_html_e( 'Standard citation controls', 'author-box-citation' ); ?></option>
									<?php if ( CITEKIT_ABC_Renderer::branding_unlocked() ) : ?>
										<option value="custom" <?php selected( $options['citekit_link'], 'custom' ); ?>><?php esc_html_e( 'Show this site’s own logo', 'author-box-citation' ); ?></option>
									<?php endif; ?>
									<option value="reformat" <?php selected( $options['citekit_link'], 'reformat' ); ?>><?php esc_html_e( 'Show a “Reformat citation style” link', 'author-box-citation' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Optional citation controls. Configure the public CiteKit badge separately above.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<?php if ( CITEKIT_ABC_Renderer::branding_unlocked() ) : ?>
						<tr>
							<th scope="row"><label for="citekit-abc-brand-logo"><?php esc_html_e( 'Logo image', 'author-box-citation' ); ?></label></th>
							<td>
								<input id="citekit-abc-brand-logo" class="regular-text code" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[brand_logo_url]" value="<?php echo esc_attr( isset( $options['brand_logo_url'] ) ? $options['brand_logo_url'] : '' ); ?>" placeholder="https://" />
								<p class="description"><?php esc_html_e( 'Used when “this site’s own logo” is selected above. Leave blank to use the theme’s site logo, then the site icon.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
						<?php endif; ?>
					</table>

					<?php
					foreach ( self::feature_classes() as $class ) {
						if ( method_exists( $class, 'render_settings' ) ) {
							call_user_func( array( $class, 'render_settings' ), $options, $post_types );
						}
					}
					?>

					<?php CITEKIT_ABC_Companion::render(); ?>

					<h2><?php esc_html_e( 'Data & privacy', 'author-box-citation' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'On uninstall', 'author-box-citation' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[delete_on_uninstall]" value="1" <?php checked( ! empty( $options['delete_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Delete all plugin data when the plugin is uninstalled', 'author-box-citation' ); ?></label>
								<p class="description"><?php esc_html_e( 'When checked, deleting the plugin also removes these settings, the citation details saved on posts and pages, and any citation templates. Deactivating the plugin never removes anything. Leave unchecked to keep your data if you reinstall.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
					</table>

					<?php submit_button(); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public static function render_upgrade_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$affiliate_url = 'https://citekit.com/affiliate-program/';
		if ( function_exists( 'abc_fs' )
			&& abc_fs()->has_affiliate_program()
			&& ! abc_fs()->is_activation_mode() ) {
			$affiliate_url = abc_fs()->_get_admin_page_url( 'affiliation' );
		}
		?>
		<div id="ck-abc-up">

		  <header class="masthead">
		    <div class="mast-id">
		      <?php  ?>
		      <span class="mast-logo" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="32" height="32" role="img" aria-label="CiteKit"><path fill="currentColor" d="M26 34 H126 V54 H74 V342 H126 V362 H26 Z"/><path fill="currentColor" d="M253 105L246 107L239 113L233 113L220 107L204 104L174 107L163 111L146 121L136 130L126 143L118 159L112 181L111 202L114 224L119 239L128 255L142 270L162 282L184 288L217 288L235 283L253 273L268 256L273 243L273 233L266 230L261 234L254 246L246 254L236 260L221 264L210 264L190 258L175 245L169 236L163 221L159 197L160 170L167 146L173 136L181 128L195 121L210 120L229 126L245 141L258 164L264 166L269 164L272 160L272 156L258 110Z"/><path fill="currentColor" d="M374 34 H274 V54 H326 V342 H274 V362 H374 Z"/></svg>
		      </span>
		      <span class="mast-name">Cite This Article<small>Author Box &amp; Citation</small></span>
		    </div>
		    <span class="mast-plan"><?php echo esc_html( abc_fs()->is_paying() ? 'Premium' : 'Free plan' ); ?></span>
		  </header>

		  <section class="hero">
		    <h1>Your own citation format for <em>every kind of content</em>.</h1>
		    <p>Premium lets you decide how every kind of content is cited, from photographs and datasets to reports and archival records.
		       Build a citation format once and it applies to everything of that type, on any post type, with its own layout and placement.</p>
		  </section>

		  <div class="band">
		    <div class="band-main">

		      <div class="demo">
		        <div class="demo-head">
		          <span class="avatar" aria-hidden="true">RH</span>
		          <div>
		            <div class="eyebrow">About the author</div>
		            <h3 class="demo-name">Dr. Rowan Hale</h3>
		            <p class="demo-bio">Research editor covering open science and scholarly publishing.</p>
		          </div>
		        </div>
		        <div class="demo-cite">
		          <div class="demo-cite-label"><span>Cite this article</span><span aria-hidden="true">&minus;</span></div>
		          <div class="demo-cite-body">
		            Hale, R. (2025). Reading the citation graph. <span class="j">The Review, 12</span>(3), 44&ndash;52. https://doi.org/10.1000/rev.2025.0344
		          </div>
		          <div class="fmt">
		            <span>BibTeX</span><span>RIS</span><span>CSL-JSON</span>
		            <span class="copy">Copy</span>
		          </div>
		        </div>
		      </div>

		      <div class="included">
		        <h3>Already included, free</h3>
		        <div class="inc-grid">
		          <div class="inc">
		            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 5"/></svg>
		            <div><b>Author box</b> on posts and pages, with avatar and bio.</div>
		          </div>
		          <div class="inc">
		            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 5"/></svg>
		            <div><b>Copy-ready citation</b> readers can grab in one click.</div>
		          </div>
		          <div class="inc">
		            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 5"/></svg>
		            <div><b>BibTeX, RIS and CSL-JSON</b> for reference managers.</div>
		          </div>
		          <div class="inc">
		            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 5"/></svg>
		            <div><b>Posts and pages</b> both covered, and you choose which.</div>
		          </div>
		          <div class="inc inc--wide">
		            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3.2L13 5"/></svg>
		            <div>
		              <b>Metadata in the page head</b>, so Zotero, Mendeley and Google Scholar
		              can read the title, authors and date without anyone retyping them.
		              <div class="inc-tags"><span>Highwire</span><span>Dublin Core</span><span>schema.org JSON-LD</span></div>
		            </div>
		          </div>
		        </div>
		      </div>

		    </div>

		    <div class="band-side">
		      <h2>Premium</h2>
		      <div class="price-one"><b>$79</b><i>/ year</i></div>
		      <p class="side-sub">One site &middot; billed yearly &middot; updates and support included</p>

		      <button class="buy" id="ck-up-buy" type="button" data-product-id="37029" data-plan-id="61439" data-public-key="pk_6b491611549deca86e1410e0b9778" data-licenses="1" data-name="<?php echo esc_attr__( 'Cite This Article – Author Box & Citation', 'author-box-citation' ); ?>">Get Premium
		        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
		      </button>
		      <p class="fine">14-day money-back guarantee &middot; secure checkout via Freemius</p>
		    </div>
		  </div>

		  <section class="pro">
		    <h2>What Premium adds</h2>
		    <p>Everything above keeps working. Premium adds your own citation formats, and control over the box on every content type.</p>

		    <div class="feats">
		      <div class="feat feat--lead">
		        <div class="feat-lead-text">
		          <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="2.8" width="14" height="14.4" rx="1.6"/><path d="M6.5 7h7M6.5 10h4.5M6.5 13h6"/></svg>Publisher citation templates</h3>
		          <p>Define your own citation formats for photographs, datasets, archival records and anything else you publish. Choose the fields, their order and the punctuation between them, then cite any item with one shortcode. Change the template and every citation that uses it follows.</p>
		          <div class="feat-tags"><span>Photograph</span><span>Dataset</span><span>Organization article</span><span>Archival document</span></div>
		        </div>
		        <div class="tpl-demo">
		          <div class="tpl-step">
		            <div class="tpl-label">In the post</div>
		            <code class="tpl-code">[photo-citation photo_title="Harbour pilots at the east slip, 1951" repository="Waterfront Photo Collection" archive_number="1951-0417" courtesy="Marjorie Ellison"]</code>
		          </div>
		          <div class="tpl-step">
		            <div class="tpl-label">Cite this photograph</div>
		            <p class="tpl-out">Harbour pilots at the east slip, 1951. Waterfront Photo Collection #1951-0417. Courtesy of Marjorie Ellison.</p>
		          </div>
		        </div>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="3.5" width="15" height="13" rx="2"/><path d="M2.5 7.5h15M7 3.5v13"/></svg>Custom post types</h3>
		        <p>Show the author box on reviews, research articles, reports, or any registered post type — not just posts and pages.</p>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="7" cy="7" r="3"/><path d="M2.5 16c0-2.5 2-4.2 4.5-4.2s4.5 1.7 4.5 4.2M14 6.5h4M14 10h4M14 13.5h3"/></svg>Per-type profiles</h3>
		        <p>Each content type gets its own layout, avatar shape and size, and image handling.</p>
		        <div class="feat-tags"><span>horizontal</span><span>single</span><span>combined</span><span>round</span><span>sm / md / lg</span></div>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4.5h14M3 9h9M3 13.5h14"/><circle cx="15" cy="9" r="2.2"/></svg>Placement control</h3>
		        <p>Five modes: before or after the content, before or after any CSS selector, or on a named theme hook with its own priority.</p>
		        <div class="feat-tags"><span>after_content</span><span>before_selector</span><span>hook</span></div>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2.8 5.5h14.4l-5.6 6.2v4.6l-3.2-1.7v-2.9z"/></svg>Targeting rules</h3>
		        <p>Include or exclude specific posts, authors and taxonomy terms, so the box appears only where it belongs.</p>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="9" height="9" rx="1.6"/><path d="M8 6V4.6A1.6 1.6 0 019.6 3H16a1 1 0 011 1v6.4A1.6 1.6 0 0115.4 12H14"/></svg>Duplicate protection</h3>
		        <p>When a theme or another plugin already prints a box, Cite This Article stands down instead of stacking a second one.</p>
		      </div>

		      <div class="feat">
		        <h3><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M10 2.6l6.4 3v4.6c0 3.6-2.6 6.4-6.4 7.2-3.8-.8-6.4-3.6-6.4-7.2V5.6z"/><path d="M7.4 10l1.9 1.9 3.5-3.7"/></svg>Priority support</h3>
		        <p>Licence holders go to the front of the queue, and get help with theme-specific placement.</p>
		      </div>
		    </div>
		  </section>

		  <section class="affil">
		    <h3>Already recommend Cite This Article?</h3>
		    <p>Join the affiliate programme and earn 25% on referred licences. <a href="<?php echo esc_url( $affiliate_url ); ?>">Apply from here &rarr;</a></p>
		  </section>

		  <footer class="site-footer">
		    <nav class="foot-links">
		      <a href="https://citekit.com/docs/">Docs</a>
		      <a href="https://citekit.com/changelog/">Changelog</a>
		      <a href="https://citekit.com/support/">Support</a>
		      <a href="https://citekit.com/affiliate-program/">Affiliate program</a>
		    </nav>
		    <div class="foot-meta">citekit.com &middot; Cite This Article</div>
		  </footer>

		</div>
		<?php
	}

	public static function public_post_types() {
		$objects = get_post_types( array( 'public' => true ), 'objects' );
		$out     = array();
		foreach ( $objects as $name => $object ) {
			if ( 'attachment' === $name ) {
				continue;
			}
			$out[ $name ] = $object->labels->singular_name ? $object->labels->singular_name : $name;
		}
		return $out;
	}

	/** Use our own upgrade screen for the same users who have its menu item. */
	public static function upgrade_url( $original = null ) {
		if ( null === $original || ! function_exists( 'abc_fs' ) || ! abc_fs()->is_not_paying() ) {
			return $original;
		}
		return admin_url( 'admin.php?page=' . self::UPGRADE_SLUG );
	}

	public static function route_pricing() {
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() || is_network_admin()
			|| 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! function_exists( 'abc_fs' )
			|| ! abc_fs()->is_not_paying() ) { return; }
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( in_array( $page, array( self::START_SLUG . '-pricing', 'author-box-citation-pricing' ), true ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::UPGRADE_SLUG ) );
			exit;
		}
	}

	public static function action_links( $links ) {
		if ( function_exists( 'abc_fs' ) && abc_fs()->is_not_paying() && current_user_can( 'manage_options' ) ) {
			$links['upgrade'] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::UPGRADE_SLUG ) ), esc_html__( 'Upgrade', 'author-box-citation' ) );
		}
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'author-box-citation' ) )
		);
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::START_SLUG ) ), esc_html__( 'Getting Started', 'author-box-citation' ) ) );
		return $links;
	}

	public static function settings_url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}
}
