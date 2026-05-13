<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Settings;
use WP_Query;

/**
 * Deep-link the Dashboard's "Action items" into the wp-admin post list.
 *
 * When the user clicks the Fix button on the Dashboard, we hand them off
 * to edit.php?post_type=X&seo_filter=<key>. This class:
 *
 * 1. Recognises the `seo_filter` query var on each tracked post type's
 *    list table and injects a meta_query that narrows the list down to
 *    just the offending posts.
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
     * Query var name accepted on edit.php URLs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const QUERY_VAR = 'seo_filter';

    /**
     * Filter slug => translatable description used in the notice above the
     * filtered list. Slugs are validated against this map; unknown values
     * are ignored so an attacker can't trip pre_get_posts.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    private function filter_labels(): array {
        return array(
            'missing_focus_keyword' => __( 'Posts missing a focus keyword', 'statute-seo' ),
            'missing_meta'          => __( 'Posts missing a meta description', 'statute-seo' ),
            'low_score'             => __( 'Posts with a low SEO score (under 40)', 'statute-seo' ),
            'not_optimised'         => __( 'Posts with no SEO title set', 'statute-seo' ),
        );
    }

    /**
     * Resolve the tracked post types, sanitised and validated against the
     * registered public post types. Mirrors Admin::get_tracked_post_types().
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_post_types(): array {
        $tracked = Settings::get_raw( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $tracked ) ) {
            $tracked = array( 'post', 'page' );
        }
        $allowed  = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
        $resolved = array_values( array_intersect( array_map( 'sanitize_key', $tracked ), $allowed ) );
        return ! empty( $resolved ) ? $resolved : array( 'post', 'page' );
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
     * or the value isn't a known filter slug.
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
        $raw = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
        return isset( $this->filter_labels()[ $raw ] ) ? $raw : '';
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

        $meta_query = (array) $query->get( 'meta_query' );

        switch ( $filter ) {
            case 'missing_focus_keyword':
                $meta_query[] = array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'value'   => '',
                        'compare' => '=',
                    ),
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'value'   => 'a:0:{}',
                        'compare' => '=',
                    ),
                );
                break;

            case 'missing_meta':
                $meta_query[] = array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_statute_seo_meta_description',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_statute_seo_meta_description',
                        'value'   => '',
                        'compare' => '=',
                    ),
                );
                break;

            case 'low_score':
                $meta_query[] = array(
                    'key'     => '_statute_seo_score',
                    'value'   => 40,
                    'type'    => 'NUMERIC',
                    'compare' => '<',
                );
                break;

            case 'not_optimised':
                $meta_query[] = array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_statute_seo_title',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_statute_seo_title',
                        'value'   => '',
                        'compare' => '=',
                    ),
                );
                break;
        }

        $query->set( 'meta_query', $meta_query );
    }

    /**
     * Render an info notice at the top of the filtered post list explaining
     * what's been narrowed down, with a "Clear filter" link.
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

        $labels  = $this->filter_labels();
        $label   = $labels[ $filter ];
        $clear   = remove_query_arg( self::QUERY_VAR );
        $message = sprintf(
            /* translators: %s: human-readable filter description (e.g. "Posts missing a meta description") */
            __( 'SEO filter active: %s. Bulk-edit or fix items individually below.', 'statute-seo' ),
            esc_html( $label )
        );

        printf(
            '<div class="notice notice-info statute-seo-list-filter-notice"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html( $message ),
            esc_url( $clear ),
            esc_html__( 'Clear filter', 'statute-seo' )
        );
    }
}
