<?php
/**
 * Suggests CiteKit Reference Manager on the Settings screen, between the author box options
 * and Data & privacy. Shown only while Reference Manager isn't active, only to people who can
 * install or activate it, and never again once dismissed.
 */

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Companion {
	const SLUG   = 'citation-reference-manager';
	const FILE   = 'citation-reference-manager.php';
	const META   = 'citekit_abc_hide_rm_card';
	const ACTION = 'citekit_abc_dismiss_rm_card';

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax_dismiss' ) );
	}

	/** The installed plugin file of Reference Manager, or '' when it isn't installed. */
	private static function installed_file() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( basename( $file ) === self::FILE ) {
				return $file;
			}
		}
		return '';
	}

	public static function should_show() {
		if ( class_exists( 'CiteKit_Manager' ) || get_user_meta( get_current_user_id(), self::META, true ) ) {
			return false;
		}
		return '' !== self::installed_file() ? current_user_can( 'activate_plugins' ) : current_user_can( 'install_plugins' );
	}

	/** Called while the Settings screen's assets load. */
	public static function enqueue() {
		if ( ! self::should_show() ) {
			return;
		}
		add_thickbox();
		wp_register_script( 'citekit-abc-companion', '', array(), CITEKIT_ABC_VERSION, true );
		wp_enqueue_script( 'citekit-abc-companion' );
		wp_add_inline_script( 'citekit-abc-companion', '( function () {
			document.addEventListener( "click", function ( e ) {
				var b = e.target.closest( ".ck-abc-companion-x" ); if ( ! b ) return;
				var card = b.closest( ".ck-abc-companion" ); if ( card ) card.remove();
				var f = new FormData(); f.append( "action", ' . wp_json_encode( self::ACTION ) . ' ); f.append( "nonce", ' . wp_json_encode( wp_create_nonce( self::ACTION ) ) . ' );
				fetch( ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ', { method: "POST", credentials: "same-origin", body: f } );
			} );
		} )();' );
	}

	public static function ajax_dismiss() {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::META, 1 );
		wp_send_json_success();
	}

	public static function render() {
		if ( ! self::should_show() ) {
			return;
		}
		$file = self::installed_file();
		if ( '' !== $file ) {
			$url   = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
			$label = __( 'Activate Reference Manager', 'author-box-citation' );
		} else {
			$url   = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=' . self::SLUG ), 'install-plugin_' . self::SLUG );
			$label = __( 'Install Reference Manager', 'author-box-citation' );
		}
		$details = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::SLUG . '&TB_iframe=true&width=772&height=700' );
		?>
		<div class="ck-abc-companion">
			<div class="ck-abc-companion-ico" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3.5h9.5l2.5 2.5v10.5H4z"/><path d="M7 8h6M7 11h6M7 14h4"/></svg></div>
			<div>
				<h3 class="ck-abc-companion-h"><?php esc_html_e( 'Cite your sources too', 'author-box-citation' ); ?></h3>
				<p class="ck-abc-companion-p"><?php esc_html_e( 'Cite This Article lets readers cite your article. CiteKit Reference Manager adds citations, footnotes and a bibliography for the sources you cite in it, kept in one library you reuse across posts.', 'author-box-citation' ); ?></p>
				<div class="ck-abc-companion-acts">
					<a class="ck-abc-companion-btn" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<a class="ck-abc-companion-link thickbox open-plugin-details-modal" href="<?php echo esc_url( $details ); ?>"><?php esc_html_e( 'See what it does', 'author-box-citation' ); ?></a>
				</div>
			</div>
			<button type="button" class="ck-abc-companion-x" aria-label="<?php esc_attr_e( 'Dismiss', 'author-box-citation' ); ?>"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg></button>
		</div>
		<?php
	}
}
