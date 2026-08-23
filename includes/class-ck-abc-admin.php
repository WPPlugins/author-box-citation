<?php
/**
 * Shared admin settings and Premium feature orchestration.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Admin {

	const PAGE_SLUG  = 'cite-this-article-settings';
	const OPTION_KEY = 'citekit_abc_settings';
	const REDIRECT   = 'citekit_abc_activation_redirect';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_after_activation' ), 30 );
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
			'citekit_link'         => 'heading',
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
			'CITEKIT_ABC_Placement',
			'CITEKIT_ABC_Profiles',
		);

		return array_values( array_filter( $classes, 'class_exists' ) );
	}

	public static function maybe_redirect_after_activation() {
		if ( ! get_option( self::REDIRECT ) ) {
			return;
		}

		delete_option( self::REDIRECT );
		if ( ! current_user_can( 'manage_options' ) || wp_doing_ajax() ) {
			return;
		}
		if ( isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_safe_redirect( self::settings_url() );
		exit;
	}

	public static function register_menu() {
		// Top-level menu so the Upgrade page can be a child of it (WordPress submenus can't nest).
		add_menu_page(
			__( 'Cite This Article - Author Box', 'author-box-citation' ),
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
			add_submenu_page(
				self::PAGE_SLUG,
				__( 'Upgrade to Premium', 'author-box-citation' ),
				__( 'Upgrade', 'author-box-citation' ),
				'manage_options',
				'cite-this-article-upgrade',
				array( __CLASS__, 'render_upgrade_page' )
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

		$citekit_link = isset( $input['citekit_link'] ) ? sanitize_key( $input['citekit_link'] ) : 'heading';
		if ( ! in_array( $citekit_link, array( 'heading', 'reformat', 'none' ), true ) ) {
			$citekit_link = 'heading';
		}

		$sanitized = array(
			'author_source'        => $source,
			'auto_display_authors' => empty( $input['auto_display_authors'] ) ? 0 : 1,
			'author_box_title'     => isset( $input['author_box_title'] ) ? sanitize_text_field( wp_unslash( $input['author_box_title'] ) ) : '',
			'citekit_link'         => $citekit_link,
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

		self::render_settings_styles();
		?>
		<div id="ck-abc-set">
			<header class="masthead">
				<div class="mast-id">
					<span class="mast-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="36" height="36" role="img" aria-label="Cite This Article - Author Box"><path fill="currentColor" d="M31 34 L24 39 L22 45 L22 351 L25 358 L34 362 L124 361 L128 358 L130 352 L127 344 L119 341 L82 341 L79 340 L74 334 L74 62 L77 57 L84 54 L124 53 L129 48 L129 40 L122 34 Z"/><g transform="translate(54.1 25) scale(.76)"><path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/></g><g transform="translate(0 -10)"><path fill="currentColor" d="M134 338 C137 308 160 285 190 279 C193 278 197 277 200 277 C203 277 207 278 210 279 C240 285 263 308 266 338 C267 344 263 348 257 348 H143 C137 348 133 344 134 338 Z"/></g><path fill="currentColor" d="M271 37 L267 39 L264 44 L265 52 L269 56 L310 57 L316 59 L321 66 L321 343 L315 350 L312 351 L270 352 L265 356 L264 364 L265 367 L272 372 L364 372 L371 368 L374 361 L373 44 L369 39 L357 36 Z"/></svg></span>
					<div class="mast-name">Cite This Article - Author Box</div>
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
							<th scope="row"><label for="citekit-abc-citekit-link"><?php esc_html_e( 'CiteKit link', 'author-box-citation' ); ?></label></th>
							<td>
								<select id="citekit-abc-citekit-link" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[citekit_link]">
									<option value="heading" <?php selected( $options['citekit_link'], 'heading' ); ?>><?php esc_html_e( 'Link the citation heading to CiteKit', 'author-box-citation' ); ?></option>
									<option value="reformat" <?php selected( $options['citekit_link'], 'reformat' ); ?>><?php esc_html_e( 'Show a “Reformat citation style” link', 'author-box-citation' ); ?></option>
									<option value="none" <?php selected( $options['citekit_link'], 'none' ); ?>><?php esc_html_e( 'No link', 'author-box-citation' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'How the citation panel links to CiteKit. The default adds no extra text — the small “Citation” heading becomes the link.', 'author-box-citation' ); ?></p>
							</td>
						</tr>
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

	private static function render_settings_styles() {
		?>
		<link rel="preconnect" href="https://fonts.googleapis.com">
		<link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
		<style>
		#ck-abc-set{background:#fff;color:#171E26;font-family:"IBM Plex Sans",-apple-system,system-ui,sans-serif;font-size:14px;line-height:1.45;-webkit-font-smoothing:antialiased;display:flex;flex-direction:column;border:1px solid #D2D3D7;margin:0 0 0 -20px;max-width:100%;}
		#ck-abc-set *{box-sizing:border-box;}
		#ck-abc-set .masthead{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:13px 36px;border-bottom:1px solid #171E26;}
		#ck-abc-set .mast-id{display:flex;align-items:center;gap:11px;}
		#ck-abc-set .mast-logo{width:36px;height:36px;color:#6E2A38;display:flex;align-items:center;justify-content:center;}
		#ck-abc-set .mast-logo svg{width:36px;height:36px;display:block;}
		#ck-abc-set .mast-name{font-family:"Newsreader",Georgia,serif;font-size:17px;font-weight:600;line-height:1;}
		#ck-abc-set .mast-plan{font-family:"IBM Plex Mono",ui-monospace,monospace;font-size:10px;letter-spacing:.12em;color:#434C57;border:1px solid #D2D3D7;padding:5px 10px;}
		#ck-abc-set .ck-abc-set-body{padding:22px 36px 34px;max-width:900px;}
		#ck-abc-set h2{font-family:"Newsreader",Georgia,serif;font-weight:600;font-size:19px;color:#171E26;margin:26px 0 4px;padding-top:24px;border-top:1px solid #E7E7E9;}
		#ck-abc-set h2:first-of-type{border-top:0;padding-top:2px;margin-top:2px;}
		#ck-abc-set hr{display:none;}
		#ck-abc-set p{color:#434C57;font-size:13.5px;line-height:1.55;}
		#ck-abc-set .form-table th{font-weight:600;color:#171E26;}
		#ck-abc-set .form-table .description{color:#828993;}
		#ck-abc-set .regular-text,#ck-abc-set select,#ck-abc-set input[type=text]{border-color:#c8cbd0;}
		#ck-abc-set .submit{margin:22px 0 0;padding-top:18px;border-top:1px solid #E7E7E9;}
		#ck-abc-set .button-primary{background:#6E2A38;border-color:#54202B;box-shadow:none;text-shadow:none;}
		#ck-abc-set .button-primary:hover,#ck-abc-set .button-primary:focus{background:#54202B;border-color:#54202B;}
		</style>
		<?php
	}


	public static function render_upgrade_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<link rel="preconnect" href="https://fonts.googleapis.com">
		<link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,500;6..72,600&family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
		<style>
		#ck-abc-up{--bg:#fff;--panel-2:#F5F4F2;--ink:#171E26;--ink-soft:#434C57;--muted:#828993;--line:#E7E7E9;--line-strong:#D2D3D7;--oxblood:#6E2A38;--oxblood-700:#54202B;--oxblood-tint:#F6ECEF;--brass:#94742A;--brass-line:#CBB472;background:var(--bg);color:var(--ink);font-family:"IBM Plex Sans",system-ui,sans-serif;font-size:14px;line-height:1.45;-webkit-font-smoothing:antialiased;display:flex;flex-direction:column;border:1px solid var(--line-strong);margin:0 0 0 -20px;max-width:100%;}
		#ck-abc-up *{box-sizing:border-box;}
		#ck-abc-up .mono{font-family:"IBM Plex Mono",ui-monospace,monospace;}
		#ck-abc-up h1,#ck-abc-up h2,#ck-abc-up h3{font-family:"Newsreader",Georgia,serif;font-weight:500;margin:0;letter-spacing:-.012em;padding:0;}
		#ck-abc-up .masthead{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:13px 36px;border-bottom:1px solid var(--ink);}
		#ck-abc-up .mast-id{display:flex;align-items:center;gap:11px;}
		#ck-abc-up .mast-logo{width:36px;height:36px;color:var(--oxblood);display:flex;align-items:center;justify-content:center;}
		#ck-abc-up .mast-logo svg{width:36px;height:36px;display:block;}
		#ck-abc-up .mast-name{font-family:"Newsreader",serif;font-size:17px;font-weight:600;line-height:1;}
		#ck-abc-up .mast-plan{font-size:10px;letter-spacing:.12em;color:var(--ink-soft);border:1px solid var(--line-strong);padding:5px 10px;}
		#ck-abc-up .band{padding:26px 36px;border-bottom:1px solid var(--line);}
		#ck-abc-up .band h1{font-size:32px;line-height:1.06;letter-spacing:-.02em;}
		#ck-abc-up .band h1 .ox{color:var(--oxblood);}
		#ck-abc-up .band .desc{margin:12px 0 0;font-size:14.5px;line-height:1.55;color:var(--ink-soft);max-width:92ch;}
		#ck-abc-up .body{margin:0 36px;display:grid;grid-template-columns:1fr 1fr;gap:0;align-items:start;}
		#ck-abc-up .main-cell{padding:28px 44px 32px 0;border-right:1px solid var(--line);}
		#ck-abc-up .ab{background:var(--bg);border:1px solid var(--line-strong);padding:24px 26px 22px;box-shadow:0 18px 38px -24px rgba(23,30,38,.42);}
		#ck-abc-up .ab-h{display:flex;gap:15px;}
		#ck-abc-up .ab-av{width:50px;height:50px;flex:0 0 50px;border-radius:50%;background:linear-gradient(155deg,#7c3040,#54202b);color:#fff;display:grid;place-items:center;font-family:"Newsreader",serif;font-size:20px;}
		#ck-abc-up .ab-k{font-size:10.5px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);}
		#ck-abc-up .ab-n{font-family:"Newsreader",serif;font-size:20px;font-weight:600;line-height:1.2;}
		#ck-abc-up .ab-b{font-size:13.5px;color:var(--ink-soft);margin-top:5px;line-height:1.5;}
		#ck-abc-up .ab-cite{margin-top:18px;padding-top:15px;border-top:1px solid var(--line);}
		#ck-abc-up .ab-ct{display:flex;justify-content:space-between;font-size:13px;font-weight:500;color:var(--oxblood);}
		#ck-abc-up .ab-q{font-family:"IBM Plex Mono",monospace;font-size:12.5px;line-height:1.65;color:var(--ink);background:var(--panel-2);border-left:2.5px solid var(--oxblood);padding:13px 15px;margin-top:12px;}
		#ck-abc-up .ab-q .dim{color:var(--muted);}
		#ck-abc-up .ab-ex{display:flex;gap:8px;margin-top:12px;}
		#ck-abc-up .ab-ex span{font-family:"IBM Plex Mono",monospace;font-size:11px;border:1px solid var(--line-strong);padding:6px 11px;color:var(--ink-soft);}
		#ck-abc-up .ab-ex .cp{margin-left:auto;color:var(--oxblood);border-color:var(--oxblood-tint);background:var(--oxblood-tint);}
		#ck-abc-up .features{list-style:none;margin:26px 0 0;padding:24px 0 0;border-top:1px solid var(--line);}
		#ck-abc-up .features li{padding:16px 0;border-bottom:1px solid var(--line);display:grid;grid-template-columns:12px 1fr;gap:14px;}
		#ck-abc-up .features li:first-child{padding-top:0;}
		#ck-abc-up .features li:last-child{border-bottom:0;padding-bottom:0;}
		#ck-abc-up .features .mk{width:6px;height:6px;background:var(--oxblood);margin-top:8px;}
		#ck-abc-up .features h3{font-size:16.5px;font-weight:600;}
		#ck-abc-up .features p{margin:4px 0 0;font-size:13.5px;color:var(--ink-soft);line-height:1.5;}
		#ck-abc-up .features code{font-family:"IBM Plex Mono",monospace;font-size:12.5px;background:var(--panel-2);padding:0 3px;}
		#ck-abc-up .price-side{padding:28px 0 32px 44px;}
		#ck-abc-up .pricing{max-width:410px;}
		#ck-abc-up .pricing-h h2{font-size:21px;}
		#ck-abc-up .pricing-h p{font-size:12.5px;color:var(--muted);margin:5px 0 0;letter-spacing:.01em;}
		#ck-abc-up .tiers{margin-top:20px;display:flex;flex-direction:column;gap:9px;}
		#ck-abc-up .tier{display:flex;align-items:center;gap:13px;width:100%;text-align:left;cursor:pointer;background:var(--bg);border:1px solid var(--line);border-radius:9px;padding:14px 16px;transition:border-color .14s,background .14s,box-shadow .14s;}
		#ck-abc-up .tier:hover{border-color:var(--line-strong);}
		#ck-abc-up .tier .radio{width:17px;height:17px;border:1.5px solid var(--line-strong);border-radius:50%;position:relative;flex:0 0 17px;}
		#ck-abc-up .tier .tb{flex:1;}
		#ck-abc-up .tier .tn{font-weight:600;font-size:14.5px;display:flex;align-items:center;gap:8px;}
		#ck-abc-up .tier .ts{font-size:12px;color:var(--muted);margin-top:1px;}
		#ck-abc-up .tier .tp{font-family:"Newsreader",serif;font-size:20px;letter-spacing:-.01em;}
		#ck-abc-up .tier .pop{font-family:"IBM Plex Mono",monospace;font-size:8.5px;letter-spacing:.07em;color:var(--brass);border:1px solid var(--brass-line);border-radius:3px;padding:2px 6px;font-weight:400;}
		#ck-abc-up .tier[aria-checked="true"]{border-color:var(--oxblood);background:var(--oxblood-tint);box-shadow:inset 0 0 0 1px var(--oxblood);}
		#ck-abc-up .tier[aria-checked="true"] .radio{border-color:var(--oxblood);}
		#ck-abc-up .tier[aria-checked="true"] .radio::after{content:"";position:absolute;inset:3.5px;border-radius:50%;background:var(--oxblood);}
		#ck-abc-up .tier[aria-checked="true"] .tn{color:var(--oxblood);}
		#ck-abc-up .checkout{margin-top:22px;padding-top:20px;border-top:1px solid var(--line);}
		#ck-abc-up .total{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:16px;}
		#ck-abc-up .total .lab{font-size:13px;color:var(--ink-soft);}
		#ck-abc-up .total .amt{font-family:"Newsreader",serif;font-size:36px;line-height:1;letter-spacing:-.02em;}
		#ck-abc-up .total .amt small{font-size:13px;color:var(--muted);font-family:"IBM Plex Sans";margin-left:6px;letter-spacing:0;}
		#ck-abc-up .buy{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;cursor:pointer;font-family:"IBM Plex Sans",sans-serif;font-weight:600;font-size:15px;color:#fff;background:var(--oxblood);border:1px solid var(--oxblood-700);border-radius:9px;padding:14px;transition:background .14s;}
		#ck-abc-up .buy:hover{background:var(--oxblood-700);}
		#ck-abc-up .buy svg{width:16px;height:16px;}
		#ck-abc-up .fine{margin:12px 0 0;font-size:11.5px;color:var(--muted);text-align:center;line-height:1.5;}
		#ck-abc-up .site-footer{border-top:1px solid var(--line);padding:18px 36px;display:flex;align-items:center;justify-content:space-between;gap:24px;flex-wrap:wrap;}
		#ck-abc-up .foot-links{display:flex;gap:26px;flex-wrap:wrap;}
		#ck-abc-up .foot-links a{color:var(--ink-soft);text-decoration:none;font-size:13px;}
		#ck-abc-up .foot-links a:hover{color:var(--oxblood);}
		#ck-abc-up .foot-meta{font-size:11px;letter-spacing:.06em;color:var(--muted);}
		@media (max-width:1000px){#ck-abc-up .body{grid-template-columns:1fr;}#ck-abc-up .main-cell{border-right:0;padding:24px 0 24px;}#ck-abc-up .price-side{padding:8px 0 24px;}}
		</style>

		<div id="ck-abc-up">
			<header class="masthead">
				<div class="mast-id">
					<span class="mast-logo"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="36" height="36" role="img" aria-label="Cite This Article - Author Box"><path fill="currentColor" d="M31 34 L24 39 L22 45 L22 351 L25 358 L34 362 L124 361 L128 358 L130 352 L127 344 L119 341 L82 341 L79 340 L74 334 L74 62 L77 57 L84 54 L124 53 L129 48 L129 40 L122 34 Z"/><g transform="translate(54.1 25) scale(.76)"><path fill="currentColor" d="M253 105 L246 107 L239 113 L233 113 L220 107 L204 104 L174 107 L163 111 L146 121 L136 130 L126 143 L118 159 L112 181 L111 202 L114 224 L119 239 L128 255 L142 270 L162 282 L184 288 L217 288 L235 283 L253 273 L268 256 L273 243 L273 233 L266 230 L261 234 L254 246 L246 254 L236 260 L221 264 L210 264 L190 258 L175 245 L169 236 L163 221 L159 197 L160 170 L167 146 L173 136 L181 128 L195 121 L210 120 L229 126 L245 141 L258 164 L264 166 L269 164 L272 160 L272 156 L258 110 Z"/></g><g transform="translate(0 -10)"><path fill="currentColor" d="M134 338 C137 308 160 285 190 279 C193 278 197 277 200 277 C203 277 207 278 210 279 C240 285 263 308 266 338 C267 344 263 348 257 348 H143 C137 348 133 344 134 338 Z"/></g><path fill="currentColor" d="M271 37 L267 39 L264 44 L265 52 L269 56 L310 57 L316 59 L321 66 L321 343 L315 350 L312 351 L270 352 L265 356 L264 364 L265 367 L272 372 L364 372 L371 368 L374 361 L373 44 L369 39 L357 36 Z"/></svg></span>
					<div class="mast-name">Cite This Article - Author Box</div>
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
							<div class="total"><span class="lab">Total</span><span class="amt" id="ck-up-amt">$49<small>/ year</small></span></div>
							<button class="buy" id="ck-up-buy" type="button">Get Premium <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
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

		<script src="https://checkout.freemius.com/js/v1/"></script>
		<script>
		(function(){
			var tiers=[].slice.call(document.querySelectorAll('#ck-up-tiers .tier'));
			var amt=document.getElementById('ck-up-amt'), cur=tiers[0];
			function pick(el){ cur=el; tiers.forEach(function(t){ t.setAttribute('aria-checked', t===el?'true':'false'); });
				amt.innerHTML='$'+el.getAttribute('data-price')+'<small>/ year</small>'; }
			tiers.forEach(function(t){ t.addEventListener('click',function(){ pick(t); }); });
			var buy=document.getElementById('ck-up-buy');
			if(buy){ buy.addEventListener('click',function(e){ e.preventDefault();
				if(!(window.FS&&FS.Checkout)){ return; }
				new FS.Checkout({product_id:'37029',plan_id:'61439',public_key:'pk_6b491611549deca86e1410e0b9778'})
					.open({name:'Cite This Article - Author Box',billing_cycle:'annual',licenses:cur.getAttribute('data-licenses'),
						purchaseCompleted:function(r){ if(window.location){ window.location.reload(); } }}); }); }
		})();
		</script>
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
		return admin_url( 'tools.php?page=' . self::PAGE_SLUG );
	}

	private static function citekit_parent_slug() {
		global $menu;
		if ( ! is_array( $menu ) ) {
			return '';
		}
		foreach ( $menu as $item ) {
			if ( empty( $item[2] ) ) {
				continue;
			}
			$title = isset( $item[0] ) ? wp_strip_all_tags( $item[0] ) : '';
			$slug  = (string) $item[2];
			if ( false !== stripos( $title, 'CiteKit' ) || 0 === strpos( strtolower( $slug ), 'citekit' ) ) {
				return $slug;
			}
		}
		return '';
	}
}
