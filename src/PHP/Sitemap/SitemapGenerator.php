<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Frontend\ProtectedPost;
use StatuteSeo\Settings;
use StatuteSeo\Utils\ExcludedIds;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Generates XML sitemaps for post types, taxonomies, and authors.
 *
 * @since 1.0.0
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
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param int    $page      Page number (1-based).
     *
     * @return string XML string.
     */
    public function generate_post_type_sitemap( string $post_type, int $page ): string {
        $per_page       = (int) Settings::get( 'sitemap', 'items_per_page', 200 );
        $exclude_posts  = $this->get_excluded_post_ids();
        $include_images = (bool) Settings::get( 'sitemap', 'include_images', false );

        $window = ExcludedIds::window( $page, $per_page, $exclude_posts );

        // Excluded posts are dropped in PHP, so the query reads IDs only.
        $ids_query = new WP_Query(
            array(
                'post_type'      => $post_type,
                'post_status'    => 'publish',
                'posts_per_page' => $window['limit'],
                'offset'         => $window['offset'],
                'orderby'        => 'modified',
                'order'          => 'DESC',
                'fields'         => 'ids',
                'no_found_rows'  => true,
                // Exclude noindex posts and posts flagged as excluded from the sitemap.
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
            )
        );

        $post_ids = ExcludedIds::page( $ids_query->posts, $exclude_posts, $page, $per_page );
        $posts    = array();
        if ( ! empty( $post_ids ) ) {
            $query = new WP_Query(
                array(
                    'post_type'           => $post_type,
                    'post_status'         => 'publish',
                    'post__in'            => $post_ids,
                    'orderby'             => 'post__in',
                    'posts_per_page'      => count( $post_ids ),
                    'ignore_sticky_posts' => true,
                    'no_found_rows'       => true,
                )
            );
            $posts = $query->posts;
        }

        $urls = array();
        foreach ( $posts as $post ) {
            $url_data = array(
                'loc'       => get_permalink( $post ),
                'lastmod'   => gmdate( 'c', strtotime( $post->post_modified_gmt ) ),
                'type'      => 'post',
                'object_id' => (int) $post->ID,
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
     * @since 1.0.0
     *
     * @param string $taxonomy Taxonomy slug.
     * @param int    $page     Page number (1-based).
     *
     * @return string XML string.
     */
    public function generate_taxonomy_sitemap( string $taxonomy, int $page ): string {
        $per_page      = (int) Settings::get( 'sitemap', 'items_per_page', 200 );
        $exclude_terms = $this->get_excluded_term_ids();
        $noindex_empty = (bool) Settings::get( 'titles', 'noindex_empty_taxonomies', false );

        $window = ExcludedIds::window( $page, $per_page, $exclude_terms );
        $terms  = get_terms(
            array(
                'taxonomy'   => $taxonomy,
                'number'     => max( 0, $window['limit'] ),
                'offset'     => $window['offset'],
                'hide_empty' => $noindex_empty,
                'orderby'    => 'count',
                'order'      => 'DESC',
            )
        );

        // Excluded terms are dropped in PHP after the query.
        $terms = is_wp_error( $terms ) ? array() : ExcludedIds::page( $terms, $exclude_terms, $page, $per_page );

        // Pre-fetch a single lastmod for the whole taxonomy to avoid per-term queries.
        $taxonomy_lastmod = $this->get_taxonomy_lastmod_bulk( $taxonomy );

        $urls = array();
        foreach ( $terms as $term ) {
            // Skip noindex terms and terms flagged as excluded from the sitemap.
            $robots = get_term_meta( $term->term_id, '_statute_seo_robots', true );
            if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                continue;
            }
            if ( SitemapCache::is_term_flagged_excluded( (int) $term->term_id ) ) {
                continue;
            }

            $link = get_term_link( $term );
            if ( is_wp_error( $link ) ) {
                continue;
            }

            $urls[] = array(
                'loc'       => $link,
                'lastmod'   => $taxonomy_lastmod,
                'type'      => 'term',
                'object_id' => (int) $term->term_id,
                'taxonomy'  => (string) $term->taxonomy,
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
            $robots = get_user_meta( $user->ID, '_statute_seo_robots', true );
            if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
                continue;
            }

            $urls[] = array(
                'loc'       => get_author_posts_url( $user->ID ),
                'lastmod'   => $this->get_author_lastmod( $user->ID ),
                'type'      => 'author',
                'object_id' => (int) $user->ID,
            );
        }

        return $this->build_urlset_xml( $urls, false );
    }

    /**
     * Extract images from a post (content and featured image).
     *
     * Leaves out images whose attachment is flagged as excluded from the
     * sitemap, the per image exclusion Rank Math offers in its media modal.
     * Content images are matched to their attachment through the
     * wp-image-{id} class the editors add.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post object.
     *
     * @return array<int, array{loc: string, title?: string}> Array of image data.
     */
    public function get_images_for_post( WP_Post $post ): array {
        $images = array();
        $seen   = array();

        $include_featured = (bool) Settings::get( 'sitemap', 'include_featured_image', true );
        $thumb_id         = $include_featured && has_post_thumbnail( $post->ID ) ? (int) get_post_thumbnail_id( $post->ID ) : 0;

        $content_images = array();
        if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', ProtectedPost::content( $post ), $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $content_images[] = array(
                    'src'           => $match[1],
                    'attachment_id' => preg_match( '/\bwp-image-(\d+)\b/', $match[0], $id_match ) ? (int) $id_match[1] : 0,
                );
            }
        }

        $attachment_ids = array_filter( array_merge( array( $thumb_id ), array_column( $content_images, 'attachment_id' ) ) );
        if ( ! empty( $attachment_ids ) ) {
            // One query primes the meta of every attachment the post uses.
            update_meta_cache( 'post', array_unique( $attachment_ids ) );
        }

        // Featured image.
        if ( $thumb_id && ! $this->is_attachment_excluded( $thumb_id ) ) {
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
        foreach ( $content_images as $content_image ) {
            if ( $content_image['attachment_id'] && $this->is_attachment_excluded( $content_image['attachment_id'] ) ) {
                continue;
            }
            $src = esc_url( $content_image['src'] );
            if ( $src && ! in_array( $src, $seen, true ) ) {
                $images[] = array( 'loc' => $src );
                $seen[]   = $src;
            }
        }

        return $images;
    }

    /**
     * Whether an attachment is flagged as excluded from the sitemap.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     *
     * @return bool True when the attachment carries the exclude flag.
     */
    private function is_attachment_excluded( int $attachment_id ): bool {
        return '1' === (string) get_post_meta( $attachment_id, SitemapCache::EXCLUDE_META_KEY, true );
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
     * Applies two filters so external modules (notably the multilingual
     * service) can extend the output without forking the generator:
     *
     *   - `statute_seo_sitemap_namespaces` — keyed array of extra XML
     *     namespace prefixes (e.g. `xhtml` => `http://www.w3.org/1999/xhtml`)
     *     rendered on the `<urlset>` open tag.
     *   - `statute_seo_sitemap_url_entry` — per-URL filter receiving the
     *     entry array and a `$context` describing `type` (post/term/author)
     *     plus the `object_id`. May set an `alternates` key mapping locale
     *     to URL; each alternate is rendered as an `<xhtml:link>` node.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $urls           URL entries.
     * @param bool                             $include_images Whether to include image namespace and elements.
     *
     * @return string XML string.
     */
    private function build_urlset_xml( array $urls, bool $include_images ): string {
        $namespaces = array();
        if ( $include_images ) {
            $namespaces['image'] = self::XMLNS_IMAGE;
        }

        /**
         * Filter extra XML namespaces on the `<urlset>` open tag.
         *
         * @since 1.0.0
         *
         * @param array<string, string> $namespaces Map of `prefix => uri`.
         */
        $namespaces = apply_filters( 'statute_seo_sitemap_namespaces', $namespaces );
        if ( ! is_array( $namespaces ) ) {
            $namespaces = array();
        }

        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="' . self::XMLNS . '"';
        foreach ( $namespaces as $prefix => $uri ) {
            if ( ! is_string( $prefix ) || '' === $prefix || ! is_string( $uri ) || '' === $uri ) {
                continue;
            }
            $xml .= ' xmlns:' . esc_attr( $prefix ) . '="' . esc_url( $uri ) . '"';
        }
        $xml .= '>' . "\n";

        foreach ( $urls as $url ) {
            $context = array(
                'type'      => isset( $url['type'] ) ? (string) $url['type'] : '',
                'object_id' => isset( $url['object_id'] ) ? (int) $url['object_id'] : 0,
                'taxonomy'  => isset( $url['taxonomy'] ) ? (string) $url['taxonomy'] : '',
            );

            /**
             * Filter a single sitemap URL entry before rendering.
             *
             * @since 1.0.0
             *
             * @param array<string, mixed> $url     URL entry array.
             * @param array<string, mixed> $context Context: `type`, `object_id`, `taxonomy`.
             */
            $url = apply_filters( 'statute_seo_sitemap_url_entry', $url, $context );
            if ( ! is_array( $url ) || empty( $url['loc'] ) ) {
                continue;
            }

            $xml .= "\t<url>\n";
            $xml .= "\t\t<loc>" . esc_url( $url['loc'] ) . "</loc>\n";
            if ( ! empty( $url['lastmod'] ) ) {
                $xml .= "\t\t<lastmod>" . htmlspecialchars( (string) $url['lastmod'], ENT_XML1, 'UTF-8' ) . "</lastmod>\n";
            }

            if ( ! empty( $url['alternates'] ) && is_array( $url['alternates'] ) ) {
                foreach ( $url['alternates'] as $locale => $href ) {
                    if ( ! is_string( $locale ) || '' === $locale || ! is_string( $href ) || '' === $href ) {
                        continue;
                    }
                    $xml .= "\t\t<xhtml:link rel=\"alternate\" hreflang=\"" . esc_attr( $locale ) . '" href="' . esc_url( $href ) . "\" />\n";
                }
            }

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
