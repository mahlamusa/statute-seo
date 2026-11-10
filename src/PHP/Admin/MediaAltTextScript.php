<?php
/**
 * Media Library script for the AI alt text bulk action.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Utils\AssetVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the small Vue app that confirms the AI alt text bulk action on the
 * Media Library and hosts its Connect and credits dialogs.
 *
 * The SEO drawer does not load on the Media Library, so this app mounts the
 * dialogs itself and gets the cloud context in its own `statuteSeoConfig`.
 *
 * @since 1.0.0
 */
class MediaAltTextScript {

    /**
     * Script handle.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HANDLE = 'statute-seo-media-alt-text';

    /**
     * Built script, relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SCRIPT = 'assets/dist/js/media-alt-text.min.js';

    /**
     * Built styles, relative to the plugin directory.
     *
     * The app's own styles, plus the chunk Vite splits out for the Connect
     * and credits dialogs because other apps share them. Vite names that
     * chunk after one of its modules, so the name changes when the shared
     * modules do; check it after a build.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const STYLES = array( 'assets/dist/css/media-alt-text.min.css', 'assets/dist/css/handleCloudError.min.css' );

    /**
     * Register the enqueue and the module script tag.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
        add_filter( 'script_loader_tag', array( $this, 'module_type' ), 10, 2 );
    }

    /**
     * Enqueue the app on the Media Library.
     *
     * @since 1.0.0
     *
     * @param string $hook Current admin screen hook.
     *
     * @return void
     */
    public function enqueue( string $hook ): void {
        if ( 'upload.php' !== $hook || ! current_user_can( 'upload_files' ) || ! file_exists( STATUTE_SEO_DIR . '/' . self::SCRIPT ) ) {
            return;
        }

        foreach ( self::STYLES as $index => $style ) {
            if ( file_exists( STATUTE_SEO_DIR . '/' . $style ) ) {
                wp_enqueue_style( self::HANDLE . '-' . $index, STATUTE_SEO_URL . $style, array(), AssetVersion::of( $style ) );
            }
        }

        wp_enqueue_script( self::HANDLE, STATUTE_SEO_URL . self::SCRIPT, array( 'wp-i18n' ), AssetVersion::of( self::SCRIPT ), true );
        wp_set_script_translations( self::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );
        wp_localize_script(
            self::HANDLE,
            'statuteSeoConfig',
            array(
                'restUrl'  => rest_url( 'statute-seo/v1/' ),
                'nonce'    => wp_create_nonce( 'wp_rest' ),
                'adminUrl' => admin_url(),
                'cloud'    => CloudScriptData::get(),
            )
        );
    }

    /**
     * Load the app as an ES module, since its build imports shared chunks.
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
