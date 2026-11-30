<?php
/**
 * Query arguments of the lists of posts with SEO data.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\TrackedPostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `WP_Query` arguments that list tracked posts by their SEO data.
 *
 * Used by the Statute SEO posts list and its export, and by the find posts
 * ability for AI agents, so the same filter finds the same posts in each.
 * Posts whose SEO data the current user may not read are left out in the
 * query where a capability check allows it ({@see PostAccess}), so pages
 * stay full and totals count only posts the user can see.
 *
 * @since 1.0.0
 */
final class PostSeoQuery {

    /**
     * Filters the query takes, with their defaults.
     *
     * - `post_type`: one tracked post type, or an empty string for all.
     * - `statuses`: post statuses.
     * - `search`: text to search for.
     * - `score_min`, `score_max`: score range, or null for no bound.
     * - `optimization_status`: `optimized` (has an SEO title),
     *   `not_optimized` (has none) or an empty string.
     * - `seo_filters`: {@see SeoFilterQuery} keys every post must match.
     * - `noindex`: only posts whose own robots directives say noindex.
     * - `failing_check`: id of an audit check the post fails or warns on,
     *   or an empty string.
     * - `orderby`: `score`, `title`, `date` or `type`.
     * - `order`: `asc` or `desc`.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private const DEFAULTS = array(
        'post_type'           => '',
        'statuses'            => array( 'publish' ),
        'search'              => '',
        'score_min'           => null,
        'score_max'           => null,
        'optimization_status' => '',
        'seo_filters'         => array(),
        'noindex'             => false,
        'failing_check'       => '',
        'orderby'             => 'date',
        'order'               => 'desc',
    );

    /**
     * Statuses of a stored audit check that count as failing.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const FAILING_STATUSES = array( 'fail', 'warning' );

    /**
     * Build the query arguments.
     *
     * Paging (`posts_per_page`, `paged`, `no_found_rows`) is left to the
     * caller. The score sort ({@see ScoreSortQuery}) keeps the posts without
     * a score, as the core posts list and the knowledge base Articles list
     * do.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $filters Filters, see {@see self::DEFAULTS}; missing ones take their default.
     *
     * @return array<string, mixed> WP_Query arguments.
     */
    public static function args( array $filters ): array {
        $filters    = array_merge( self::DEFAULTS, $filters );
        $post_types = TrackedPostTypes::get();

        // Filter by specific post type if provided.
        $filter_type = sanitize_text_field( (string) $filters['post_type'] );
        if ( $filter_type && in_array( $filter_type, $post_types, true ) ) {
            $post_types = array( $filter_type );
        }

        $statuses = array_values( (array) $filters['statuses'] );
        $args     = array(
            'post_type'   => $post_types,
            'post_status' => 1 === count( $statuses ) ? $statuses[0] : $statuses,
        );

        // Leave out the posts the user may not read in the query itself, so a
        // page is not shorter for a post they cannot see. The lists are built
        // per post with the read capability check, which a password or author
        // condition in SQL cannot match, and are only looked up for users who
        // cannot edit others' posts, so they stay small.
        $hidden = array_merge(
            in_array( 'publish', $statuses, true ) ? PostAccess::hidden_password_post_ids( $post_types ) : array(),
            PostAccess::hidden_unpublished_post_ids( $post_types, $statuses )
        );
        if ( ! empty( $hidden ) ) {
            $args['post__not_in'] = $hidden; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small per-user list that needs the per-post capability check above.
        }

        // Search by title.
        $search = sanitize_text_field( (string) $filters['search'] );
        if ( $search ) {
            $args['s'] = $search;
        }

        $meta_query = array_merge( array( 'relation' => 'AND' ), self::meta_clauses( $filters ) );
        if ( count( $meta_query ) > 1 ) {
            $args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        // Sorting.
        $orderby = sanitize_text_field( (string) $filters['orderby'] );
        $order   = strtolower( sanitize_text_field( (string) $filters['order'] ) );
        if ( ! in_array( $order, array( 'asc', 'desc' ), true ) ) {
            $order = 'desc';
        }

        if ( 'score' === $orderby ) {
            $args = ScoreSortQuery::apply( $args, $order );
        } else {
            $allowed_orderby = array( 'title', 'date', 'type' );
            if ( in_array( $orderby, $allowed_orderby, true ) ) {
                $args['orderby'] = $orderby;
            } else {
                $args['orderby'] = 'date';
            }
            $args['order'] = $order;
        }

        return $args;
    }

    /**
     * The meta query clauses of the filters, joined by AND.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $filters Filters with their defaults filled in.
     *
     * @return array<int, array<int|string, mixed>> Clauses.
     */
    private static function meta_clauses( array $filters ): array {
        $clauses = array();

        if ( null !== $filters['score_min'] ) {
            $clauses[] = array(
                'key'     => '_statute_seo_score',
                'value'   => (int) $filters['score_min'],
                'compare' => '>=',
                'type'    => 'NUMERIC',
            );
        }
        if ( null !== $filters['score_max'] ) {
            $clauses[] = array(
                'key'     => '_statute_seo_score',
                'value'   => (int) $filters['score_max'],
                'compare' => '<=',
                'type'    => 'NUMERIC',
            );
        }

        $opt_status = sanitize_text_field( (string) $filters['optimization_status'] );
        if ( 'optimized' === $opt_status ) {
            $clauses[] = array(
                'key'     => '_statute_seo_title',
                'compare' => '!=',
                'value'   => '',
            );
        } elseif ( 'not_optimized' === $opt_status ) {
            $clauses[] = array(
                'key'     => '_statute_seo_title',
                'compare' => 'NOT EXISTS',
            );
        }

        foreach ( (array) $filters['seo_filters'] as $key ) {
            if ( SeoFilterQuery::is_valid( (string) $key ) ) {
                $clauses[] = SeoFilterQuery::clause( (string) $key );
            }
        }

        if ( $filters['noindex'] ) {
            // The directives list is stored serialized, where each directive is quoted.
            $clauses[] = array(
                'key'     => RobotsDirectives::META_KEY,
                'value'   => '"noindex"',
                'compare' => 'LIKE',
            );
        }

        $check = (string) $filters['failing_check'];
        if ( '' !== $check ) {
            $clauses[] = array(
                'key'     => '_statute_seo_audit_data',
                'value'   => self::failing_check_pattern( $check ),
                'compare' => 'REGEXP',
            );
        }

        return $clauses;
    }

    /**
     * Regular expression matching a stored audit that fails or warns on a check.
     *
     * The audit is stored as JSON where each check is
     * `{"id":"<id>","label":"<text>","status":"<status>",...}`, the shape of
     * `CriterionResult::to_array()` in the audit. The label may hold escaped
     * quotes, so it is matched as a JSON string.
     *
     * @since 1.0.0
     *
     * @param string $check Check id, lowercase letters, digits, dashes and underscores.
     *
     * @return string Pattern for a REGEXP meta query.
     */
    private static function failing_check_pattern( string $check ): string {
        $check = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $check ) );

        return '"id":"' . $check . '","label":"([^"\\\\]|\\\\.)*","status":"(' . implode( '|', self::FAILING_STATUSES ) . ')"';
    }
}
