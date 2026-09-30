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

	public static function mark_used() {
		if ( ! wp_style_is( 'citekit-abc-style', 'enqueued' ) ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
		if ( ! wp_script_is( 'citekit-abc-script', 'enqueued' ) ) {
			wp_enqueue_script( 'citekit-abc-script' );
		}
	}
}
