<?php

defined( 'ABSPATH' ) || exit;

/** Public author identity links; no remote requests or third-party scripts. */
class CITEKIT_ABC_Social {
	const META = '_citekit_abc_social_links';

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_profile' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_profile' ) );
	}

	public static function platforms() {
		return array( 'website' => __( 'Website', 'author-box-citation' ), 'linkedin' => 'LinkedIn', 'github' => 'GitHub', 'orcid' => 'ORCID', 'google-scholar' => 'Google Scholar', 'researchgate' => 'ResearchGate', 'academia' => 'Academia.edu', 'bluesky' => 'Bluesky', 'mastodon' => 'Mastodon', 'x' => 'X', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube' );
	}

	public static function defaults() {
		return array( 'social_show' => 1, 'social_display' => 'icons', 'social_size' => 'md', 'social_color' => 'inherit', 'social_custom_color' => '#333333' );
	}

	public static function sanitize( array $input, array $post_types = array() ) {
		$d = self::defaults();
		$out = array( 'social_show' => empty( $input['social_show'] ) ? 0 : 1 );
		foreach ( array( 'social_display' => array( 'icons', 'labels', 'text' ), 'social_size' => array( 'sm', 'md', 'lg' ), 'social_color' => array( 'inherit', 'brand', 'custom' ) ) as $key => $allowed ) {
			$out[ $key ] = in_array( $input[ $key ] ?? '', $allowed, true ) ? $input[ $key ] : $d[ $key ];
		}
		$out['social_custom_color'] = is_string( $input['social_custom_color'] ?? null ) ? ( sanitize_hex_color( $input['social_custom_color'] ) ?: $d['social_custom_color'] ) : $d['social_custom_color'];
		return $out;
	}

	public static function settings( array $overrides = array() ) {
		$raw = wp_parse_args( get_option( 'citekit_abc_settings', array() ), self::defaults() );
		foreach ( self::defaults() as $key => $unused ) {
			if ( isset( $overrides[ $key ] ) && '' !== $overrides[ $key ] ) {
				$raw[ $key ] = 'social_show' === $key ? ! in_array( $overrides[ $key ], array( false, 0, '0', 'false', 'no', 'off' ), true ) : $overrides[ $key ];
			}
		}
		return self::sanitize( $raw );
	}

	/** Accept only absolute HTTP(S) URLs, not handles, relative links or script schemes. */
	public static function url( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '#^https?://#i', trim( $value ) ) ) { return ''; }
		$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
	}

	/** Input is a map or newline/pipe-separated platform=URL entries. Custom labels use custom:Label. */
	public static function normalize( $raw ) {
		if ( is_string( $raw ) ) {
			$map = array();
			foreach ( preg_split( '/[\r\n|]+/', $raw ) as $line ) {
				$pair = explode( '=', $line, 2 );
				if ( 2 === count( $pair ) ) { $map[ trim( $pair[0] ) ] = trim( $pair[1] ); }
			}
			$raw = $map;
		}
		if ( ! is_array( $raw ) ) { return array(); }
		$known = self::platforms();
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( ! is_string( $key ) ) { continue; }
			$key = trim( $key );
			if ( 0 === stripos( $key, 'custom:' ) ) {
				$label = sanitize_text_field( substr( $key, 7 ) );
				if ( '' === $label ) { continue; }
				$key = 'custom:' . substr( $label, 0, 100 );
			} else {
				$key = sanitize_key( $key );
				if ( 'twitter' === $key ) { $key = 'x'; }
				if ( ! isset( $known[ $key ] ) ) { continue; }
			}
			$url = self::url( $value );
			if ( $url && ! in_array( $url, $out, true ) ) { $out[ $key ] = $url; }
			if ( count( $out ) >= 30 ) { break; }
		}
		return $out;
	}

	public static function for_author( array $author ) {
		$links = array();
		$source = $author['source'] ?? '';
		$guest = 'co-authors-plus' === $source && isset( $author['coauthor_object']->type ) && 'guest-author' === $author['coauthor_object']->type;
		if ( ! $guest && in_array( $source, array( 'wordpress', 'co-authors-plus' ), true ) && ! empty( $author['user_id'] ) ) {
			$links = get_user_meta( (int) $author['user_id'], self::META, true );
		}
		if ( isset( $author['social_links'] ) ) { $links = $author['social_links']; }
		return self::normalize( apply_filters( 'citekit_abc_author_social_links', self::normalize( $links ), $author ) );
	}

	public static function resolve( array $author, array $overrides, $single = '' ) {
		$name = $author['display_name'] ?? '';
		$raw = isset( $overrides[ $name ] ) ? $overrides[ $name ] : $single;
		if ( ! is_string( $raw ) && ! is_array( $raw ) ) { $raw = ''; }
		if ( 'none' === $raw ) { return array(); }
		return '' !== $raw ? self::normalize( $raw ) : self::for_author( $author );
	}

	public static function profile_fields( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) { return; }
		$links = self::normalize( get_user_meta( $user->ID, self::META, true ) );
		wp_nonce_field( 'citekit_abc_social_profile_' . $user->ID, 'citekit_abc_social_nonce' );
		?>
		<h2><?php esc_html_e( 'Cite This Article — Social links', 'author-box-citation' ); ?></h2>
		<p><?php esc_html_e( 'Optional public profile URLs displayed in your author box and author archive. Leave unused fields empty.', 'author-box-citation' ); ?></p>
		<table class="form-table" role="presentation">
		<?php foreach ( self::platforms() as $key => $label ) : ?>
		<tr><th><label for="ck-abc-social-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input type="url" class="regular-text" id="ck-abc-social-<?php echo esc_attr( $key ); ?>" name="citekit_abc_social[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $links[ $key ] ?? '' ); ?>" placeholder="https://" /></td></tr>
		<?php endforeach; ?>
		<tr><th><label for="ck-abc-social-custom"><?php esc_html_e( 'Custom links', 'author-box-citation' ); ?></label></th><td><textarea class="large-text" rows="4" id="ck-abc-social-custom" name="citekit_abc_social_custom"><?php foreach ( $links as $key => $url ) { if ( 0 === strpos( $key, 'custom:' ) ) { echo esc_textarea( $key . '=' . $url . "\n" ); } } ?></textarea><p class="description"><?php esc_html_e( 'One per line: custom:Portfolio=https://example.com', 'author-box-citation' ); ?></p></td></tr>
		</table>
		<?php
	}

	public static function save_profile( $id ) {
		if ( ! current_user_can( 'edit_user', $id ) || ! isset( $_POST['citekit_abc_social_nonce'] ) || ! is_string( $_POST['citekit_abc_social_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['citekit_abc_social_nonce'] ) ), 'citekit_abc_social_profile_' . $id ) ) { return; }
		$raw = isset( $_POST['citekit_abc_social'] ) && is_array( $_POST['citekit_abc_social'] ) ? wp_unslash( $_POST['citekit_abc_social'] ) : array();
		$custom = isset( $_POST['citekit_abc_social_custom'] ) && is_string( $_POST['citekit_abc_social_custom'] ) ? self::normalize( wp_unslash( $_POST['citekit_abc_social_custom'] ) ) : array();
		foreach ( $custom as $key => $url ) { if ( 0 === strpos( $key, 'custom:' ) ) { $raw[ $key ] = $url; } }
		$links = self::normalize( $raw );
		if ( $links ) { update_user_meta( $id, self::META, $links ); } else { delete_user_meta( $id, self::META ); }
	}

	public static function render_settings( array $options, array $post_types = array() ) {
		?>
		<h2><?php esc_html_e( 'Author social links', 'author-box-citation' ); ?></h2>
		<table class="form-table" role="presentation">
		<tr><th scope="row"><?php esc_html_e( 'Visibility', 'author-box-citation' ); ?></th><td><label><input type="checkbox" name="citekit_abc_settings[social_show]" value="1" <?php checked( ! empty( $options['social_show'] ) ); ?> /> <?php esc_html_e( 'Show author social links when available', 'author-box-citation' ); ?></label><p class="description"><?php esc_html_e( 'Authors add public links under Users → Profile. Blocks and shortcodes can override them.', 'author-box-citation' ); ?></p></td></tr>
		<?php foreach ( array( 'social_display' => array( __( 'Display', 'author-box-citation' ), array( 'icons' => __( 'Icons only', 'author-box-citation' ), 'labels' => __( 'Icons and labels', 'author-box-citation' ), 'text' => __( 'Text only', 'author-box-citation' ) ) ), 'social_size' => array( __( 'Size', 'author-box-citation' ), array( 'sm' => __( 'Small', 'author-box-citation' ), 'md' => __( 'Medium', 'author-box-citation' ), 'lg' => __( 'Large', 'author-box-citation' ) ) ), 'social_color' => array( __( 'Color', 'author-box-citation' ), array( 'inherit' => __( 'Inherit (monochrome)', 'author-box-citation' ), 'brand' => __( 'Platform colors', 'author-box-citation' ), 'custom' => __( 'Custom', 'author-box-citation' ) ) ) ) as $key => $field ) : ?>
		<tr><th scope="row"><label for="ck-abc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th><td><select id="ck-abc-<?php echo esc_attr( $key ); ?>" name="citekit_abc_settings[<?php echo esc_attr( $key ); ?>]">
		<?php foreach ( $field[1] as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $options[ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
		<?php endforeach; ?>
		<tr><th scope="row"><label for="ck-abc-social-color"><?php esc_html_e( 'Custom color', 'author-box-citation' ); ?></label></th><td><input type="color" id="ck-abc-social-color" name="citekit_abc_settings[social_custom_color]" value="<?php echo esc_attr( $options['social_custom_color'] ); ?>" /></td></tr>
		</table>
		<?php
	}

	public static function icon( $key ) {
		// Self-contained SVGs. Lettermarks are intentionally simplified, not official logos.
		$paths = array(
			'website' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5 5 13 0 18M12 3c-5 5-5 13 0 18"/>',
			'github' => '<path d="M8 20c-4 1-4-2-6-2m14 4v-4a3 3 0 0 0-1-2c4-.5 6-2 6-6a5 5 0 0 0-1-3c.3-1 .2-2 0-3-2 0-3 1-4 1a14 14 0 0 0-8 0C7 5 6 4 4 4c-.2 1-.3 2 0 3a5 5 0 0 0-1 3c0 4 2 5.5 6 6a3 3 0 0 0-1 2v4"/>',
			'google-scholar' => '<path d="m2 9 10-5 10 5-10 5L2 9Zm4 2v5c4 3 8 3 12 0v-5m4-2v7"/>',
			'x' => '<path d="M4 3h4l12 18h-4L4 3Zm16 0L4 21"/>',
			'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01" stroke-width="3"/>',
			'youtube' => '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="m10 9 5 3-5 3Z" fill="currentColor" stroke="none"/>',
			'bluesky' => '<path d="M12 12C9 7 4 3 3 5c-1 1 0 8 3 9 1 .5 2 .5 3 0-4 2-3 6 0 6 2 0 3-3 3-5 0 2 1 5 3 5 3 0 4-4 0-6 1 .5 2 .5 3 0 3-1 4-8 3-9-1-2-6 2-9 7Z" fill="currentColor" stroke="none"/>',
		);
		$letters = array( 'linkedin' => 'in', 'orcid' => 'iD', 'researchgate' => 'Rg', 'academia' => 'A', 'mastodon' => 'm', 'facebook' => 'f' );
		$body = $paths[ $key ] ?? ( isset( $letters[ $key ] ) ? '<text x="12" y="18" text-anchor="middle" font-family="Arial,sans-serif" font-size="16" font-weight="700" fill="currentColor" stroke="none">' . $letters[ $key ] . '</text>' : '<path d="M10 13a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-2 2M14 11a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l2-2"/>' );
		return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
	}

	public static function label( $key ) {
		return self::platforms()[ $key ] ?? substr( $key, 7 );
	}

	public static function html( array $links, array $settings, $name = '' ) {
		if ( empty( $settings['social_show'] ) || ! $links ) { return ''; }
		$label = $name ? sprintf( __( 'Social links for %s', 'author-box-citation' ), $name ) : __( 'Author social links', 'author-box-citation' );
		$style = 'custom' === $settings['social_color'] ? ' style="--ck-social-color:' . esc_attr( $settings['social_custom_color'] ) . '"' : '';
		$html = '<div class="ck-abc__social ck-abc__social--' . esc_attr( $settings['social_display'] . ' ck-abc__social--' . $settings['social_size'] . ' ck-abc__social--' . $settings['social_color'] ) . '" role="group" aria-label="' . esc_attr( $label ) . '"' . $style . '>';
		foreach ( self::normalize( $links ) as $key => $url ) {
			$text = self::label( $key );
			$html .= '<a class="ck-abc__social-link ck-abc__social-link--' . esc_attr( isset( self::platforms()[ $key ] ) ? $key : 'custom' ) . '" href="' . esc_url( $url, array( 'http', 'https' ) ) . '" rel="me" aria-label="' . esc_attr( $text ) . '" title="' . esc_attr( $text ) . '">';
			if ( 'text' !== $settings['social_display'] ) { $html .= self::icon( $key ); }
			if ( 'icons' !== $settings['social_display'] ) { $html .= '<span>' . esc_html( $text ) . '</span>'; }
			$html .= '</a>';
		}
		return $html . '</div>';
	}

	public static function editor_data() {
		$icons = array();
		foreach ( self::platforms() as $key => $unused ) { $icons[ $key ] = self::icon( $key ); }
		$icons['custom'] = self::icon( 'custom' );
		return array( 'settings' => self::settings(), 'platforms' => self::platforms(), 'icons' => $icons );
	}
}
