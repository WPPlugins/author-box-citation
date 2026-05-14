<?php
/**
 * Asset registration and conditional enqueue.
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Assets {

	private static $used = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_front' ) );
	}

	public static function register_front() {
		wp_register_style(
			'citekit-abc-style',
			CITEKIT_ABC_PLUGIN_URL . 'assets/author-box-citation.css',
			array(),
			CITEKIT_ABC_VERSION
		);
		wp_register_script(
			'citekit-abc-script',
			CITEKIT_ABC_PLUGIN_URL . 'assets/author-box-citation.js',
			array(),
			CITEKIT_ABC_VERSION,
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
		self::$used = true;
		if ( ! wp_style_is( 'citekit-abc-style', 'enqueued' ) ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
		if ( ! wp_script_is( 'citekit-abc-script', 'enqueued' ) ) {
			wp_enqueue_script( 'citekit-abc-script' );
		}
	}
}