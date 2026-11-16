<?php
/**
 * Primary term of a post.
 *
 * @package StatuteSeo\Meta
 * @since   1.0.0
 */

namespace StatuteSeo\Meta;

use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the primary term chosen for a post in one of its taxonomies.
 *
 * The `_statute_seo_primary_term_{taxonomy}` post meta holds the term ID. The
 * SEO panel sets it for categories, and the Yoast, Rank Math and SEOPress
 * importers carry it over. The breadcrumb trail and the %category% permalink
 * tag use the primary term instead of the first assigned one. A stored term
 * that is no longer assigned to the post is ignored.
 *
 * @since 1.0.0
 */
final class PrimaryTerm {

    /**
     * Meta key prefix; the taxonomy name follows it.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_PREFIX = '_statute_seo_primary_term_';

    /**
     * Meta key holding the primary category, the one the SEO panel edits.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CATEGORY_META_KEY = self::META_PREFIX . 'category';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'post_link_category', array( $this, 'filter_post_link_category' ), 10, 3 );
    }

    /**
     * Use the primary category for the %category% permalink tag.
     *
     * @since 1.0.0
     *
     * @param WP_Term   $category   Category WordPress picked, the one with the lowest ID.
     * @param WP_Term[] $categories Categories assigned to the post.
     * @param WP_Post   $post       Post the permalink is for.
     *
     * @return WP_Term The primary category when it is assigned, otherwise the category WordPress picked.
     */
    public function filter_post_link_category( $category, $categories, $post ) {
        if ( ! $post instanceof WP_Post || ! is_array( $categories ) ) {
            return $category;
        }

        $primary = self::find( $categories, $post->ID, 'category' );

        return null !== $primary ? $primary : $category;
    }

    /**
     * Pick the primary term from a post's terms, or the first term when none is chosen.
     *
     * @since 1.0.0
     *
     * @param WP_Term[] $terms    Terms assigned to the post in the taxonomy, not empty.
     * @param int       $post_id  Post ID.
     * @param string    $taxonomy Taxonomy name.
     *
     * @return WP_Term The primary term, or the first term.
     */
    public static function pick( array $terms, int $post_id, string $taxonomy ): WP_Term {
        $primary = self::find( $terms, $post_id, $taxonomy );

        return null !== $primary ? $primary : reset( $terms );
    }

    /**
     * Name of a post's primary category, for the %primary_category% variable.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return string The primary category name, the first category name when none is chosen, or an empty string when the post has no categories.
     */
    public static function category_name( WP_Post $post ): string {
        if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
            return '';
        }

        $categories = get_the_category( $post->ID );
        if ( empty( $categories ) ) {
            return '';
        }

        return self::pick( $categories, $post->ID, 'category' )->name;
    }

    /**
     * Categories the SEO panel offers as the post's primary category.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<int, array{id: int, name: string}> The post's saved categories, or an empty list when its post type has no categories.
     */
    public static function category_options( WP_Post $post ): array {
        if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
            return array();
        }

        $terms = get_the_terms( $post->ID, 'category' );
        if ( ! is_array( $terms ) ) {
            return array();
        }

        $options = array();
        foreach ( $terms as $term ) {
            $options[] = array(
                'id'   => (int) $term->term_id,
                'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
            );
        }

        return $options;
    }

    /**
     * Find the stored primary term among a post's terms.
     *
     * @since 1.0.0
     *
     * @param WP_Term[] $terms    Terms assigned to the post in the taxonomy.
     * @param int       $post_id  Post ID.
     * @param string    $taxonomy Taxonomy name.
     *
     * @return WP_Term|null The primary term, or null when none is stored or it is not assigned.
     */
    private static function find( array $terms, int $post_id, string $taxonomy ): ?WP_Term {
        $term_id = absint( get_post_meta( $post_id, self::META_PREFIX . $taxonomy, true ) );
        if ( 0 === $term_id ) {
            return null;
        }

        foreach ( $terms as $term ) {
            if ( $term instanceof WP_Term && $term->term_id === $term_id ) {
                return $term;
            }
        }

        return null;
    }
}
