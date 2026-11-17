<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\ExcludedIds;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Generates the sitemap index XML listing all child sitemaps.
 *
 * @since 1.0.0
 */
class SitemapIndex {

    /**
     * XML namespace for sitemap index.
     *
     * @var string
     */
    const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * Generate the sitemap index XML.
     *
     * @since 1.0.0
     *
     * @return string XML string.
     */
    public function generate(): string {
        $per_page = (int) Settings::get( 'sitemap', 'items_per_page', 200 );
        $sitemaps = array();

        // Post type sitemaps.
        $post_types = TrackedPostTypes::get();
        foreach ( $post_types as $post_type ) {
            $total = $this->get_post_type_count( $post_type );
            if ( 0 === $total ) {
                continue;
            }
            $pages   = (int) ceil( $total / $per_page );
            $lastmod = $this->get_post_type_lastmod( $post_type );
            for ( $page = 1; $page <= $pages; $page++ ) {
                $sitemaps[] = array(
                    'loc'     => home_url( "/sitemap-{$post_type}-{$page}.xml" ),
                    'lastmod' => $lastmod,
                );
            }
        }

        // Taxonomy sitemaps.
        $taxonomies = get_taxonomies( array( 'public' => true ), 'names' );
        foreach ( $taxonomies as $taxonomy ) {
            $total = $this->get_taxonomy_count( $taxonomy );
            if ( 0 === $total ) {
                continue;
            }
            $pages   = (int) ceil( $total / $per_page );
            $lastmod = $this->get_taxonomy_term_lastmod( $taxonomy );
            for ( $page = 1; $page <= $pages; $page++ ) {
                $sitemaps[] = array(
                    'loc'     => home_url( "/sitemap-{$taxonomy}-{$page}.xml" ),
                    'lastmod' => $lastmod,
                );
            }
        }

        // Author sitemap.
        if ( $this->is_author_sitemap_enabled() ) {
            $total = $this->get_author_count();
            if ( $total > 0 ) {
                $pages = (int) ceil( $total / $per_page );
                for ( $page = 1; $page <= $pages; $page++ ) {
                    $sitemaps[] = array(
                        'loc'     => home_url( "/sitemap-author-{$page}.xml" ),
                        'lastmod' => $this->get_author_lastmod_global(),
                    );
                }
            }
        }

        // Provider sitemaps contributed by add-on plugins (e.g. Statute SEO Pro).
        foreach ( SitemapProviders::get_index_entries() as $entry ) {
            $sitemaps[] = $entry;
        }

        return $this->build_index_xml( $sitemaps );
    }

    /**
     * Get published post count for a post type.
     *
     * Leaves out noindex posts, posts flagged as excluded from the sitemap
     * and the excluded posts set in the sitemap settings.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     *
     * @return int Count.
     */
    private function get_post_type_count( string $post_type ): int {
        $args = array(
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => false,
            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                'relation' => 'AND',
                array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_statute_seo_robots',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_statute_seo_robots',
                        'value'   => 'noindex',
                        'compare' => 'NOT LIKE',
                    ),
                ),
                SitemapCache::get_exclude_flag_meta_query(),
            ),
        );

        $query = new WP_Query( $args );
        $total = (int) $query->found_posts;

        // Excluded posts are subtracted in PHP: count the ones this query matches.
        $exclude_posts = $this->get_excluded_post_ids();
        if ( empty( $exclude_posts ) || 0 === $total ) {
            return $total;
        }

        $excluded_query = new WP_Query(
            array_merge(
                $args,
                array(
                    'post__in'       => $exclude_posts,
                    'posts_per_page' => count( $exclude_posts ),
                    'no_found_rows'  => true,
                )
            )
        );

        return max( 0, $total - count( $excluded_query->posts ) );
    }

    /**
     * Get the last modified date for a post type.
     *
     * @param string $post_type Post type slug.
     * @return string ISO 8601 date.
     */
    private function get_post_type_lastmod( string $post_type ): string {
        $latest = get_posts(
            array(
                'post_type'      => $post_type,
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'no_found_rows'  => true,
            )
        );

        if ( ! empty( $latest ) && $latest[0] instanceof WP_Post ) {
            return gmdate( 'c', strtotime( $latest[0]->post_modified_gmt ) );
        }

        return gmdate( 'c' );
    }

    /**
     * Get public term count for a taxonomy.
     *
     * Leaves out noindex terms and terms flagged as excluded from the sitemap.
     *
     * @since 1.0.0
     *
     * @param string $taxonomy Taxonomy slug.
     *
     * @return int Count.
     */
    private function get_taxonomy_count( string $taxonomy ): int {
        $noindex_empty = (bool) Settings::get( 'titles', 'noindex_empty_taxonomies', false );
        $exclude_terms = $this->get_excluded_term_ids();

        $terms = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => $noindex_empty,
                'fields'     => 'ids',
            )
        );

        if ( is_wp_error( $terms ) ) {
            return 0;
        }

        // Excluded terms are dropped in PHP after the query.
        $terms = ExcludedIds::remove( $terms, $exclude_terms );

        // Filter out noindex terms and terms flagged as excluded from the sitemap.
        $terms = array_filter(
            $terms,
            function ( $term_id ) {
                $robots = get_term_meta( $term_id, '_statute_seo_robots', true );
                if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                    return false;
                }
                return ! SitemapCache::is_term_flagged_excluded( (int) $term_id );
            }
        );

        return count( $terms );
    }

    /**
     * Get the last modified date across all terms in a taxonomy.
     *
     * @param string $taxonomy Taxonomy slug.
     * @return string ISO 8601 date.
     */
    private function get_taxonomy_term_lastmod( string $taxonomy ): string {
        $latest = get_posts(
            array(
                'post_type'      => 'any',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                    array(
                        'taxonomy' => $taxonomy,
                        'operator' => 'EXISTS',
                    ),
                ),
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'no_found_rows'  => true,
            )
        );

        if ( ! empty( $latest ) && $latest[0] instanceof WP_Post ) {
            return gmdate( 'c', strtotime( $latest[0]->post_modified_gmt ) );
        }

        return gmdate( 'c' );
    }

    /**
     * Check if the author sitemap is enabled.
     *
     * @return bool True if enabled.
     */
    private function is_author_sitemap_enabled(): bool {
        $authors_enabled   = (bool) Settings::get( 'sitemap', 'authors_sitemap', false );
        $archives_disabled = (bool) Settings::get( 'titles', 'disable_author_archives', false );

        return $authors_enabled && ! $archives_disabled;
    }

    /**
     * Get count of published authors.
     *
     * @return int Count.
     */
    private function get_author_count(): int {
        $users = get_users(
            array(
                'has_published_posts' => true,
                'fields'              => 'ID',
            )
        );
        return count( $users );
    }

    /**
     * Get the most recent post modified date across all authors.
     *
     * @return string ISO 8601 date.
     */
    private function get_author_lastmod_global(): string {
        $latest = get_posts(
            array(
                'post_type'      => 'any',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'no_found_rows'  => true,
            )
        );

        if ( ! empty( $latest ) && $latest[0] instanceof WP_Post ) {
            return gmdate( 'c', strtotime( $latest[0]->post_modified_gmt ) );
        }

        return gmdate( 'c' );
    }

    /**
     * Get excluded post IDs from settings (delegates to SitemapCache).
     *
     * @return array<int>
     */
    private function get_excluded_post_ids(): array {
        return SitemapCache::get_excluded_post_ids();
    }

    /**
     * Get excluded term IDs from settings (delegates to SitemapCache).
     *
     * @return array<int>
     */
    private function get_excluded_term_ids(): array {
        return SitemapCache::get_excluded_term_ids();
    }

    /**
     * Build the sitemap index XML document.
     *
     * @param array<int, array{loc: string, lastmod: string}> $sitemaps Array of child sitemap entries.
     * @return string XML string.
     */
    private function build_index_xml( array $sitemaps ): string {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="' . self::XMLNS . '">' . "\n";

        foreach ( $sitemaps as $sitemap ) {
            $xml .= "\t<sitemap>\n";
            $xml .= "\t\t<loc>" . esc_url( $sitemap['loc'] ) . "</loc>\n";
            $xml .= "\t\t<lastmod>" . htmlspecialchars( $sitemap['lastmod'], ENT_XML1, 'UTF-8' ) . "</lastmod>\n";
            $xml .= "\t</sitemap>\n";
        }

        $xml .= '</sitemapindex>';

        return $xml;
    }
}
