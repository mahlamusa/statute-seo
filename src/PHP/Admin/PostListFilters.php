<?php
/**
 * SEO filters of the core post lists.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Services\SeoFilterQuery;
use StatuteSeo\TrackedPostTypes;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Deep-link the Dashboard's "Action items" into the wp-admin post list.
 *
 * When the user clicks the Fix button on the Dashboard, we hand them off
 * to edit.php?post_type=X&post_status=publish&seo_filter=<key>. This class:
 *
 * 1. Recognises the `seo_filter` query var on each tracked post type's
 *    list table and appends the {@see SeoFilterQuery} clause for it, so the
 *    list narrows down to just the offending posts.
 * 2. Renders an admin notice above the list explaining the filter and
 *    offering a one-click way to clear it.
 *
 * Recognised filter keys:
 *   - missing_focus_keyword: posts with no `_statute_seo_focus_keywords`.
 *   - missing_meta:          posts with no `_statute_seo_meta_description`.
 *   - low_score:             posts with a recorded `_statute_seo_score < 40`.
 *   - not_optimised:         posts with no `_statute_seo_title` (never edited).
 *
 * @since 1.0.0
 */
class PostListFilters {

    /**
     * Filter slug => translatable description used in the notice above the
     * filtered list.
     *
     * Each description names the listed items by the post type's plural
     * label, so the Articles list says Articles and the Posts list says
     * Posts.
     *
     * @since 1.0.0
     *
     * @param string $plural Plural label of the listed post type.
     *
     * @return array<string, string>
     */
    private function filter_labels( string $plural ): array {
        return array(
            /* translators: %s: plural label of the listed post type, such as Posts. */
            'missing_focus_keyword' => sprintf( __( '%s missing a focus keyword', 'statute-seo' ), $plural ),
            /* translators: %s: plural label of the listed post type, such as Posts. */
            'missing_meta'          => sprintf( __( '%s missing a meta description', 'statute-seo' ), $plural ),
            /* translators: %s: plural label of the listed post type, such as Posts. */
            'low_score'             => sprintf( __( '%s with a low SEO score (under 40)', 'statute-seo' ), $plural ),
            /* translators: %s: plural label of the listed post type, such as Posts. */
            'not_optimised'         => sprintf( __( '%s with no SEO title set', 'statute-seo' ), $plural ),
        );
    }

    /**
     * Plural label of the listed post type, such as Posts or Articles.
     *
     * @since 1.0.0
     *
     * @return string The label; Posts when the type is not registered.
     */
    private function plural_label(): string {
        global $typenow;
        $type = get_post_type_object( (string) $typenow );

        return $type ? (string) $type->labels->name : __( 'Posts', 'statute-seo' );
    }

    /**
     * Resolve the tracked post types that are registered on this site.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_post_types(): array {
        return TrackedPostTypes::get();
    }

    /**
     * Register the filter callbacks. Safe to call once during admin boot.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'pre_get_posts', array( $this, 'apply_meta_query' ) );
        add_action( 'admin_notices', array( $this, 'render_filter_notice' ) );
    }

    /**
     * Read the seo_filter query var, sanitise, and validate. Returns an
     * empty string when the request isn't on a tracked post type's list
     * or the value isn't a known filter slug, so an unknown value never
     * reaches pre_get_posts.
     *
     * @since 1.0.0
     *
     * @return string Filter slug or empty string.
     */
    private function current_filter(): string {
        global $pagenow, $typenow;
        if ( 'edit.php' !== $pagenow ) {
            return '';
        }
        if ( ! in_array( $typenow, $this->get_post_types(), true ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter param.
        $raw = isset( $_GET[ SeoFilterQuery::QUERY_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ SeoFilterQuery::QUERY_ARG ] ) ) : '';
        return SeoFilterQuery::is_valid( $raw ) ? $raw : '';
    }

    /**
     * Mutate the main edit.php query to constrain it to the requested
     * subset of posts. Bails for non-main queries, non-admin contexts,
     * and unknown filter slugs.
     *
     * @since 1.0.0
     *
     * @param WP_Query $query Main edit.php query.
     *
     * @return void
     */
    public function apply_meta_query( WP_Query $query ): void {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }
        $filter = $this->current_filter();
        if ( '' === $filter ) {
            return;
        }

        $meta_query   = (array) $query->get( 'meta_query' );
        $meta_query[] = SeoFilterQuery::clause( $filter );

        $query->set( 'meta_query', $meta_query );
    }

    /**
     * Render an info notice at the top of the filtered post list explaining
     * what's been narrowed down, with a "Clear filter" link. The notice
     * names the items by the listed post type's plural label.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function render_filter_notice(): void {
        $filter = $this->current_filter();
        if ( '' === $filter ) {
            return;
        }

        $labels  = $this->filter_labels( $this->plural_label() );
        $label   = $labels[ $filter ];
        $clear   = remove_query_arg( SeoFilterQuery::QUERY_ARG );
        $message = sprintf(
            /* translators: %s: human-readable filter description (e.g. "Posts missing a meta description") */
            __( 'SEO filter active: %s. Bulk-edit or fix items individually below.', 'statute-seo' ),
            $label
        );

        printf(
            '<div class="notice notice-info statute-seo-list-filter-notice"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html( $message ),
            esc_url( $clear ),
            esc_html__( 'Clear filter', 'statute-seo' )
        );
    }
}
