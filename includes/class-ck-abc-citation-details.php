<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Citation_Details {
	const META_PREFIX = '_citekit_abc_cite_';
	const NONCE       = 'citekit_abc_citation_details_nonce';

	public static function fields() {
		return array(
			'author'      => 'string',
			'author_type' => 'string',
			'title'       => 'string',
			'published'   => 'string',
			'no_date'     => 'string',
			'site'        => 'string',
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_panel' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_classic' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
	}

	public static function supported_post_types() {
		$available = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( empty( $type->public ) && ! in_array( $type->name, array( 'post', 'page' ), true ) ) {
				continue;
			}

			if ( ! post_type_supports( $type->name, 'custom-fields' ) ) {
				continue;
			}
			$available[] = $type->name;
		}
		$allowed = CITEKIT_ABC_Citation_Metadata::allowed_post_types( $available );

		return array_values( array_unique( (array) apply_filters( 'citekit_abc_citation_details_post_types', $allowed ) ) );
	}

	public static function supports( $post_id ) {
		$type = get_post_type( $post_id );
		return $type && in_array( $type, self::supported_post_types(), true );
	}

	public static function register_meta() {
		foreach ( self::supported_post_types() as $post_type ) {
			foreach ( self::fields() as $field => $type ) {
				register_post_meta(
					$post_type,
					self::META_PREFIX . $field,
					array(
						'type'              => $type,
						'single'            => true,
						'default'           => '',
						'show_in_rest'      => true,
						'sanitize_callback' => array( __CLASS__, 'sanitize_field' ),

						'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
							return current_user_can( 'edit_post', $post_id );
						},
					)
				);
			}
		}
	}

	public static function sanitize_field( $value, $meta_key = '' ) {
		$field = str_replace( self::META_PREFIX, '', (string) $meta_key );
		$value = is_scalar( $value ) ? (string) $value : '';

		switch ( $field ) {
			case 'author':

				return sanitize_textarea_field( $value );

			case 'author_type':
				$value = strtolower( trim( $value ) );
				return in_array( $value, array( 'person', 'organization', 'none' ), true ) ? $value : '';

			case 'no_date':
				return '1' === $value ? '1' : ( '0' === $value ? '0' : '' );

			case 'published':
				return sanitize_text_field( $value );

			default:
				return sanitize_text_field( wp_strip_all_tags( $value ) );
		}
	}

	public static function stored( $post_id ) {
		$post_id = absint( $post_id );
		$out     = array();
		if ( ! $post_id ) {
			return $out;
		}
		foreach ( array_keys( self::fields() ) as $field ) {
			$raw = get_post_meta( $post_id, self::META_PREFIX . $field, true );
			$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
			if ( '' !== $raw ) {
				$out[ $field ] = $raw;
			}
		}
		return $out;
	}

	public static function type_defaults( $post_type ) {
		$defaults = array();

		if ( 'page' === $post_type ) {
			$defaults = array(

				'author_source' => 'site',

				'author_type'   => 'organization',
				'no_date'       => '1',
			);
		}

		return (array) apply_filters( 'citekit_abc_citation_details_defaults', $defaults, $post_type );
	}

	public static function values( $post_id ) {
		$post_id = absint( $post_id );

		$values = $post_id
			? self::resolve( self::stored( $post_id ), get_post_type( $post_id ) )

			: array( 'no_date' => true );

		return (array) apply_filters( 'citekit_abc_citation_details_values', $values, $post_id );
	}

	public static function resolve( array $stored, $post_type ) {
		$values = array_merge( self::type_defaults( $post_type ), $stored );

		if ( ! empty( $stored['published'] ) && ! isset( $stored['no_date'] ) ) {
			$values['no_date'] = '0';
		}

		if ( ! empty( $stored['author'] ) ) {
			unset( $values['author_source'] );
		}

		$values['no_date'] = ( '1' === (string) ( $values['no_date'] ?? '' ) );

		return $values;
	}

	public static function enqueue_panel() {
		$post = get_post();
		if ( ! $post || ! self::supports( $post->ID ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		wp_enqueue_script(
			'citekit-abc-citation-details',
			CITEKIT_ABC_PLUGIN_URL . 'assets/citation-details-panel.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch' ),
			CITEKIT_ABC_Assets::version( 'assets/citation-details-panel.js' ),
			true
		);

		wp_localize_script(
			'citekit-abc-citation-details',
			'CITEKIT_ABC_DETAILS',
			array(
				'prefix'   => self::META_PREFIX,
				'siteName' => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'isPage'   => 'page' === $post->post_type,
			)
		);

		wp_set_script_translations( 'citekit-abc-citation-details', 'author-box-citation' );

		wp_register_style( 'citekit-abc-citation-details', false, array(), CITEKIT_ABC_Assets::version( 'assets/citation-details-panel.js' ) );
		wp_enqueue_style( 'citekit-abc-citation-details' );
		wp_add_inline_style( 'citekit-abc-citation-details', self::panel_css() );
	}

	private static function panel_css() {
		return '.citekit-abc-citation-details__intro{margin:0 0 16px;font-size:13px;line-height:1.5;color:#1e1e1e}
.citekit-abc-citation-details__field{margin:0 0 16px}
.citekit-abc-citation-details__field .components-base-control{margin-bottom:0}
.citekit-abc-citation-details__field .components-base-control__help{margin:6px 0 0}
.citekit-abc-citation-details__toggle .components-toggle-control .components-flex{align-items:center;gap:8px}
.citekit-abc-citation-details .citekit-abc-citation-details__toggle p.citekit-abc-citation-details__help{margin:0;padding-top:8px;font-size:12px;line-height:1.5;color:#3c434a}
.citekit-abc-citation-details__preview{margin:4px 0 0;padding:10px 12px;border:1px solid #dcdcde;background:#f6f7f7}
.citekit-abc-citation-details__preview-label{display:block;font-size:12px;font-weight:600;color:#1d2327;margin-bottom:6px}
.citekit-abc-citation-details__preview p{margin:0;font-size:12.5px;line-height:1.6;color:#1e1e1e;overflow-wrap:anywhere}';
	}

	/**
	 * Classic editor: the meta box gets the same live preview as the block
	 * editor panel, from the same endpoint.
	 */
	public static function enqueue_classic( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) ) {
			return;
		}
		$post = get_post();
		if ( ! $post || ! self::supports( $post->ID ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		wp_enqueue_script(
			'citekit-abc-citation-details-classic',
			CITEKIT_ABC_PLUGIN_URL . 'assets/citation-details-classic.js',
			array(),
			CITEKIT_ABC_Assets::version( 'assets/citation-details-classic.js' ),
			true
		);
		wp_localize_script(
			'citekit-abc-citation-details-classic',
			'CITEKIT_ABC_DETAILS_CLASSIC',
			array(
				'endpoint' => esc_url_raw( rest_url( 'cite-this-article/v1/citation-preview/' . $post->ID ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'preview'  => __( 'Preview', 'author-box-citation' ),
			)
		);

		wp_register_style( 'citekit-abc-citation-details-classic', false, array(), CITEKIT_ABC_Assets::version( 'assets/citation-details-classic.js' ) );
		wp_enqueue_style( 'citekit-abc-citation-details-classic' );
		wp_add_inline_style(
			'citekit-abc-citation-details-classic',
			'#citekit-abc-citation-details .ck-abc-cd__intro{margin:4px 0 14px;font-size:13px;line-height:1.5;color:#1d2327}
#citekit-abc-citation-details .ck-abc-cd__field{margin:0 0 14px}
#citekit-abc-citation-details .ck-abc-cd__field>label{display:block;font-weight:600;margin-bottom:4px;color:#1d2327}
#citekit-abc-citation-details .ck-abc-cd__help{display:block;margin-top:5px;font-size:12px;line-height:1.5;color:#3c434a}
#citekit-abc-citation-details .ck-abc-cd__check{display:flex;align-items:center;gap:6px;font-weight:600;color:#1d2327}
#citekit-abc-citation-details .ck-abc-cd__check input{margin:0}
#citekit-abc-citation-details .ck-abc-cd__preview{margin:4px 0 2px;padding:10px 12px;border:1px solid #dcdcde;background:#f6f7f7}
#citekit-abc-citation-details .ck-abc-cd__preview[hidden],#citekit-abc-citation-details .ck-abc-cd__field[hidden]{display:none}
#citekit-abc-citation-details .ck-abc-cd__preview-label{display:block;font-size:12px;font-weight:600;color:#1d2327;margin-bottom:6px}
#citekit-abc-citation-details .ck-abc-cd__preview p{margin:0;font-size:12.5px;line-height:1.6;color:#1d2327;overflow-wrap:anywhere}'
		);
	}

	public static function register_rest_routes() {
		register_rest_route(
			'cite-this-article/v1',
			'/citation-preview/(?P<post_id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => static function ( WP_REST_Request $request ) {
					$post_id = absint( $request['post_id'] );
					return $post_id && current_user_can( 'edit_post', $post_id );
				},
				'args'                => array(
					'post_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	public static function rest_preview( WP_REST_Request $request ) {
		$post_id = absint( $request['post_id'] );
		$body    = $request->get_json_params();
		$body    = is_array( $body ) ? $body : array();

		$values = array();
		foreach ( array_keys( self::fields() ) as $field ) {
			if ( isset( $body[ $field ] ) ) {
				$values[ $field ] = self::sanitize_field( $body[ $field ], self::META_PREFIX . $field );
			}
		}

		$values = self::resolve(
			array_filter(
				$values,
				static function ( $v ) {
					return '' !== $v;
				}
			),
			get_post_type( $post_id )
		);

		$stand_in = static function () use ( $values ) {
			return $values;
		};
		add_filter( 'citekit_abc_citation_details_values', $stand_in, 99 );
		$data = CITEKIT_ABC_Citation::build( array(), $post_id );
		remove_filter( 'citekit_abc_citation_details_values', $stand_in, 99 );

		$options = wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
		$styles  = CITEKIT_ABC_Styles::normalize_list( isset( $options['citation_styles'] ) ? $options['citation_styles'] : '' );
		$style   = $styles ? (string) $styles[0] : '';

		return rest_ensure_response(
			array(
				'citation' => CITEKIT_ABC_Styles::format( $style, $data ),
				'style'    => CITEKIT_ABC_Styles::label( $style ),
			)
		);
	}

	public static function add_meta_box() {
		foreach ( self::supported_post_types() as $post_type ) {
			add_meta_box(
				'citekit-abc-citation-details',
				__( 'Cite This Article – Citation details', 'author-box-citation' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'side',
				'default',

				array( '__back_compat_meta_box' => true )
			);
		}
	}

	public static function render_meta_box( $post ) {
		$stored  = self::stored( $post->ID );
		$default = self::type_defaults( $post->post_type );
		$site    = wp_strip_all_tags( get_bloginfo( 'name' ) );
		$no_date = isset( $stored['no_date'] ) ? '1' === $stored['no_date'] : '1' === (string) ( $default['no_date'] ?? '' );
		$field   = static function ( $key ) use ( $stored ) {
			return isset( $stored[ $key ] ) ? $stored[ $key ] : '';
		};

		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p class="ck-abc-cd__intro">
			<?php esc_html_e( 'How Cite This Article cites this page. Leave a field empty to use what the site already knows.', 'author-box-citation' ); ?>
		</p>

		<div class="ck-abc-cd__field" id="citekit-abc-cite-author-field"<?php echo 'none' === $field( 'author_type' ) ? ' hidden' : ''; ?>>
			<label for="citekit-abc-cite-author"><?php esc_html_e( 'Author(s)', 'author-box-citation' ); ?></label>
			<textarea id="citekit-abc-cite-author" name="citekit_abc_cite[author]" rows="2" class="widefat" placeholder="<?php echo esc_attr( isset( $default['author_source'] ) ? $site : '' ); ?>"><?php echo esc_textarea( $field( 'author' ) ); ?></textarea>
			<span class="ck-abc-cd__help"><?php esc_html_e( 'One per line, or separated by |. Leave empty to use the post’s own author.', 'author-box-citation' ); ?></span>
		</div>

		<div class="ck-abc-cd__field">
			<label for="citekit-abc-cite-author-type"><?php esc_html_e( 'Author type', 'author-box-citation' ); ?></label>
			<?php
			$type    = $field( 'author_type' );
			$is_org  = isset( $default['author_source'] ) && 'site' === $default['author_source'];
			$options = array(
				''             => $is_org
					? __( 'Automatic (organization)', 'author-box-citation' )
					: __( 'Automatic', 'author-box-citation' ),
				'person'       => __( 'Person', 'author-box-citation' ),
				'organization' => __( 'Organization', 'author-box-citation' ),
				'none'         => __( 'No author', 'author-box-citation' ),
			);
			?>
			<select id="citekit-abc-cite-author-type" name="citekit_abc_cite[author_type]" class="widefat">
				<?php foreach ( $options as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="ck-abc-cd__help"><?php esc_html_e( 'Organizations are cited whole, never inverted or shortened to initials. No author cites the title first.', 'author-box-citation' ); ?></span>
		</div>

		<div class="ck-abc-cd__field">
			<label for="citekit-abc-cite-title"><?php esc_html_e( 'Title', 'author-box-citation' ); ?></label>
			<input type="text" id="citekit-abc-cite-title" name="citekit_abc_cite[title]" class="widefat" value="<?php echo esc_attr( $field( 'title' ) ); ?>" placeholder="<?php echo esc_attr( wp_strip_all_tags( get_the_title( $post->ID ) ) ); ?>">
		</div>

		<div class="ck-abc-cd__field">
			<label class="ck-abc-cd__check"><input type="checkbox" id="citekit-abc-cite-no-date" name="citekit_abc_cite[no_date]" value="1" <?php checked( $no_date ); ?>> <?php esc_html_e( 'No date', 'author-box-citation' ); ?></label>
			<span class="ck-abc-cd__help"><?php esc_html_e( 'Cite as n.d., for a page that carries no publication date.', 'author-box-citation' ); ?></span>
		</div>

		<div class="ck-abc-cd__field" id="citekit-abc-cite-published-field"<?php echo $no_date ? ' hidden' : ''; ?>>
			<label for="citekit-abc-cite-published"><?php esc_html_e( 'Published', 'author-box-citation' ); ?></label>
			<input type="text" id="citekit-abc-cite-published" name="citekit_abc_cite[published]" class="widefat" value="<?php echo esc_attr( $field( 'published' ) ); ?>" placeholder="YYYY-MM-DD">
			<span class="ck-abc-cd__help"><?php esc_html_e( 'YYYY-MM-DD, or a year on its own. Empty uses the publication date.', 'author-box-citation' ); ?></span>
		</div>

		<div class="ck-abc-cd__field">
			<label for="citekit-abc-cite-site"><?php esc_html_e( 'Site name', 'author-box-citation' ); ?></label>
			<input type="text" id="citekit-abc-cite-site" name="citekit_abc_cite[site]" class="widefat" value="<?php echo esc_attr( $field( 'site' ) ); ?>" placeholder="<?php echo esc_attr( $site ); ?>">
		</div>

		<div class="ck-abc-cd__preview" id="citekit-abc-cite-preview" aria-live="polite" hidden>
			<span class="ck-abc-cd__preview-label"></span>
			<p></p>
		</div>
		<?php
	}

	public static function save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! self::supports( $post_id ) ) {
			return;
		}

		$input = isset( $_POST['citekit_abc_cite'] ) && is_array( $_POST['citekit_abc_cite'] )
			? wp_unslash( $_POST['citekit_abc_cite'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per field below.
			: array();

		foreach ( array_keys( self::fields() ) as $field ) {
			$key = self::META_PREFIX . $field;

			if ( 'no_date' === $field ) {
				$value = empty( $input['no_date'] ) ? '0' : '1';

				$default = (string) ( self::type_defaults( $post->post_type )['no_date'] ?? '0' );
				if ( $value === $default ) {
					delete_post_meta( $post_id, $key );
					continue;
				}
				update_post_meta( $post_id, $key, $value );
				continue;
			}

			$value = self::sanitize_field( isset( $input[ $field ] ) ? $input[ $field ] : '', $key );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}
}
