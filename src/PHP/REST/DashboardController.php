<?php
namespace SeoMaestro\REST;

/**
 * REST endpoint for dashboard stats and recent activity.
 */
class DashboardController {

    /**
     * Register dashboard/stats route.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/dashboard/stats',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_stats' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Return stats and recent optimizations for the dashboard.
     *
     * @param \WP_REST_Request $_request Request object (unused).
     * @return \WP_REST_Response
     */
    public function get_stats( \WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $post_types = \SeoMaestro\Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        $allowed    = array_keys( get_post_types( array( 'public' => true ), 'names' ) );
        $post_types = array_intersect( array_map( 'sanitize_key', $post_types ), $allowed );
        if ( empty( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        global $wpdb;
        $in_clause       = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
        $query_optimized = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_seo_maestro_title' AND pm.meta_value != ''
			WHERE p.post_type IN (" . $in_clause . ") AND p.post_status = 'publish'";
        $optimized       = (int) $wpdb->get_var( $wpdb->prepare( $query_optimized, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        $query_total      = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_seo_maestro_score'
			WHERE p.post_type IN (" . $in_clause . ") AND p.post_status = 'publish'";
        $total_with_score = (int) $wpdb->get_var( $wpdb->prepare( $query_total, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        $query_sum = "SELECT SUM(CAST(pm.meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish' AND p.post_type IN (" . $in_clause . ")
			WHERE pm.meta_key = '_seo_maestro_score'";
        $sum_score = (int) $wpdb->get_var( $wpdb->prepare( $query_sum, ...$post_types ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.
        $avg_score = $total_with_score > 0 ? (int) round( $sum_score / $total_with_score ) : 0;

        $logs             = get_option( 'seo_maestro_logs', array() );
        $recent           = array_slice( array_reverse( $logs ), 0, 10 );
        $recent_formatted = array();
        foreach ( $recent as $entry ) {
            $recent_formatted[] = array(
                'post_id' => $entry['data']['post_id'] ?? 0,
                'title'   => get_the_title( $entry['data']['post_id'] ?? 0 ),
                'status'  => $entry['status'],
                'date'    => $entry['timestamp'],
                'action'  => $entry['action'],
            );
        }

        return new \WP_REST_Response(
            array(
                'stats'  => array(
                    'optimized'  => $optimized,
                    'avgScore'   => $avg_score,
                    'activeJobs' => 0,
                ),
                'recent' => $recent_formatted,
            ),
            200
        );
    }

    /**
     * Permission callback for dashboard routes.
     *
     * @param \WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( \WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'manage_options' );
    }
}
