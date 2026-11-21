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
 * category > article. The items up to the archive and the article are kept as
 * they came in and the categories are replaced. The primary category follows the
 * module's rule ({@see LicensioKb::get_primary_category()}), so the trail, the
 * BreadcrumbList schema built from it and the article section always name the
 * same category.
 *
 * The same trail replaces the categories in the visible trail Licensio KB
 * prints on an article, so the primary category chosen in the SEO drawer
 * drives the visible trail as well.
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
        add_filter( 'licensio_breadcrumb_items', array( $this, 'filter_kb_items' ) );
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
        return $this->rebuild( $items, 'name' );
    }

    /**
     * Rebuild the visible trail Licensio KB prints on a knowledge base article.
     *
     * Licensio KB picks its own primary category, which can differ from the
     * one chosen in the SEO drawer. Its trail is rebuilt with the same
     * categories as the BreadcrumbList, so the visible trail, the schema and
     * the article section name the same category.
     *
     * @since 1.0.0
     *
     * @param array<int, array{label: string, url: string}> $items Trail built by Licensio KB.
     *
     * @return array<int, array{label: string, url: string}> The article trail, or the items unchanged on any other page.
     */
    public function filter_kb_items( array $items ): array {
        return $this->rebuild( $items, 'label' );
    }

    /**
     * Replace the categories in an article trail with the primary category chain.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, string>> $items     The trail, outermost first.
     * @param string                            $label_key Key holding each item's text: `name` or `label`.
     *
     * @return array<int, array<string, string>> The article trail, or the items unchanged on any other page.
     */
    private function rebuild( array $items, string $label_key ): array {
        if ( count( $items ) < 2 || ! is_singular( LicensioKb::POST_TYPE ) ) {
            return $items;
        }

        $post_id = get_queried_object_id();
        if ( ! LicensioKb::is_kb_article( $post_id ) ) {
            return $items;
        }

        // Keep every item up to and including the archive item, and the
        // current article, as they came in: Licensio KB renames the archive
        // item, the article carries its custom breadcrumb title, and other
        // code may add crumbs ahead of the archive. Without an archive item
        // only the first item is kept.
        $items   = array_values( $items );
        $trail   = array( $items[0] );
        $archive = get_post_type_archive_link( LicensioKb::POST_TYPE );
        if ( is_string( $archive ) && '' !== $archive ) {
            foreach ( $items as $index => $item ) {
                if ( ( $item['url'] ?? '' ) === $archive ) {
                    $trail = array_slice( $items, 0, $index + 1 );
                    break;
                }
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
                        $label_key => Breadcrumbs::get_term_breadcrumb_name( $term ),
                        'url'      => $url,
                    );
                }
            }
        }

        $trail[] = end( $items );

        return $trail;
    }
}
