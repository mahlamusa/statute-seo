<?php
/**
 * Content AI on the WooCommerce product screen.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\ViteManifest;
use StatuteSeo\Utils\AssetVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the Content AI buttons (Write, Improve, Shorten) above the product
 * description and short description editors.
 *
 * Only on the product edit screen, with WooCommerce active and a user who
 * may write with AI. The script depends on the SEO drawer, which loads on
 * the same screen and carries the REST address, nonce and cloud context the
 * buttons use, so the Connect and credits dialogs are the drawer's.
 *
 * @since 1.0.0
 */
class ProductEditorAssets {

    /**
     * Script handle.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HANDLE = 'statute-seo-writing-product';

    /**
     * Built entry script, relative to the build directory, as the Vite manifest lists it.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ENTRY = 'js/writing-product.min.js';

    /**
     * Enqueue the buttons on the product edit screen.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook.
     *
     * @return void
     */
    public function enqueue( string $hook ): void {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! class_exists( 'WooCommerce' ) ) {
            return;
        }
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || 'product' !== $screen->post_type ) {
            return;
        }
        if ( ! current_user_can( 'statute_seo_optimizer' ) && ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $script = 'assets/dist/' . self::ENTRY;
        if ( ! file_exists( STATUTE_SEO_DIR . '/' . $script ) ) {
            return;
        }

        // A core screen: ant-design-vue's global reset must not load here.
        ( new AdminStyles( new ViteManifest( STATUTE_SEO_DIR . '/assets/dist/manifest.json' ), STATUTE_SEO_DIR, STATUTE_SEO_URL ) )
            ->enqueue_entry( self::ENTRY, array(), array( AdminStyles::SHARED_RESET_CSS ) );

        wp_enqueue_script( self::HANDLE, STATUTE_SEO_URL . $script, array( 'wp-i18n', 'statute-seo-drawer' ), AssetVersion::of( $script ), true );
        wp_set_script_translations( self::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );
        add_filter( 'script_loader_tag', array( $this, 'module_type' ), 10, 2 );
    }

    /**
     * Load the script as an ES module, since its build imports shared chunks.
     *
     * @since 1.0.0
     *
     * @param string $tag    Script tag.
     * @param string $handle Script handle.
     *
     * @return string Script tag.
     */
    public function module_type( string $tag, string $handle ): string {
        if ( self::HANDLE !== $handle || false !== strpos( $tag, 'type="module"' ) ) {
            return $tag;
        }

        return str_replace( '<script ', '<script type="module" ', $tag );
    }
}
