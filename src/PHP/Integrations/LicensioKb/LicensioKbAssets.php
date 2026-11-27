<?php
/**
 * Scripts for the Licensio Knowledge Base apps.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Admin\DrawerAssets;
use StatuteSeo\Optimize\BulkBannerData;
use StatuteSeo\Utils\AssetVersion;
use StatuteSeo\Utils\PostTypeLabels;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the SEO drawer and the Licensio KB extension script in the KB apps.
 *
 * Licensio Knowledge Base fires licensio_kb_enqueue_app_extensions on its
 * Articles, Categories and Tags app screens. The script registers the Statute
 * SEO handlers on the KB extension registry, and the drawer it opens is the
 * one the core list screens load.
 *
 * KB runs extension scripts as classic scripts that depend on its registry
 * script and register their handlers straight away, before its app modules
 * render, so the extension script is built as an IIFE and loads without a
 * module type, defer or async.
 *
 * On the Articles app the script also shows the bulk progress banner, so it
 * gets the banner data the Posts list gets ({@see BulkBannerData}).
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
     * Script handle of the KB extension registry the script registers on.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REGISTRY_HANDLE = 'licensio-kb-extensions';

    /**
     * Global the bulk progress banner data is localised as.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BULK_OBJECT = 'statuteSeoKbBulk';

    /**
     * Global the article post type's singular and plural labels are localised as.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LABELS_OBJECT = 'statuteSeoKbArticleLabels';

    /**
     * Built script, relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SCRIPT = 'assets/dist/js/licensio-kb.min.js';

    /**
     * Loader of the universal SEO drawer.
     *
     * @since 1.0.0
     *
     * @var DrawerAssets
     */
    private $drawer;

    /**
     * Create the loader.
     *
     * @since 1.0.0
     *
     * @param DrawerAssets $drawer Loader of the universal SEO drawer.
     */
    public function __construct( DrawerAssets $drawer ) {
        $this->drawer = $drawer;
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
    }

    /**
     * Enqueue the SEO drawer and the extension script on a KB app screen.
     *
     * Nothing loads unless the integration is active, so KB screens stay free
     * of Statute SEO assets when KB articles are not tracked. The Articles app
     * also gets the bulk progress banner data and the article labels its bulk
     * action notices name the articles by.
     *
     * @since 1.0.0
     *
     * @param string $screen KB app screen: `articles`, `categories` or `tags`.
     *
     * @return void
     */
    public function enqueue( string $screen ): void {
        if ( ! LicensioKbIntegration::is_active() || ! file_exists( STATUTE_SEO_DIR . '/' . self::SCRIPT ) ) {
            return;
        }

        $this->drawer->enqueue();

        wp_enqueue_script( self::HANDLE, STATUTE_SEO_URL . self::SCRIPT, array( self::REGISTRY_HANDLE, 'wp-i18n' ), AssetVersion::of( self::SCRIPT ), true );
        wp_set_script_translations( self::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );

        if ( 'articles' === $screen ) {
            wp_localize_script( self::HANDLE, self::BULK_OBJECT, BulkBannerData::for_current_user() );
            wp_localize_script(
                self::HANDLE,
                self::LABELS_OBJECT,
                array(
                    'singular' => PostTypeLabels::singular( LicensioKbIntegration::POST_TYPE ),
                    'plural'   => PostTypeLabels::plural( LicensioKbIntegration::POST_TYPE ),
                )
            );
        }
    }
}
