<?php
/**
 * Translation file lookup for the built admin scripts.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Points WordPress at one translation JSON file for every built plugin script.
 *
 * WordPress looks up script translations by the md5 of the script path, but
 * each built entry bundles many source files and loads hashed shared chunks
 * that have no script handle. All of them read strings from the one global
 * `wp.i18n` store, so `npm run i18n:json` writes every JS and Vue string into
 * a single file named after BUNDLE, and this filter makes every built script
 * of the plugin load that file.
 *
 * @since 1.0.0
 */
final class ScriptTranslationPath {

    /**
     * Relative path the translation JSON is named after. bin/i18n.mjs uses the same value.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BUNDLE = 'assets/dist/js/statute-seo.js';

    /**
     * Built scripts directory relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BUILD_JS_DIR = 'assets/dist/js/';

    /**
     * Plugin URL, with a trailing slash.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $url;

    /**
     * Create the filter for one plugin install.
     *
     * @since 1.0.0
     *
     * @param string $url Plugin URL, with a trailing slash.
     */
    public function __construct( string $url ) {
        $this->url = $url;
    }

    /**
     * Register the relative path filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'load_script_textdomain_relative_path', array( $this, 'relative_path' ), 10, 2 );
    }

    /**
     * Map a built plugin script to the shared translation bundle.
     *
     * @since 1.0.0
     *
     * @param string|false $relative Relative path WordPress derived for the script, or false.
     * @param string       $src      Full source URL of the script.
     *
     * @return string|false The bundle path for built plugin scripts, otherwise the unchanged relative path.
     */
    public function relative_path( $relative, $src ) {
        if ( 0 === strpos( (string) $src, $this->url . self::BUILD_JS_DIR ) ) {
            return self::BUNDLE;
        }

        return $relative;
    }
}
