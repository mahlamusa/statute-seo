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
 * Every type links to its core list with the `seo_filter` query var. For
 * Licensio Knowledge Base articles the target depends on the KB version:
 *
 * - With the KB extension API, the core list URL is used as is. When the KB
 *   content manager is on, KB redirects it to its Articles app and maps the
 *   registered `seo_filter` query arg into the app's filter; when it is off,
 *   the classic list opens filtered.
 * - Without the API (KB 1.0.0), the redirect drops `seo_filter`, so the URL
 *   carries an action KB does not redirect: KB leaves list requests with any
 *   `action` other than -1 on the classic screen, and core's list table
 *   ignores the action while `filter_action` is set. The classic list then
 *   opens filtered, with the Statute SEO columns, bulk actions and drawer.
 *
 * @since 1.0.0
 */
final class ListUrls {

    /**
     * Action that keeps KB 1.0.0 from redirecting the classic list.
     *
     * No handler is hooked to it, and core's list table ignores it because
     * the URL also carries `filter_action`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const CLASSIC_ACTION = 'statute_seo_filter';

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
        $args = array( 'post_type' => $post_type );
        if ( LicensioKbIntegration::POST_TYPE === $post_type && ! defined( LicensioKbIntegration::API_CONSTANT ) ) {
            $args['action']        = self::CLASSIC_ACTION;
            $args['filter_action'] = '1';
        }
        $args['seo_filter'] = $filter;

        return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php' ) );
    }
}
