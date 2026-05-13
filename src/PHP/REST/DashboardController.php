<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\ScoreHistoryService;
use StatuteSeo\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoint for dashboard stats.
 */
class DashboardController {

    /**
     * Register dashboard routes.
     *
     * @since 1.0.0 Added /dashboard/score-history route.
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
     * @since 1.0.0 Dropped the `recent` field; the Logs page is the
     *              single source of truth for activity.
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_stats( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();

        global $wpdb;
        $in_clause       = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
        $query_optimized = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_statute_seo_title' AND pm.meta_value != ''
			WHERE p.post_type IN (" . $in_clause . ") AND p.post_status = 'publish'";
        $optimized       = (int) $wpdb->get_var( $wpdb->prepare( $query_optimized, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        $query_total      = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_statute_seo_score'
			WHERE p.post_type IN (" . $in_clause . ") AND p.post_status = 'publish'";
        $total_with_score = (int) $wpdb->get_var( $wpdb->prepare( $query_total, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        $query_sum = "SELECT SUM(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish' AND p.post_type IN (" . $in_clause . ")
			WHERE pm.meta_key = '_statute_seo_score'";
        $sum_score = (int) $wpdb->get_var( $wpdb->prepare( $query_sum, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.
        $avg_score = $total_with_score > 0 ? (int) round( $sum_score / $total_with_score ) : 0;

        return new WP_REST_Response(
            array(
                'stats' => array(
                    'optimized'  => $optimized,
                    'avgScore'   => $avg_score,
                    'activeJobs' => 0,
                ),
            ),
            200
        );
    }

    /**
     * Return score distribution grouped into 5 ranges.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function get_score_distribution( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();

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

        $row = $wpdb->get_row( $wpdb->prepare( $query, ...$post_types ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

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
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function get_content_health( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = $this->get_post_types();

        global $wpdb;
        $in_clause = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

        // Total published posts of configured types.
        $query_total = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
            WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'";
        $total       = (int) $wpdb->get_var( $wpdb->prepare( $query_total, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        // Posts that have been optimized (have _statute_seo_title set).
        $query_optimized = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                AND pm.meta_key = '_statute_seo_title' AND pm.meta_value != ''
            WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'";
        $optimized       = (int) $wpdb->get_var( $wpdb->prepare( $query_optimized, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        // Posts missing meta description.
        $query_missing = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
            WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'
            AND p.ID NOT IN (
                SELECT pm.post_id FROM {$wpdb->postmeta} pm
                WHERE pm.meta_key = '_statute_seo_meta_description' AND pm.meta_value != ''
            )";
        $missing_meta  = (int) $wpdb->get_var( $wpdb->prepare( $query_missing, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        // Posts with low SEO score (below 40).
        $query_low = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                AND pm.meta_key = '_statute_seo_score'
            WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'
                AND CAST(pm.meta_value AS UNSIGNED) < 40";
        $low_score = (int) $wpdb->get_var( $wpdb->prepare( $query_low, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        // Posts with no focus keyword.
        $query_no_kw      = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
            WHERE p.post_type IN ({$in_clause}) AND p.post_status = 'publish'
            AND p.ID NOT IN (
                SELECT pm.post_id FROM {$wpdb->postmeta} pm
                WHERE pm.meta_key = '_statute_seo_focus_keywords' AND pm.meta_value != ''
            )";
        $no_focus_keyword = (int) $wpdb->get_var( $wpdb->prepare( $query_no_kw, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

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
                'issuesByType'   => $this->get_issues_by_post_type( $post_types ),
            ),
            200
        );
    }

    /**
     * Per-post-type breakdown of how many posts hit each Dashboard action
     * item filter. Lets the Dashboard's "Fix" buttons deep-link to the post
     * type that actually has matches instead of guessing the first tracked
     * type.
     *
     * Shape:
     *   [
     *     'missing_focus_keyword' => [ 'post' => 4, 'page' => 0 ],
     *     'missing_meta'          => [ 'post' => 0, 'page' => 5 ],
     *     'low_score'             => [ 'post' => 22, 'page' => 0 ],
     *     'not_optimised'         => [ 'post' => 5, 'page' => 0 ],
     *   ]
     *
     * @since 1.0.0
     *
     * @param array<int, string> $post_types Tracked post types.
     *
     * @return array<string, array<string, int>>
     */
    private function get_issues_by_post_type( array $post_types ): array {
        global $wpdb;
        $out = array(
            'missing_focus_keyword' => array(),
            'missing_meta'          => array(),
            'low_score'             => array(),
            'not_optimised'         => array(),
        );

        foreach ( $post_types as $type ) {
            $missing_kw   = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                    WHERE p.post_type = %s AND p.post_status = 'publish'
                    AND p.ID NOT IN (
                        SELECT pm.post_id FROM {$wpdb->postmeta} pm
                        WHERE pm.meta_key = '_statute_seo_focus_keywords' AND pm.meta_value != ''
                    )",
                    $type
                )
            );
            $missing_meta = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                    WHERE p.post_type = %s AND p.post_status = 'publish'
                    AND p.ID NOT IN (
                        SELECT pm.post_id FROM {$wpdb->postmeta} pm
                        WHERE pm.meta_key = '_statute_seo_meta_description' AND pm.meta_value != ''
                    )",
                    $type
                )
            );
            $low_score    = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_statute_seo_score'
                    WHERE p.post_type = %s AND p.post_status = 'publish'
                    AND CAST(pm.meta_value AS UNSIGNED) < 40",
                    $type
                )
            );
            $not_opt      = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                    WHERE p.post_type = %s AND p.post_status = 'publish'
                    AND p.ID NOT IN (
                        SELECT pm.post_id FROM {$wpdb->postmeta} pm
                        WHERE pm.meta_key = '_statute_seo_title' AND pm.meta_value != ''
                    )",
                    $type
                )
            );

            $out['missing_focus_keyword'][ $type ] = $missing_kw;
            $out['missing_meta'][ $type ]          = $missing_meta;
            $out['low_score'][ $type ]             = $low_score;
            $out['not_optimised'][ $type ]         = $not_opt;
        }

        return $out;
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
     * Get configured post types, sanitised and validated.
     *
     * @return string[]
     */
    private function get_post_types(): array {
        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        $allowed    = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
        $post_types = array_intersect( array_map( 'sanitize_key', $post_types ), $allowed );
        if ( empty( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        return $post_types;
    }

    /**
     * Permission callback for dashboard routes.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_dashboard' ) || current_user_can( 'manage_options' );
    }
}
