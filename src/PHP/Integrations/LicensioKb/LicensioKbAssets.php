<?php
/**
 * Scripts for the Licensio Knowledge Base apps.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\DrawerAssets;
use StatuteSeo\Utils\AssetVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the SEO drawer and the Licensio KB extension script in the KB apps.
 *
 * Licensio Knowledge Base fires licensio_kb_enqueue_app_extensions on its
 * Articles, Categories and Tags app screens. The script registers the Statute
 * SEO handlers on the KB extension registry, and the drawer it opens is the
 * one the core list screens load.
 *
 * @since 1.0.0
 */
final class LicensioKbAssets {

    /**
     * Script handle of the extension script.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HANDLE = 'statute-seo-licensio-kb';

    /**
     * Built entry, relative to the build directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ENTRY = 'js/licensio-kb.min.js';

    /**
     * Built entry, relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SCRIPT = 'assets/dist/' . self::ENTRY;

    /**
     * Loader of the universal SEO drawer.
     *
     * @since 1.0.0
     *
     * @var DrawerAssets
     */
    private $drawer;

    /**
     * Stylesheet enqueuer for built entries.
     *
     * @since 1.0.0
     *
     * @var AdminStyles
     */
    private $styles;

    /**
     * Create the loader.
     *
     * @since 1.0.0
     *
     * @param DrawerAssets $drawer Loader of the universal SEO drawer.
     * @param AdminStyles  $styles Stylesheet enqueuer for built entries.
     */
    public function __construct( DrawerAssets $drawer, AdminStyles $styles ) {
        $this->drawer = $drawer;
        $this->styles = $styles;
    }

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'licensio_kb_enqueue_app_extensions', array( $this, 'enqueue' ) );
        add_filter( 'script_loader_tag', array( $this, 'module_type' ), 10, 2 );
    }

    /**
     * Enqueue the SEO drawer and the extension script on a KB app screen.
     *
     * Nothing loads unless the integration is active, so KB screens stay free
     * of Statute SEO assets when KB articles are not tracked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function enqueue(): void {
        if ( ! LicensioKbIntegration::is_active() || ! file_exists( STATUTE_SEO_DIR . '/' . self::SCRIPT ) ) {
            return;
        }

        $this->drawer->enqueue();

        $this->styles->enqueue_entry( self::ENTRY, array(), array( AdminStyles::SHARED_RESET_CSS ) );

        wp_enqueue_script( self::HANDLE, STATUTE_SEO_URL . self::SCRIPT, array( 'wp-i18n' ), AssetVersion::of( self::SCRIPT ), true );
        wp_set_script_translations( self::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );
    }

    /**
     * Load the extension script as a module, so its imports work.
     *
     * @since 1.0.0
     *
     * @param string $tag    Script tag.
     * @param string $handle Script handle.
     *
     * @return string Script tag, with type="module" for the extension script.
     */
    public function module_type( string $tag, string $handle ): string {
        if ( self::HANDLE !== $handle || false !== strpos( $tag, 'type="module"' ) ) {
            return $tag;
        }

        return str_replace( '<script ', '<script type="module" ', $tag );
    }
}
