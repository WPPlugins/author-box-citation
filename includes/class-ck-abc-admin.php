<?php
/**
 * Shared admin settings and Premium feature orchestration.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Admin {

	const PAGE_SLUG    = 'cite-this-article-settings';
	const UPGRADE_SLUG = 'cite-this-article-upgrade';
	const OPTION_KEY   = 'citekit_abc_settings';

	/**
	 * Admin page hook suffixes, captured at registration so assets are only
	 * enqueued on this plugin's own screens.
	 *
	 * @var string[]
	 */
	private static $page_hooks = array();

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CITEKIT_ABC_PLUGIN_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Shared settings plus defaults contributed by whichever feature modules
	 * are loaded. This is what makes feature-level Freemius gating safe.
	 */
	public static function defaults() {
		$defaults = array(
			'author_source'        => 'automatic',
			'auto_display_authors' => 1,
			'author_box_title'     => '',
			'citekit_link'         => 'logo',
			'brand_logo_url'       => '',
			'citation_styles'      => 'house',
			'style_switcher'       => 0,
			'show_more'            => 0,
		);

		foreach ( self::feature_classes() as $class ) {
			if ( method_exists( $class, 'defaults' ) ) {
				$defaults = array_merge( $defaults, (array) call_user_func( array( $class, 'defaults' ) ) );
			}
		}

		return $defaults;
	}

	/**
	 * Feature modules (free + premium) that contribute their own defaults,
	 * sanitization, and settings UI, in settings-page order. Only loaded
	 * classes are returned, so the free build naturally exposes just the free
	 * modules and the premium build adds placement and profiles.
	 */
	private static function feature_classes() {
		$classes = array(
			'CITEKIT_ABC_Exports',
			'CITEKIT_ABC_Citation_Metadata',
			'CITEKIT_ABC_Schema',
			'CITEKIT_ABC_Author_Archive',
			'CITEKIT_ABC_Placement',
			'CITEKIT_ABC_Profiles',
		);

		return array_values( array_filter( $classes, 'class_exists' ) );
	}

	public static function register_menu() {
		// Top-level menu so the Upgrade page can be a child of it (WordPress submenus can't nest).
		self::$page_hooks['settings'] = add_menu_page(
			__( 'Cite This Article – Author Box & Citation', 'author-box-citation' ),
			__( 'Cite This Article', 'author-box-citation' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-editor-quote',
			58
		);

		// Rename the auto-created first child from the menu title to "Settings".
		add_submenu_page(
			self::PAGE_SLUG,
			__( 'Cite This Article Settings', 'author-box-citation' ),
			__( 'Settings', 'author-box-citation' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		// Upgrade — a child of Cite This Article, shown only to non-paying installs.
		if ( function_exists( 'abc_fs' ) && abc_fs()->is_not_paying() ) {
			self::$page_hooks['upgrade'] = add_submenu_page(
				self::PAGE_SLUG,
				__( 'Upgrade to Premium', 'author-box-citation' ),
				__( 'Upgrade', 'author-box-citation' ),
				'manage_options',
				self::UPGRADE_SLUG,
				array( __CLASS__, 'render_upgrade_page' )
			);
		}
	}

	/**
	 * Enqueue the admin stylesheet (with locally bundled fonts) on the plugin's
	 * own screens, and the Freemius checkout only on the Upgrade screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array_filter( self::$page_hooks ), true ) ) {
			return;
		}

		wp_enqueue_style(
			'citekit-abc-admin',
			CITEKIT_ABC_PLUGIN_URL . 'assets/admin.css',
			array(),
			CITEKIT_ABC_VERSION
		);

		if ( isset( self::$page_hooks['upgrade'] ) && self::$page_hooks['upgrade'] === $hook_suffix ) {
			// Remote script permitted: Freemius is the payment service for this plugin.
			wp_enqueue_script( 'freemius-checkout', 'https://checkout.freemius.com/js/v1/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_script(
				'citekit-abc-admin-upgrade',
				CITEKIT_ABC_PLUGIN_URL . 'assets/admin-upgrade.js',
				array( 'freemius-checkout' ),
				CITEKIT_ABC_VERSION,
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
		if ( ! in_array( $source, array( 'automatic', 'wordpress', 'coauthors_plus' ), true ) ) {
			$source = 'automatic';
		}

		$citekit_link = isset( $input['citekit_link'] ) ? sanitize_key( $input['citekit_link'] ) : 'logo';
		if ( ! in_array( $citekit_link, array( 'logo', 'custom', 'heading', 'reformat', 'none' ), true ) ) {
			$citekit_link = 'logo';
		}
		// Replacing the mark with the site's own logo is premium. Removing it
		// ("No mark") is available to everyone: the mark is on by default, and
		// every site owner can turn it off.
		if ( 'custom' === $citekit_link && ! CITEKIT_ABC_Renderer::branding_unlocked() ) {
			$citekit_link = 'logo';
		}

		$styles_in = isset( $input['citation_styles'] ) ? (array) $input['citation_styles'] : array();
		$styles    = implode( '|', CITEKIT_ABC_Styles::normalize_list( $styles_in ) );

		$sanitized = array(
			'author_source'        => $source,
			'auto_display_authors' => empty( $input['auto_display_authors'] ) ? 0 : 1,
			'author_box_title'     => isset( $input['author_box_title'] ) ? sanitize_text_field( wp_unslash( $input['author_box_title'] ) ) : '',
			'citekit_link'         => $citekit_link,
			'brand_logo_url'       => isset( $input['brand_logo_url'] ) ? esc_url_raw( trim( (string) $input['brand_logo_url'] ) ) : '',
			'citation_styles'      => $styles,
			'style_switcher'       => empty( $input['style_switcher'] ) ? 0 : 1,
			'show_more'            => empty( $input['show_more'] ) ? 0 : 1,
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
					<span class="mast-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="36" height="36" role="img" aria-label="Cite This Article – Author Box & Citation"><path fill="currentColor" d="M31 34 L24 39 L22 45 L22 351 L25 358 L34 362 L124 361 L128 358 L130 352 L127 344 L119 341 L82 341 L79 340 L74 334 L74 62 L77 57 L84 54 L124 53 L129 48 L129 40 L122 34 Z"/><g transform="translate(54.1 25) scale(.76)"><path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/></g><g transform="translate(0 -10)"><path fill="currentColor" d="M134 338 C137 308 160 285 190 279 C193 278 197 277 200 277 C203 277 207 278 210 279 C240 285 263 308 266 338 C267 344 263 348 257 348 H143 C137 348 133 344 134 338 Z"/></g><path fill="currentColor" d="M271 37 L267 39 L264 44 L265 52 L269 56 L310 57 L316 59 L321 66 L321 343 L315 350 L312 351 L270 352 L265 356 L264 364 L265 367 L272 372 L364 372 L371 368 L374 361 L373 44 L369 39 L357 36 Z"/></svg></span>
					<div class="mast-name">Cite This Article – Author Box & Citation</div>
				</div>
				<span class="mast-plan mono">SETTINGS</span>
			</header>

			<div class="ck-abc-set-body">
				<?php settings_errors(); ?>
				<form action="options.php" method="post">
					<?php settings_fields( 'citekit_abc_settings_group' ); ?>

					<h2><?php esc_html_e( 'Author resolution', 'author-box-citation' ); ?></h2>
					<p><?php esc_html_e( 'These settings preserve the free plugin’s native WordPress and Co-Authors Plus author workflow.', 'author-box-citation' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="citekit-abc-author-source"><?php esc_html_e( 'Automatic author source', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-author-source" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[author_source]">
									<option value="automatic" <?php selected( $options['author_source'], 'automatic' ); ?>><?php esc_html_e( 'Automatic — Co-Authors Plus first, then WordPress author', 'author-box-citation' ); ?></option>
									<option value="wordpress" <?php selected( $options['author_source'], 'wordpress' ); ?>><?php esc_html_e( 'WordPress post author only', 'author-box-citation' ); ?></option>
									<option value="coauthors_plus" <?php selected( $options['author_source'], 'coauthors_plus' ); ?>><?php esc_html_e( 'Co-Authors Plus when available, then WordPress fallback', 'author-box-citation' ); ?></option>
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
							<th scope="row"><label for="citekit-abc-citekit-link"><?php esc_html_e( 'CiteKit link', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-citekit-link" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[citekit_link]">
									<option value="logo" <?php selected( $options['citekit_link'], 'logo' ); ?>><?php esc_html_e( 'Show the CiteKit mark beside “Cite this article”', 'author-box-citation' ); ?></option>
									<?php if ( CITEKIT_ABC_Renderer::branding_unlocked() ) : ?>
										<option value="custom" <?php selected( $options['citekit_link'], 'custom' ); ?>><?php esc_html_e( 'Show this site’s own logo instead', 'author-box-citation' ); ?></option>
									<?php endif; ?>
									<option value="heading" <?php selected( $options['citekit_link'], 'heading' ); ?>><?php esc_html_e( 'Link the citation heading to CiteKit', 'author-box-citation' ); ?></option>
									<option value="reformat" <?php selected( $options['citekit_link'], 'reformat' ); ?>><?php esc_html_e( 'Show a “Reformat citation style” link', 'author-box-citation' ); ?></option>
									<option value="none" <?php selected( $options['citekit_link'], 'none' ); ?>><?php esc_html_e( 'No mark', 'author-box-citation' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'How the citation control links to CiteKit. The default is a small CiteKit mark before the “Cite this article” label.', 'author-box-citation' ); ?></p>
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
		?>
		<div id="ck-abc-up">
			<header class="masthead">
				<div class="mast-id">
					<span class="mast-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="36" height="36" role="img" aria-label="Cite This Article – Author Box & Citation"><path fill="currentColor" d="M31 34 L24 39 L22 45 L22 351 L25 358 L34 362 L124 361 L128 358 L130 352 L127 344 L119 341 L82 341 L79 340 L74 334 L74 62 L77 57 L84 54 L124 53 L129 48 L129 40 L122 34 Z"/><g transform="translate(54.1 25) scale(.76)"><path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/></g><g transform="translate(0 -10)"><path fill="currentColor" d="M134 338 C137 308 160 285 190 279 C193 278 197 277 200 277 C203 277 207 278 210 279 C240 285 263 308 266 338 C267 344 263 348 257 348 H143 C137 348 133 344 134 338 Z"/></g><path fill="currentColor" d="M271 37 L267 39 L264 44 L265 52 L269 56 L310 57 L316 59 L321 66 L321 343 L315 350 L312 351 L270 352 L265 356 L264 364 L265 367 L272 372 L364 372 L371 368 L374 361 L373 44 L369 39 L357 36 Z"/></svg></span>
					<div class="mast-name">Cite This Article – Author Box & Citation</div>
				</div>
				<span class="mast-plan mono">FREE PLAN</span>
			</header>

			<section class="band">
				<h1>The same author box, tuned for <span class="ox">every kind of content</span>.</h1>
				<p class="desc">The free plugin covers the essentials &mdash; author boxes, citations, reference-manager exports, and citation metadata on your posts. Premium is for publications that run custom post types and need full control over where author boxes appear and how they look on each one.</p>
			</section>

			<div class="body">
				<div class="main-cell">
					<div class="specimen">
						<div class="ab">
							<div class="ab-h"><div class="ab-av">RH</div><div><div class="ab-k">About the author</div><div class="ab-n">Dr. Rowan Hale</div><div class="ab-b">Research editor covering open science and scholarly publishing.</div></div></div>
							<div class="ab-cite">
								<div class="ab-ct"><span>Cite this article</span><span>&minus;</span></div>
								<div class="ab-q">Hale, R. (2025). <span class="dim">Reading the citation graph.</span> The Review, 12(3), 44&ndash;52. https://doi.org/10.1000/rev.2025.0344</div>
								<div class="ab-ex"><span>BibTeX</span><span>RIS</span><span>CSL-JSON</span><span class="cp">Copy</span></div>
							</div>
						</div>
					</div>
					<ul class="features">
						<li><span class="mk"></span><div><h3>Custom post type support</h3><p>Show Cite This Article on reviews, research articles, reports, or any registered custom post type &mdash; not just standard posts.</p></div></li>
						<li><span class="mk"></span><div><h3>Per-content-type profiles</h3><p>Give each content type its own author-box layout, image settings, and presentation defaults.</p></div></li>
						<li><span class="mk"></span><div><h3>Advanced placement &amp; targeting</h3><p>Place author boxes by content position, CSS selector, or theme hook, with post, author, category, and taxonomy rules.</p></div></li>
						<li><span class="mk"></span><div><h3>Display &amp; exclusion rules</h3><p>Show or hide the box on specific posts, authors, or taxonomies, with duplicate protection.</p></div></li>
					</ul>
				</div>

				<div class="price-side">
					<div class="pricing">
						<div class="pricing-h"><h2>Choose your license</h2><p>Billed yearly &middot; updates &amp; support included</p></div>
						<div class="tiers" id="ck-up-tiers">
							<button type="button" class="tier" role="radio" aria-checked="true" data-licenses="1" data-price="49"><span class="radio"></span><span class="tb"><span class="tn">Single site</span><span class="ts">One production install</span></span><span class="tp">$49</span></button>
							<button type="button" class="tier" role="radio" aria-checked="false" data-licenses="5" data-price="99"><span class="radio"></span><span class="tb"><span class="tn">5 sites <span class="pop">POPULAR</span></span><span class="ts">Freelancers &amp; studios</span></span><span class="tp">$99</span></button>
							<button type="button" class="tier" role="radio" aria-checked="false" data-licenses="20" data-price="279"><span class="radio"></span><span class="tb"><span class="tn">20 sites</span><span class="ts">Agencies &amp; publishers</span></span><span class="tp">$279</span></button>
							<button type="button" class="tier" role="radio" aria-checked="false" data-licenses="100" data-price="529"><span class="radio"></span><span class="tb"><span class="tn">100 sites</span><span class="ts">Networks &amp; large agencies</span></span><span class="tp">$529</span></button>
						</div>
						<div class="checkout">
							<div class="total"><span class="lab">Total</span><span class="amt"><span id="ck-up-amt">$49</span><small>/ year</small></span></div>
							<button class="buy" id="ck-up-buy" type="button" data-product-id="37029" data-plan-id="61439" data-public-key="pk_6b491611549deca86e1410e0b9778" data-name="<?php echo esc_attr( 'Cite This Article – Author Box & Citation' ); ?>">Get Premium <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
							<p class="fine">14-day money-back guarantee &middot; secure checkout via Freemius</p>
						</div>
					</div>
				</div>
			</div>

			<footer class="site-footer">
				<nav class="foot-links"><a href="https://citekit.com/docs/">Docs</a><a href="https://citekit.com/changelog/">Changelog</a><a href="https://citekit.com/support/">Support</a></nav>
				<div class="foot-meta mono">citekit.com &middot; Cite This Article</div>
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

	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::settings_url() ), esc_html__( 'Settings', 'author-box-citation' ) )
		);
		return $links;
	}

	public static function settings_url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}
}
