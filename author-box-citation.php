<?php
/**
 * Plugin Name:       Author Box with Citation (Cite This Article)
 * Plugin URI:        https://wordpress.org/plugins/author-box-citation/
 * Description:       Adds a refined, monochrome author box with a built-in "Cite this article" toggle. Configurable layout (horizontal/vertical), avatar shape (round/square), and avatar size. Ships with a shortcode and a Gutenberg block that render identical markup.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            writerspress
 * Author URI:        https://citekit.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       author-box-citation
 *
 * @package AuthorBoxCitation
 */

defined( 'ABSPATH' ) || exit;

define( 'CITEKIT_ABC_VERSION',     '1.1.0' );
define( 'CITEKIT_ABC_PLUGIN_FILE', __FILE__ );
define( 'CITEKIT_ABC_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'CITEKIT_ABC_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation.php';
require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-renderer.php';
require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-shortcode.php';
require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-block.php';
require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-assets.php';

/**
 * Boot the plugin.
 */
function citekit_abc_bootstrap() {
	CITEKIT_ABC_Assets::init();
	CITEKIT_ABC_Shortcode::init();
	CITEKIT_ABC_Block::init();
}
add_action( 'plugins_loaded', 'citekit_abc_bootstrap' );
