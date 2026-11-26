<?php
/**
 * Sitemap URL builder.
 *
 * @package StatuteSeo\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the public URL of every sitemap the plugin serves.
 *
 * With pretty permalinks the URLs are the rewritten paths the router's rules
 * match (`/sitemap_index.xml`, `/sitemap-{type}-{page}.xml` and
 * `/{slug}-sitemap.xml`). With plain permalinks there are no rewrite rules, so
 * the URLs carry the router's query vars instead, which WordPress parses from
 * the query string.
 *
 * @since 1.0.0
 */
class SitemapUrl {

    /**
     * URL of the sitemap index.
     *
     * @since 1.0.0
     *
     * @return string Sitemap index URL.
     */
    public static function index(): string {
        return self::build( 'sitemap_index.xml', array( 'statute_seo_sitemap' => 'index' ) );
    }

    /**
     * URL of one page of a post type, taxonomy or author sitemap.
     *
     * @since 1.0.0
     *
     * @param string $type Post type, taxonomy or `author`.
     * @param int    $page Page number, starting at 1.
     *
     * @return string Child sitemap URL.
     */
    public static function child( string $type, int $page ): string {
        return self::build(
            "sitemap-{$type}-{$page}.xml",
            array(
                'statute_seo_sitemap'      => $type,
                'statute_seo_sitemap_page' => $page,
            )
        );
    }

    /**
     * URL of an add-on provider sitemap.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     *
     * @return string Provider sitemap URL.
     */
    public static function provider( string $slug ): string {
        return self::build( "{$slug}-sitemap.xml", array( 'statute_seo_sitemap_provider' => $slug ) );
    }

    /**
     * Build a sitemap URL for the current permalink structure.
     *
     * Index permalinks (`/index.php/%postname%/`) keep the `index.php/`
     * prefix, because WordPress only routes rewritten paths behind it.
     *
     * @since 1.0.0
     *
     * @param string               $path       Pretty path, without a leading slash.
     * @param array<string, mixed> $query_args Query vars used under plain permalinks.
     *
     * @return string Sitemap URL.
     */
    private static function build( string $path, array $query_args ): string {
        global $wp_rewrite;

        if ( ! $wp_rewrite->using_permalinks() ) {
            return add_query_arg( $query_args, home_url( '/' ) );
        }

        if ( $wp_rewrite->using_index_permalinks() ) {
            $path = $wp_rewrite->index . '/' . $path;
        }

        return home_url( '/' . $path );
    }
}
