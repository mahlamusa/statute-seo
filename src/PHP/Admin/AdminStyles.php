<?php
/**
 * Stylesheet enqueuer for built Vite entries.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Utils\AssetVersion;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues every stylesheet a built admin entry needs.
 *
 * The list comes from the Vite build manifest, so the CSS of shared chunks
 * (the credits dialog, tool panels) loads with every entry that imports them
 * without hard-coding chunk names.
 *
 * @since 1.0.0
 */
final class AdminStyles {

    /**
     * Shared chunk CSS carrying ant-design-vue's global reset, relative to the build directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SHARED_RESET_CSS = 'css/_plugin-vue_export-helper.min.css';

    /**
     * Build directory relative to the plugin directory.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BUILD_DIR = 'assets/dist/';

    /**
     * Build manifest reader.
     *
     * @since 1.0.0
     *
     * @var ViteManifest
     */
    private $manifest;

    /**
     * Absolute plugin directory, without a trailing slash.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $dir;

    /**
     * Plugin URL, with a trailing slash.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $url;

    /**
     * Create an enqueuer for one plugin build.
     *
     * @since 1.0.0
     *
     * @param ViteManifest $manifest Build manifest reader.
     * @param string       $dir      Absolute plugin directory, without a trailing slash.
     * @param string       $url      Plugin URL, with a trailing slash.
     */
    public function __construct( ViteManifest $manifest, string $dir, string $url ) {
        $this->manifest = $manifest;
        $this->dir      = $dir;
        $this->url      = $url;
    }

    /**
     * Enqueue the stylesheets of a built entry in manifest order.
     *
     * Files that are not plain stylesheets directly inside the build's `css`
     * directory, or that do not exist, are skipped. Each file gets a handle
     * derived from its name, so a chunk shared by two entries on one screen
     * (a page app and the drawer) loads once.
     *
     * @since 1.0.0
     *
     * @param string   $entry_file Built entry script relative to the build directory, e.g. `js/ai.min.js`.
     * @param string[] $deps       Style handles every file depends on.
     * @param string[] $exclude    Stylesheets relative to the build directory that must not load with this entry.
     *
     * @return string[] Handles of the enqueued files.
     */
    public function enqueue_entry( string $entry_file, array $deps, array $exclude ): array {
        $handles = array();

        foreach ( array_diff( $this->manifest->entry_css( $entry_file ), $exclude ) as $css_file ) {
            if ( ! preg_match( '#^css/[A-Za-z0-9_.-]+\.css$#', $css_file ) ) {
                continue;
            }

            $relative = self::BUILD_DIR . $css_file;
            if ( ! file_exists( $this->dir . '/' . $relative ) ) {
                continue;
            }

            $handle = 'statute-seo-css-' . sanitize_key( basename( $css_file, '.min.css' ) );
            wp_enqueue_style( $handle, $this->url . $relative, $deps, AssetVersion::of( $relative ) );
            $handles[] = $handle;
        }

        return $handles;
    }
}
