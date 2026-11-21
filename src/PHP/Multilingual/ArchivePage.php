<?php
/**
 * Checks whether the current page of an archive exists in a translation.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a translation of the archive being viewed has as many
 * pages as the current one.
 *
 * A translation can hold fewer posts than the archive being viewed, and
 * WordPress answers a page past the last one with a 404. Hreflang links on
 * page 2 and later only point at translations whose same page exists.
 *
 * @since 1.0.0
 */
final class ArchivePage {

    /**
     * Number of published posts an archive needs for the current page to exist.
     *
     * Page 1 and an archive that lists every post on one page need 1.
     *
     * @since 1.0.0
     *
     * @return int Minimum number of posts.
     */
    public static function min_posts(): int {
        if ( ! is_paged() ) {
            return 1;
        }

        $page     = (int) get_query_var( 'paged' );
        $per_page = (int) get_query_var( 'posts_per_page' );

        return $page < 2 || $per_page < 1 ? 1 : ( $page - 1 ) * $per_page + 1;
    }

    /**
     * Whether the current page exists in the archive of another term.
     *
     * Runs the main query's post types against the term, its children
     * included like on the archive itself, and looks for the first post of
     * the current page. The term itself belongs to one language, so the
     * query must not be limited to the current one: an empty `lang` stops
     * Polylang from filtering by language or swapping the term for its
     * current-language translation. Providers that filter by the current
     * language in other ways run this check in the term's language
     * ({@see ProviderInterface::in_language()}).
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID of the translation.
     * @param string $taxonomy Taxonomy of the term.
     *
     * @return bool
     */
    public static function term_page_exists( int $term_id, string $taxonomy ): bool {
        $query = new WP_Query(
            array(
                'post_type'           => get_query_var( 'post_type' ),
                'post_status'         => 'publish',
                'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One-row lookup on the archive's own term.
                    array(
                        'taxonomy' => $taxonomy,
                        'terms'    => $term_id,
                    ),
                ),
                'offset'              => self::min_posts() - 1,
                'posts_per_page'      => 1,
                'fields'              => 'ids',
                'no_found_rows'       => true,
                'ignore_sticky_posts' => true,
                'lang'                => '',
            )
        );

        return ! empty( $query->posts );
    }
}
