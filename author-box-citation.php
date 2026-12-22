<?php

/**
 * Plugin Name: Cite This Article – Author Box & Citation Pro
 * Plugin URI:        https://citekit.com/
 * Description:       Allow readers to cite your article from your author box.
 * Version:           2.3.8
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            writerspress
 * Author URI:        https://citekit.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       author-box-citation
 *
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'abc_fs' ) ) {
    abc_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'abc_fs' ) ) {
        function abc_fs() {
            global $abc_fs;
            if ( !isset( $abc_fs ) ) {
                require_once dirname( __FILE__ ) . '/vendor/freemius/start.php';
                $abc_fs = fs_dynamic_init( array(
                    'id'               => '37029',
                    'slug'             => 'author-box-citation',
                    'premium_slug'     => 'cite-this-article-author-box-premium',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_6b491611549deca86e1410e0b9778',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Pro',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'has_affiliation'  => 'all',
                    'menu'             => array(
                        'first-path'  => 'admin.php?page=cite-this-article-getting-started',
                        'contact'     => false,
                        'support'     => false,
                        'affiliation' => true,
                        'pricing'     => false,
                        'slug'        => 'cite-this-article-getting-started',
                    ),
                    'is_live'          => true,
                ) );
            }
            return $abc_fs;
        }

        add_filter( 'fs_show_affiliate_program_notice_author-box-citation', '__return_false' );
        add_filter( 'fs_show_trial_author-box-citation', '__return_false' );
        add_filter( 'fs_show_customizer_upsell_author-box-citation', '__return_false' );
        add_filter( 'fs_show_deactivation_feedback_form_author-box-citation', '__return_false' );
        abc_fs();
        do_action( 'abc_fs_loaded' );
        require_once __DIR__ . '/includes/ck-affiliate-program.php';
        abc_fs()->add_action( 'after_uninstall', 'citekit_abc_uninstall_cleanup' );
    }
    if ( !function_exists( 'citekit_abc_uninstall_cleanup' ) ) {
        /**
         * Removes the plugin's settings, templates and citation details when the
         * site owner chose "Delete all plugin data when the plugin is uninstalled".
         */
        function citekit_abc_uninstall_cleanup() {
            global $wpdb;
            delete_metadata(
                'user',
                0,
                'citekit_abc_hide_rm_card',
                '',
                true
            );
            $settings = get_option( 'citekit_abc_settings', array() );
            if ( !is_array( $settings ) || empty( $settings['delete_on_uninstall'] ) ) {
                return;
            }
            delete_metadata(
                'user',
                0,
                '_citekit_abc_social_links',
                '',
                true
            );
            delete_option( 'citekit_abc_settings' );
            delete_option( 'citekit_abc_citation_templates' );
            delete_option( 'citekit_abc_citation_template_history' );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_citekit_abc_cite_' ) . '%' ) );
            wp_cache_flush();
        }

    }
    define( 'CITEKIT_ABC_VERSION', '2.3.8' );
    define( 'CITEKIT_ABC_PLUGIN_FILE', __FILE__ );
    define( 'CITEKIT_ABC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
    define( 'CITEKIT_ABC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-authors.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-social.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-styles.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation-templates.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-attribution.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-renderer.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-shortcode.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation-shortcode.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-block.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-assets.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-exports.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation-metadata.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-citation-details.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-schema.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-author-archive.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-admin.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-getting-started.php';
    require_once CITEKIT_ABC_PLUGIN_DIR . 'includes/class-ck-abc-companion.php';
    function citekit_abc_premium_bootstrap() {
        CITEKIT_ABC_Assets::init();
        CITEKIT_ABC_Social::init();
        CITEKIT_ABC_Shortcode::init();
        CITEKIT_ABC_Citation_Shortcode::init();
        CITEKIT_ABC_Block::init();
        CITEKIT_ABC_Exports::init();
        CITEKIT_ABC_Citation_Metadata::init();
        CITEKIT_ABC_Citation_Details::init();
        CITEKIT_ABC_Schema::init();
        CITEKIT_ABC_Author_Archive::init();
        if ( class_exists( 'CITEKIT_ABC_Placement' ) ) {
            CITEKIT_ABC_Placement::init();
        }
        if ( class_exists( 'CITEKIT_ABC_Template_Builder' ) ) {
            CITEKIT_ABC_Template_Builder::init();
        }
        CITEKIT_ABC_Admin::init();
        CITEKIT_ABC_Companion::init();
    }

    add_action( 'plugins_loaded', 'citekit_abc_premium_bootstrap' );
}