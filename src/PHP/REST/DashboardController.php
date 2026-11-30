<?php
/**
 * REST endpoints of the Dashboard.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Services\DashboardStats;
use StatuteSeo\Services\ScoreHistoryService;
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
     * Dashboard numbers.
     *
     * @since 1.0.0
     *
     * @var DashboardStats
     */
    private DashboardStats $stats;

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->stats = new DashboardStats();
    }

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
        return new WP_REST_Response( array( 'stats' => $this->stats->stats() ), 200 );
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
        return new WP_REST_Response( array( 'ranges' => $this->stats->score_distribution() ), 200 );
    }

    /**
     * Return content health stats (optimized, missing meta, low score counts).
     *
     * Every count is of published posts and runs the same query as the post
     * list a Dashboard fix link opens ({@see DashboardStats::content_health()}), so a count per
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
        return new WP_REST_Response( $this->stats->content_health(), 200 );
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
     * Permission callback for dashboard routes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the user may read the Dashboard.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return DashboardStats::can_view();
    }
}
