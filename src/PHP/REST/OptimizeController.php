<?php
/**
 * AI optimize REST endpoints.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizationSnapshot;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Optimize\OptimizePreview;
use StatuteSeo\Optimize\OptimizePricing;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Plugin;
use StatuteSeo\Services\BulkOptimizeService;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for AI optimize: scope preview, single and bulk optimize,
 * bulk progress and cancel, and revert.
 *
 * Single and bulk optimize run the same per-post pipeline and only send the
 * failing checks of the scope groups the user picked.
 *
 * @since 1.0.0
 */
class OptimizeController {

    /**
     * Register the optimize routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $post_ids = array(
            'type'     => 'array',
            'items'    => array( 'type' => 'integer' ),
            'required' => true,
        );
        $groups   = array(
            'type'     => 'array',
            'items'    => array(
                'type' => 'string',
                'enum' => OptimizeMetrics::group_keys(),
            ),
            'required' => true,
        );

        $this->route( '/posts/optimize-preview', WP_REST_Server::CREATABLE, 'preview', array( 'post_ids' => $post_ids ) );
        $this->route( '/posts/(?P<id>\d+)/optimize', WP_REST_Server::CREATABLE, 'optimize_post', array( 'groups' => $groups ) );
        $this->route( '/posts/(?P<id>\d+)/revert-optimization', WP_REST_Server::CREATABLE, 'revert_optimization' );
        $this->route(
            '/posts/bulk-optimize',
            WP_REST_Server::CREATABLE,
            'bulk_optimize',
            array(
                'post_ids' => $post_ids,
                'groups'   => $groups,
            )
        );
        $this->route( '/posts/bulk-status', WP_REST_Server::READABLE, 'get_bulk_status' );
        $this->route( '/posts/bulk-cancel', WP_REST_Server::CREATABLE, 'cancel_bulk_optimize' );
    }

    /**
     * Failing-check counts per scope group for posts, plus the credit pricing.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids.
     *
     * @return WP_REST_Response Counts keyed by post ID and group, groups in order, and pricing (null when unknown).
     */
    public function preview( WP_REST_Request $request ): WP_REST_Response {
        $post_ids = (array) $request->get_param( 'post_ids' );
        $api      = Plugin::get_instance()->get_cloud_api();

        return new WP_REST_Response(
            array(
                'groups'  => OptimizeMetrics::group_keys(),
                'posts'   => ( new OptimizePreview() )->counts( $post_ids ),
                'pricing' => OptimizePricing::from_account( $api->get_account() ),
            ),
            200
        );
    }

    /**
     * Enqueue an AI optimize job for one post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id and groups.
     *
     * @return WP_REST_Response 202 when queued, 200 when there is nothing to optimize, error otherwise.
     */
    public function optimize_post( WP_REST_Request $request ): WP_REST_Response {
        $post = get_post( (int) $request->get_param( 'id' ) );
        if ( ! $post instanceof WP_Post ) {
            return new WP_REST_Response( array( 'error' => __( 'Post not found.', 'statute-seo' ) ), 404 );
        }

        $unreachable = $this->unreachable_response();
        if ( null !== $unreachable ) {
            return $unreachable;
        }

        $groups  = OptimizeMetrics::sanitize_groups( $request->get_param( 'groups' ) );
        $receipt = ( new OptimizeService() )->queue_post( $post, $groups );

        if ( is_wp_error( $receipt ) ) {
            if ( OptimizeService::NOTHING_TO_OPTIMIZE === $receipt->get_error_code() ) {
                return new WP_REST_Response(
                    array(
                        'success' => true,
                        'queued'  => false,
                        'message' => $receipt->get_error_message(),
                    ),
                    200
                );
            }
            return $this->error_response( $receipt );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => true,
                'job_id'  => $receipt->job_id,
                'message' => __( 'Optimization queued. Results will appear shortly.', 'statute-seo' ),
            ),
            202
        );
    }

    /**
     * Revert the last AI optimization of a post.
     *
     * Restores the content revision and SEO fields captured before the
     * optimize ({@see OptimizationSnapshot}) and re-audits the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id.
     *
     * @return WP_REST_Response
     */
    public function revert_optimization( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );

        if ( ! get_post( $post_id ) || ! ( new OptimizationSnapshot() )->restore( $post_id ) ) {
            return new WP_REST_Response( array( 'error' => __( 'No pre-optimization data found.', 'statute-seo' ) ), 404 );
        }

        ( new RunAuditJob() )->handle( $post_id );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Optimization reverted.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Queue a bulk optimize batch.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids and groups.
     *
     * @return WP_REST_Response
     */
    public function bulk_optimize( WP_REST_Request $request ): WP_REST_Response {
        $post_ids = $request->get_param( 'post_ids' );
        if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
            return new WP_REST_Response( array( 'error' => __( 'Invalid post_ids.', 'statute-seo' ) ), 400 );
        }

        $groups = OptimizeMetrics::sanitize_groups( $request->get_param( 'groups' ) );
        $result = ( new BulkOptimizeService() )->queue( $post_ids, get_current_user_id(), $groups );

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'  => true,
                'queued'   => $result['queued'],
                'skipped'  => $result['skipped'],
                'too_long' => $result['too_long'],
                'batch_id' => $result['batch_id'],
            ),
            202
        );
    }

    /**
     * Get bulk optimize progress for the current user.
     *
     * Counts each post of the batch as completed or failed once its own
     * webhook arrives ({@see BulkProgress}).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function get_bulk_status( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature; user derived from session.
        unset( $request );
        $status = ( new BulkProgress() )->status( get_current_user_id() );

        return new WP_REST_Response( null === $status ? array( 'active' => false ) : $status, 200 );
    }

    /**
     * Cancel the current user's bulk optimize batch.
     *
     * Results that arrive after the cancel are refused and not applied.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function cancel_bulk_optimize( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature; user derived from session.
        unset( $request );

        if ( ! ( new BulkProgress() )->cancel( get_current_user_id() ) ) {
            return new WP_REST_Response( array( 'error' => __( 'No active bulk operation.', 'statute-seo' ) ), 404 );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Bulk operation cancelled.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Permission callback: the Statute SEO optimizer capability or manage_options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return bool True when allowed.
     */
    public function check_permission( WP_REST_Request $request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Register one route on this controller.
     *
     * @since 1.0.0
     *
     * @param string                              $path     Route path.
     * @param string                              $methods  HTTP methods.
     * @param string                              $callback Method name on this controller.
     * @param array<string, array<string, mixed>> $args     Route arguments.
     *
     * @return void
     */
    private function route( string $path, string $methods, string $callback, array $args = array() ): void {
        register_rest_route(
            'statute-seo/v1',
            $path,
            array(
                'methods'             => $methods,
                'callback'            => array( $this, $callback ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $args,
            )
        );
    }

    /**
     * 503 response when Statute Cloud was recently unreachable.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response|null Response, or null when the cloud is reachable.
     */
    private function unreachable_response(): ?WP_REST_Response {
        if ( ! Plugin::get_instance()->get_cloud_api()->is_cloud_unreachable() ) {
            return null;
        }
        return new WP_REST_Response(
            array( 'error' => __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' ) ),
            503
        );
    }

    /**
     * Map a service error to a REST response, keeping the cloud status and code.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the optimize services.
     *
     * @return WP_REST_Response Error response.
     */
    private function error_response( WP_Error $error ): WP_REST_Response {
        $data   = $error->get_error_data();
        $status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
        $local  = array( OptimizeService::NO_SCOPE, OptimizeService::CONTENT_TOO_LONG, 'no_valid_posts' );

        if ( in_array( $error->get_error_code(), $local, true ) ) {
            $status = 400;
        } elseif ( $status < 400 ) {
            $status = 503;
        }

        return new WP_REST_Response(
            array(
                'error' => OptimizeService::error_message( $error ),
                'code'  => is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : $error->get_error_code(),
            ),
            $status
        );
    }
}
