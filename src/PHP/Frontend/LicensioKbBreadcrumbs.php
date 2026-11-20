<?php
/**
 * Breadcrumb trail for Licensio KB articles.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the breadcrumb trail of a knowledge base article from its category hierarchy.
 *
 * The trail runs Home > knowledge base archive > parent categories > primary
 * category > article. The Home, archive and article items are kept as they
 * came in and the categories are replaced. The primary category follows the
 * module's rule ({@see LicensioKb::get_primary_category()}), so the trail, the
 * BreadcrumbList schema built from it and the article section always name the
 * same category.
 *
 * The trail is gated by the module alone, not by the module's schema setting:
 * it is the visible trail too, so it must keep agreeing with the article
 * section when the schema is off.
 *
 * @since 1.0.0
 */
final class LicensioKbBreadcrumbs {

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_breadcrumbs_items', array( $this, 'filter_items' ) );
    }

    /**
     * Rebuild the trail of a knowledge base article.
     *
     * @since 1.0.0
     *
     * @param array<int, array{name: string, url: string}> $items Trail built by Breadcrumbs.
     *
     * @return array<int, array{name: string, url: string}> The article trail, or the items unchanged on any other page.
     */
    public function filter_items( array $items ): array {
        if ( count( $items ) < 2 || ! is_singular( LicensioKb::POST_TYPE ) ) {
            return $items;
        }

        $post_id = get_queried_object_id();
        if ( ! LicensioKb::is_kb_article( $post_id ) ) {
            return $items;
        }

        // Keep the Home item, the archive item and the current article as
        // Breadcrumbs and earlier filters left them: Licensio KB renames the
        // archive item, and the article carries its custom breadcrumb title.
        $trail   = array( reset( $items ) );
        $archive = get_post_type_archive_link( LicensioKb::POST_TYPE );
        foreach ( $items as $item ) {
            if ( is_string( $archive ) && '' !== $archive && $archive === $item['url'] ) {
                $trail[] = $item;
                break;
            }
        }

        $primary = LicensioKb::get_primary_category( $post_id );
        if ( $primary instanceof WP_Term ) {
            $term_ids   = array_reverse( get_ancestors( $primary->term_id, LicensioKb::TAXONOMY_CATEGORY, 'taxonomy' ) );
            $term_ids[] = $primary->term_id;
            foreach ( $term_ids as $term_id ) {
                $term = get_term( $term_id, LicensioKb::TAXONOMY_CATEGORY );
                $url  = $term instanceof WP_Term ? get_term_link( $term ) : '';
                if ( is_string( $url ) && '' !== $url ) {
                    $trail[] = array(
                        'name' => Breadcrumbs::get_term_breadcrumb_name( $term ),
                        'url'  => $url,
                    );
                }
            }
        }

        $trail[] = end( $items );

        return $trail;
    }
}
