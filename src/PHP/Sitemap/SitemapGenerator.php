<?php
namespace SeoMaestro\Sitemap;

use SeoMaestro\Settings;
use WP_Post;
use WP_Query;

/**
 * Generates XML sitemaps for post types, taxonomies, and authors.
 */
class SitemapGenerator {

    /**
     * XML namespace for sitemaps.
     *
     * @var string
     */
    const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * XML namespace for image sitemaps.
     *
     * @var string
     */
    const XMLNS_IMAGE = 'http://www.google.com/schemas/sitemap-image/1.1';

    /**
     * Generate a post type sitemap.
     *
     * @param string $post_type Post type slug.
     * @param int    $page      Page number (1-based).
     * @return string XML string.
     */
    public function generate_post_type_sitemap( string $post_type, int $page ): string {
        $per_page       = (int) Settings::get( 'sitemap', 'items_per_page', 200 );
        $exclude_posts  = $this->get_excluded_post_ids();
        $include_images = (bool) Settings::get( 'sitemap', 'include_images', false );

        $args = array(
            'post_type'      => $post_type,
            'post_status'    => 'publish',
            'posts_per_page' => $per_page,
            'paged'          => $page,
            'orderby'        => 'modified',
            'order'          => 'DESC',
            'no_found_rows'  => true,
        );

        if ( ! empty( $exclude_posts ) ) {
            $args['post__not_in'] = $exclude_posts;
        }

        // Exclude noindex posts via meta query.
        $args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'relation' => 'OR',
            array(
                'key'     => '_seo_maestro_robots',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_seo_maestro_robots',
                'value'   => 'noindex',
                'compare' => 'NOT LIKE',
            ),
        );

        $query = new WP_Query( $args );
        $posts = $query->posts;

        $urls = array();
        foreach ( $posts as $post ) {
            $url_data = array(
                'loc'     => get_permalink( $post ),
                'lastmod' => gmdate( 'c', strtotime( $post->post_modified_gmt ) ),
            );

            if ( $include_images ) {
                $url_data['images'] = $this->get_images_for_post( $post );
            }

            $urls[] = $url_data;
        }

        return $this->build_urlset_xml( $urls, $include_images );
    }

    /**
     * Generate a taxonomy sitemap.
     *
     * @param string $taxonomy Taxonomy slug.
     * @param int    $page     Page number (1-based).
     * @return string XML string.
     */
    public function generate_taxonomy_sitemap( string $taxonomy, int $page ): string {
        $per_page      = (int) Settings::get( 'sitemap', 'items_per_page', 200 );
        $exclude_terms = $this->get_excluded_term_ids();
        $noindex_empty = (bool) Settings::get( 'titles', 'noindex_empty_taxonomies', false );

        $args = array(
            'taxonomy'   => $taxonomy,
            'number'     => $per_page,
            'offset'     => ( $page - 1 ) * $per_page,
            'hide_empty' => $noindex_empty,
            'orderby'    => 'count',
            'order'      => 'DESC',
        );

        if ( ! empty( $exclude_terms ) ) {
            $args['exclude'] = $exclude_terms;
        }

        $terms = get_terms( $args );

        if ( is_wp_error( $terms ) ) {
            $terms = array();
        }

        // Pre-fetch a single lastmod for the whole taxonomy to avoid per-term queries.
        $taxonomy_lastmod = $this->get_taxonomy_lastmod_bulk( $taxonomy );

        $urls = array();
        foreach ( $terms as $term ) {
            // Skip noindex terms.
            $robots = get_term_meta( $term->term_id, '_seo_maestro_robots', true );
            if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                continue;
            }

            $link = get_term_link( $term );
            if ( is_wp_error( $link ) ) {
                continue;
            }

            $urls[] = array(
                'loc'     => $link,
                'lastmod' => $taxonomy_lastmod,
            );
        }

        return $this->build_urlset_xml( $urls, false );
    }

    /**
     * Generate an author sitemap.
     *
     * @param int $page Page number (1-based).
     * @return string XML string.
     */
    public function generate_author_sitemap( int $page ): string {
        $per_page = (int) Settings::get( 'sitemap', 'items_per_page', 200 );

        $args = array(
            'has_published_posts' => true,
            'number'              => $per_page,
            'paged'               => $page,
            'orderby'             => 'post_count',
            'order'               => 'DESC',
        );

        $users = get_users( $args );

        $urls = array();
        foreach ( $users as $user ) {
            // Skip noindex authors.
            $robots = get_user_meta( $user->ID, '_seo_maestro_robots', true );
            if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                continue;
            }

            $urls[] = array(
                'loc'     => get_author_posts_url( $user->ID ),
                'lastmod' => $this->get_author_lastmod( $user->ID ),
            );
        }

        return $this->build_urlset_xml( $urls, false );
    }

    /**
     * Extract images from a post (content and featured image).
     *
     * @param WP_Post $post Post object.
     * @return array<int, array{loc: string, title?: string}> Array of image data.
     */
    public function get_images_for_post( WP_Post $post ): array {
        $images = array();
        $seen   = array();

        // Featured image.
        $include_featured = (bool) Settings::get( 'sitemap', 'include_featured_image', true );
        if ( $include_featured && has_post_thumbnail( $post->ID ) ) {
            $thumb_id  = get_post_thumbnail_id( $post->ID );
            $thumb_url = wp_get_attachment_url( $thumb_id );
            if ( $thumb_url ) {
                $images[] = array(
                    'loc'   => $thumb_url,
                    'title' => get_the_title( $thumb_id ),
                );
                $seen[]   = $thumb_url;
            }
        }

        // Content images.
        if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $post->post_content, $matches ) ) {
            foreach ( $matches[1] as $src ) {
                $src = esc_url( $src );
                if ( $src && ! in_array( $src, $seen, true ) ) {
                    $images[] = array( 'loc' => $src );
                    $seen[]   = $src;
                }
            }
        }

        return $images;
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
     * Get the last modified date for a taxonomy (single query for the whole taxonomy).
     *
     * @param string $taxonomy Taxonomy slug.
     * @return string ISO 8601 date string.
     */
    private function get_taxonomy_lastmod_bulk( string $taxonomy ): string {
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
     * Get the last modified date for an author.
     *
     * @param int $author_id User ID.
     * @return string ISO 8601 date string.
     */
    private function get_author_lastmod( int $author_id ): string {
        $latest = get_posts(
            array(
                'author'         => $author_id,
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
     * Build a urlset XML document from URL data.
     *
     * @param array<int, array{loc: string, lastmod: string, images?: array}> $urls URL entries.
     * @param bool                                                            $include_images Whether to include image namespace and elements.
     * @return string XML string.
     */
    private function build_urlset_xml( array $urls, bool $include_images ): string {
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="' . self::XMLNS . '"';
        if ( $include_images ) {
            $xml .= ' xmlns:image="' . self::XMLNS_IMAGE . '"';
        }
        $xml .= '>' . "\n";

        foreach ( $urls as $url ) {
            $xml .= "\t<url>\n";
            $xml .= "\t\t<loc>" . esc_url( $url['loc'] ) . "</loc>\n";
            $xml .= "\t\t<lastmod>" . htmlspecialchars( $url['lastmod'], ENT_XML1, 'UTF-8' ) . "</lastmod>\n";

            if ( $include_images && ! empty( $url['images'] ) ) {
                foreach ( $url['images'] as $image ) {
                    $xml .= "\t\t<image:image>\n";
                    $xml .= "\t\t\t<image:loc>" . esc_url( $image['loc'] ) . "</image:loc>\n";
                    if ( ! empty( $image['title'] ) ) {
                        $xml .= "\t\t\t<image:title>" . htmlspecialchars( $image['title'], ENT_XML1, 'UTF-8' ) . "</image:title>\n";
                    }
                    $xml .= "\t\t</image:image>\n";
                }
            }

            $xml .= "\t</url>\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }
}
