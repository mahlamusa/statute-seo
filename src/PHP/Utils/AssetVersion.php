<?php
/**
 * Asset version helper.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `ver` query string for a built plugin asset.
 *
 * The plugin version alone never changes between builds of one release, so
 * browsers keep a stale bundle. Adding the file's modification time makes
 * every rebuild load fresh.
 *
 * @since 1.0.0
 */
final class AssetVersion {

    /**
     * Version string for a built asset.
     *
     * @since 1.0.0
     *
     * @param string $relative_path Path relative to the plugin directory, e.g. `assets/dist/js/app.min.js`.
     *
     * @return string Plugin version plus the file's modification time, or the plugin version when the file is missing.
     */
    public static function of( string $relative_path ): string {
        $path  = STATUTE_SEO_DIR . '/' . ltrim( $relative_path, '/' );
        $mtime = is_readable( $path ) ? filemtime( $path ) : false;

        return false === $mtime ? STATUTE_SEO_VERSION : STATUTE_SEO_VERSION . '.' . $mtime;
    }
}
