<?php
/**
 * Asset registration and conditional enqueue.
 *
 * Styles/scripts are registered on `init` so they are available both for the
 * front-end (where mark_used() enqueues them) and for the block editor
 * (where block.json references the `citekit-abc-style` handle).
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Assets {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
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

	/**
	 * Called by the renderer whenever a box is actually rendered, so the
	 * front-end assets are only enqueued when needed.
	 */
	public static function mark_used() {
		if ( ! wp_style_is( 'citekit-abc-style', 'enqueued' ) ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
		if ( ! wp_script_is( 'citekit-abc-script', 'enqueued' ) ) {
			wp_enqueue_script( 'citekit-abc-script' );
		}
	}
}
