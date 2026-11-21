<?php
/**
 * Filtered post list URLs for the Dashboard fix links.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Services\SeoFilterQuery;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the post list URL that shows a tracked post type filtered by an SEO problem.
 *
 * Every type links to its core list with the `seo_filter` query var, on the
 * status the Dashboard counts ({@see SeoFilterQuery::STATUS}), so the list
 * shows the number the Dashboard showed. For
 * Licensio Knowledge Base articles this needs KB 1.1.0 or later: when the KB
 * content manager is on, KB redirects the core list to its Articles app and
 * maps the registered `seo_filter` query arg into the app's filter; when it
 * is off, the classic list opens filtered. KB 1.0.0 drops the filter in its
 * redirect, so there the link opens the Articles app unfiltered.
 *
 * @since 1.0.0
 */
final class ListUrls {

    /**
     * Filtered list URLs for each post type and SEO filter key.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $post_types Post type slugs.
     *
     * @return array<string, array<string, string>> URL by post type, then by filter key.
     */
    public static function for_types( array $post_types ): array {
        $urls = array();
        foreach ( $post_types as $post_type ) {
            foreach ( SeoFilterQuery::KEYS as $filter ) {
                $urls[ $post_type ][ $filter ] = self::url( $post_type, $filter );
            }
        }

        return $urls;
    }

    /**
     * The list URL that shows a post type filtered by an SEO filter key.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param string $filter    SEO filter key.
     *
     * @return string Admin URL of the filtered list.
     */
    public static function url( string $post_type, string $filter ): string {
        $args = array(
            'post_type'               => $post_type,
            'post_status'             => SeoFilterQuery::STATUS,
            SeoFilterQuery::QUERY_ARG => $filter,
        );

        return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php' ) );
    }
}
