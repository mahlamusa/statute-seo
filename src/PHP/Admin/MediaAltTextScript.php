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
     * Built entry script, relative to the build directory, as the Vite manifest lists it.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ENTRY = 'js/media-alt-text.min.js';

    /**
     * Built script, relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SCRIPT = 'assets/dist/' . self::ENTRY;

    /**
     * Stylesheet enqueuer for built entries.
     *
     * @since 1.0.0
     *
     * @var AdminStyles
     */
    private $styles;

    /**
     * Create the Media Library script loader.
     *
     * @since 1.0.0
     *
     * @param AdminStyles $styles Stylesheet enqueuer that loads every stylesheet the entry imports.
     */
    public function __construct( AdminStyles $styles ) {
        $this->styles = $styles;
    }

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

        // The Media Library is a core screen, so ant-design-vue's global reset
        // must not load here; every other stylesheet the entry imports does,
        // including the shared Connect and credits dialog chunks.
        $this->styles->enqueue_entry( self::ENTRY, array(), array( AdminStyles::SHARED_RESET_CSS ) );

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
