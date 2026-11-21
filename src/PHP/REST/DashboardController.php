<?php
/**
 * REST endpoints of the Dashboard.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Services\ScoreHistoryService;
use StatuteSeo\Services\SeoIssueCounts;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\QueryCache;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoint for dashboard stats.
 *
 * @since 1.0.0
 */
class DashboardController {

    /**
     * Register dashboard routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/dashboard/stats',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_stats' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/dashboard/score-distribution',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_score_distribution' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/dashboard/content-health',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_content_health' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/dashboard/score-history',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_score_history' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'period' => array(
                        'type'    => 'string',
                        'default' => 'week',
                        'enum'    => array( 'week', 'month', 'quarter' ),
                    ),
                ),
            )
        );
    }

    /**
     * Return aggregate stats for the dashboard hero card.
     *
     * The counts are cached until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_stats( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();
        $cache_key  = QueryCache::key( 'dashboard_stats', array( QueryCache::POSTS ), $post_types );
        $stats      = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $stats ) {
            global $wpdb;
            $in_clause       = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
            $query_optimized = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_statute_seo_title' AND pm.meta_value != ''
				WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'";
            $optimized       = (int) $wpdb->get_var( $wpdb->prepare( $query_optimized, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.

            $query_total      = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_statute_seo_score'
				WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'";
            $total_with_score = (int) $wpdb->get_var( $wpdb->prepare( $query_total, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.

            $query_sum = "SELECT SUM(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish' AND p.post_type IN ({$in_clause})
				WHERE pm.meta_key = '_statute_seo_score'";
            $sum_score = (int) $wpdb->get_var( $wpdb->prepare( $query_sum, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.

            $stats = array(
                'optimized'  => $optimized,
                'avgScore'   => $total_with_score > 0 ? (int) round( $sum_score / $total_with_score ) : 0,
                'activeJobs' => 0,
            );
            wp_cache_set( $cache_key, $stats, QueryCache::GROUP, QueryCache::TTL );
        }

        return new WP_REST_Response( array( 'stats' => $stats ), 200 );
    }

    /**
     * Return score distribution grouped into 5 ranges.
     *
     * The counts are cached until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_score_distribution( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();
        $cache_key  = QueryCache::key( 'dashboard_score_distribution', array( QueryCache::POSTS ), $post_types );
        $row        = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $row ) {
            global $wpdb;
            $in_clause = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

            $query = "SELECT
                SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) BETWEEN 0 AND 20 THEN 1 ELSE 0 END) AS critical,
                SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) BETWEEN 21 AND 40 THEN 1 ELSE 0 END) AS poor,
                SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) BETWEEN 41 AND 60 THEN 1 ELSE 0 END) AS needs_work,
                SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) BETWEEN 61 AND 80 THEN 1 ELSE 0 END) AS good,
                SUM(CASE WHEN CAST(pm.meta_value AS UNSIGNED) BETWEEN 81 AND 100 THEN 1 ELSE 0 END) AS excellent
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                    AND p.post_status = 'publish'
                    AND p.post_type IN ({$in_clause})
                WHERE pm.meta_key = '_statute_seo_score'
                    AND pm.meta_value != ''";

            $row = $wpdb->get_row( $wpdb->prepare( $query, ...$post_types ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.
            wp_cache_set( $cache_key, $row, QueryCache::GROUP, QueryCache::TTL );
        }

        $ranges = array(
            array(
                'label' => 'Critical (0-20)',
                'min'   => 0,
                'max'   => 20,
                'count' => (int) ( $row['critical'] ?? 0 ),
                'color' => '#d63638',
            ),
            array(
                'label' => 'Poor (21-40)',
                'min'   => 21,
                'max'   => 40,
                'count' => (int) ( $row['poor'] ?? 0 ),
                'color' => '#e65100',
            ),
            array(
                'label' => 'Needs Work (41-60)',
                'min'   => 41,
                'max'   => 60,
                'count' => (int) ( $row['needs_work'] ?? 0 ),
                'color' => '#dba617',
            ),
            array(
                'label' => 'Good (61-80)',
                'min'   => 61,
                'max'   => 80,
                'count' => (int) ( $row['good'] ?? 0 ),
                'color' => '#00a32a',
            ),
            array(
                'label' => 'Excellent (81-100)',
                'min'   => 81,
                'max'   => 100,
                'count' => (int) ( $row['excellent'] ?? 0 ),
                'color' => '#006b1f',
            ),
        );

        return new WP_REST_Response( array( 'ranges' => $ranges ), 200 );
    }

    /**
     * Return content health stats (optimized, missing meta, low score counts).
     *
     * Every count is of published posts and runs the same query as the post
     * list a Dashboard fix link opens ({@see SeoIssueCounts}), so a count per
     * post type in `issuesByType` equals that list's length, and each total
     * is the sum over the tracked types. The counts are cached until a post
     * or post meta changes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_content_health( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();
        $cache_key  = QueryCache::key( 'dashboard_content_health', array( QueryCache::POSTS ), $post_types );
        $counts     = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $counts ) {
            // Published posts of the tracked types, and the issue counts by filter and type,
            // counted with the queries the fix links' lists run.
            $total          = SeoIssueCounts::published( $post_types );
            $issues_by_type = SeoIssueCounts::by_type( $post_types );

            $missing_meta     = (int) array_sum( $issues_by_type['missing_meta'] );
            $low_score        = (int) array_sum( $issues_by_type['low_score'] );
            $no_focus_keyword = (int) array_sum( $issues_by_type['missing_focus_keyword'] );
            $optimized        = $total - (int) array_sum( $issues_by_type['not_optimised'] );

            $counts = compact( 'total', 'optimized', 'missing_meta', 'low_score', 'no_focus_keyword', 'issues_by_type' );
            wp_cache_set( $cache_key, $counts, QueryCache::GROUP, QueryCache::TTL );
        }

        $total            = $counts['total'];
        $optimized        = $counts['optimized'];
        $missing_meta     = $counts['missing_meta'];
        $low_score        = $counts['low_score'];
        $no_focus_keyword = $counts['no_focus_keyword'];
        $issues_by_type   = $counts['issues_by_type'];

        $pct = function ( $count ) use ( $total ) {
            return $total > 0 ? round( ( $count / $total ) * 100, 1 ) : 0;
        };

        return new WP_REST_Response(
            array(
                'total'          => $total,
                'optimized'      => $optimized,
                'missingMeta'    => $missing_meta,
                'lowScore'       => $low_score,
                'noFocusKeyword' => $no_focus_keyword,
                'percentages'    => array(
                    'optimized'      => $pct( $optimized ),
                    'missingMeta'    => $pct( $missing_meta ),
                    'lowScore'       => $pct( $low_score ),
                    'noFocusKeyword' => $pct( $no_focus_keyword ),
                ),
                'issuesByType'   => $issues_by_type,
            ),
            200
        );
    }

    /**
     * Return historical score snapshots for the requested period.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request object.
     *
     * @return WP_REST_Response
     */
    public function get_score_history( WP_REST_Request $request ): WP_REST_Response {
        $period = $request->get_param( 'period' );
        $days   = match ( $period ) {
            'month'   => 30,
            'quarter' => 90,
            default   => 7,
        };

        $series = ScoreHistoryService::get_series( $days );

        $out = array_map(
            static fn( $row ) => array(
                'date'         => $row['date'],
                'avgScore'     => (int) $row['avg_score'],
                'postsAudited' => (int) $row['posts_audited'],
                'missingMeta'  => (int) $row['missing_meta'],
                'lowScore'     => (int) $row['low_score'],
            ),
            $series
        );

        return new WP_REST_Response( array( 'series' => $out ), 200 );
    }

    /**
     * Get the tracked post types that are registered on this site.
     *
     * @since 1.0.0
     *
     * @return string[]
     */
    private function get_post_types(): array {
        return TrackedPostTypes::get();
    }

    /**
     * Permission callback for dashboard routes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the user may read the Dashboard.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_dashboard' ) || current_user_can( 'manage_options' );
    }
}
