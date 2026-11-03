<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Assets {
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function version( $rel ) {
		$path = CITEKIT_ABC_PLUGIN_DIR . ltrim( $rel, '/' );
		$time = file_exists( $path ) ? filemtime( $path ) : false;
		return $time ? (string) $time : CITEKIT_ABC_VERSION;
	}

	public static function register() {
		wp_register_style(
			'citekit-abc-style',
			CITEKIT_ABC_PLUGIN_URL . 'assets/author-box-citation.css',
			array(),
			self::version( 'assets/author-box-citation.css' )
		);

		if ( 'caps' === self::label_style() ) {
			wp_add_inline_style( 'citekit-abc-style', self::caps_css() );
		}

		wp_register_script(
			'citekit-abc-script',
			CITEKIT_ABC_PLUGIN_URL . 'assets/author-box-citation.js',
			array(),
			self::version( 'assets/author-box-citation.js' ),
			true
		);

		wp_localize_script(
			'citekit-abc-script',
			'CITEKIT_ABC_I18N',
			array(
				'copied'     => __( 'Copied', 'author-box-citation' ),
				'copy'       => __( 'Copy', 'author-box-citation' ),
				'copyFailed' => __( 'Press Ctrl+C to copy', 'author-box-citation' ),
			)
		);
	}

	/**
	 * "normal" (Cite this article) or "caps" (CITE THIS ARTICLE, letter-spaced).
	 */
	public static function label_style() {
		$options = get_option( 'citekit_abc_settings', array() );
		$style   = is_array( $options ) && isset( $options['label_style'] ) ? (string) $options['label_style'] : 'normal';
		return 'caps' === $style ? 'caps' : 'normal';
	}

	/**
	 * The letter-spaced capitals look that labels had before 2.3.6.
	 */
	public static function caps_css() {
		return '.ck-abc__eyebrow,.ck-abc__cite-toggle{font-family:var(--ck-mono);font-size:10.5px;font-weight:500;letter-spacing:.2em;text-transform:uppercase;line-height:1}'
			. '.ck-abc__eyebrow{color:var(--ck-muted)}'
			. '.ck-abc__cite-heading{font-family:var(--ck-mono);font-size:11px;font-weight:500;letter-spacing:.16em;text-transform:uppercase}'
			. '.ck-abc__styles-label,.ck-abc__panel-label{font-family:var(--ck-mono);font-size:10px;font-weight:500;letter-spacing:.2em;text-transform:uppercase;color:var(--ck-muted)}'
			. '.ck-abc button.ck-abc__style-btn{font-family:var(--ck-mono);font-size:10.5px;font-weight:400;letter-spacing:.12em;text-transform:uppercase;padding:.35rem .6rem}'
			. '.ck-abc__copy{font-family:var(--ck-mono);font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--ck-muted)}'
			. '.ck-abc__exports-label{font-family:var(--ck-mono);font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--ck-muted)}'
			. '.ck-abc__cite-toggle--inline{font-family:var(--ck-sans);font-size:14.5px;letter-spacing:0;text-transform:none}';
	}

	public static function mark_used() {
		if ( ! wp_style_is( 'citekit-abc-style', 'enqueued' ) ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
		if ( ! wp_script_is( 'citekit-abc-script', 'enqueued' ) ) {
			wp_enqueue_script( 'citekit-abc-script' );
		}
	}
}
