<?php
/**
 * Filesystem path of the site root.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the folder that holds the files served at the home URL.
 *
 * Files such as robots.txt and llms.txt shadow the virtual ones only when
 * they sit in the folder the home URL points at. That folder differs from
 * ABSPATH when WordPress is installed in a subdirectory of the site root.
 *
 * @since 1.0.0
 */
class SiteRoot {

    /**
     * Absolute path of the site root, with a trailing slash.
     *
     * Uses get_home_path(), loading wp-admin/includes/file.php when the
     * request is not an admin page. Core finds the root in the path of the
     * running script, which only works in wp-admin: on a front-end, REST or
     * WP-CLI request in a subdirectory install that script is the root
     * index.php or the WP-CLI binary, and core returns the filesystem root.
     * When the answer does not lead to ABSPATH through the WordPress folder,
     * the root is taken as ABSPATH without that folder.
     *
     * @since 1.0.0
     *
     * @return string Site root path with forward slashes and a trailing slash.
     */
    public static function path(): string {
        if ( ! function_exists( 'get_home_path' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        $home_path = get_home_path();
        $wp_path   = wp_normalize_path( ABSPATH );
        $wp_folder = self::wp_folder();

        if ( '' === $wp_folder || $home_path . $wp_folder === $wp_path ) {
            return $home_path;
        }

        if ( str_ends_with( $wp_path, '/' . $wp_folder ) ) {
            return substr( $wp_path, 0, -strlen( $wp_folder ) );
        }

        return $home_path;
    }

    /**
     * Folder of the WordPress files below the site root, from the two site addresses.
     *
     * @since 1.0.0
     *
     * @return string Relative folder with a trailing slash (`wp/`), or an empty string when WordPress sits at the site root.
     */
    private static function wp_folder(): string {
        $home    = untrailingslashit( set_url_scheme( (string) get_option( 'home' ), 'http' ) );
        $siteurl = untrailingslashit( set_url_scheme( (string) get_option( 'siteurl' ), 'http' ) );

        if ( '' === $home || 0 === strcasecmp( $home, $siteurl ) || 0 !== stripos( $siteurl, $home . '/' ) ) {
            return '';
        }

        return trailingslashit( trim( substr( $siteurl, strlen( $home ) ), '/' ) );
    }
}
