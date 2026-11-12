<?php
/**
 * AI optimize REST endpoints.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizationSnapshot;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Optimize\OptimizePreview;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Plugin;
use StatuteSeo\Services\BulkCancelService;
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
 * failing checks of the scope groups the user picked. Beyond the optimizer
 * capability, every endpoint only acts on posts the user may edit.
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
        $featured = array(
            'type'    => 'boolean',
            'default' => false,
        );

        $this->route(
            '/posts/optimize-preview',
            WP_REST_Server::CREATABLE,
            'preview',
            array(
                'post_ids' => $post_ids,
                'bulk'     => array(
                    'type'    => 'boolean',
                    'default' => false,
                ),
            )
        );
        $this->route(
            '/posts/(?P<id>\d+)/optimize',
            WP_REST_Server::CREATABLE,
            'optimize_post',
            array(
                'groups'         => $groups,
                'featured_image' => $featured,
            )
        );
        $this->route( '/posts/(?P<id>\d+)/revert-optimization', WP_REST_Server::CREATABLE, 'revert_optimization' );
        $this->route( '/posts/(?P<id>\d+)/optimize-status', WP_REST_Server::READABLE, 'optimize_status' );
        $this->route(
            '/posts/bulk-optimize',
            WP_REST_Server::CREATABLE,
            'bulk_optimize',
            array(
                'post_ids'       => $post_ids,
                'groups'         => $groups,
                'featured_image' => $featured,
            )
        );
        $this->route( '/posts/bulk-status', WP_REST_Server::READABLE, 'get_bulk_status' );
        $this->route(
            '/posts/bulk-cancel',
            WP_REST_Server::CREATABLE,
            'cancel_bulk_optimize',
            array(
                'batch_id' => array(
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ),
            )
        );
    }

    /**
     * Failing-check counts per scope group for the posts the user may edit.
     *
     * The scope modal takes the credit pricing from the cloud context, so
     * opening it never waits on Statute Cloud. A bulk preview never audits
     * inline: posts without a stored audit are counted as not audited and
     * left out of the counts, as bulk optimize leaves them out of the batch.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids and bulk.
     *
     * @return WP_REST_Response Counts keyed by post ID and group, groups in order, posts without a featured
     *                          image, whether the selection was cut to the batch limit, and how many posts have
     *                          no stored audit yet.
     */
    public function preview( WP_REST_Request $request ): WP_REST_Response {
        $post_ids = (array) $request->get_param( 'post_ids' );
        $preview  = new OptimizePreview();
        $counts   = $preview->counts( $post_ids, (bool) $request->get_param( 'bulk' ) );

        return new WP_REST_Response(
            array(
                'groups'                 => OptimizeMetrics::group_keys(),
                'posts'                  => $counts['posts'],
                'not_audited'            => count( $counts['not_audited'] ),
                'missing_featured_image' => array_values( array_diff( $preview->missing_featured_image( $post_ids ), $counts['not_audited'] ) ),
                'limited'                => OptimizePreview::is_limited( $post_ids ),
                'max_posts'              => OptimizePreview::MAX_POSTS,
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
        if ( ! current_user_can( 'edit_post', (int) $post->ID ) ) {
            return $this->forbidden();
        }

        $unreachable = $this->unreachable_response();
        if ( null !== $unreachable ) {
            return $unreachable;
        }

        $groups  = OptimizeMetrics::sanitize_groups( $request->get_param( 'groups' ) );
        $receipt = ( new OptimizeService() )->queue_post( $post, $groups, (bool) $request->get_param( 'featured_image' ) );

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
     * Latest AI optimize status of a post (queued, completed or failed, with a message).
     *
     * Also says whether the last optimization can still be reverted.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with id.
     *
     * @return WP_REST_Response Status (`status: none` when the post was never optimized) plus `can_revert`.
     */
    public function optimize_status( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'id' );
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return $this->forbidden();
        }
        $status               = OptimizeStatus::get( $post_id ) ?? array( 'status' => 'none' );
        $status['can_revert'] = ( new OptimizationSnapshot() )->can_revert( $post_id );

        return new WP_REST_Response( $status, 200 );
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
        if ( ! get_post( $post_id ) ) {
            return new WP_REST_Response( array( 'error' => __( 'Post not found.', 'statute-seo' ) ), 404 );
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return $this->forbidden();
        }

        $restored = ( new OptimizationSnapshot() )->restore( $post_id );
        if ( is_wp_error( $restored ) ) {
            return new WP_REST_Response(
                array(
                    'error' => $restored->get_error_message(),
                    'code'  => $restored->get_error_code(),
                ),
                OptimizationSnapshot::POST_CHANGED === $restored->get_error_code() ? 409 : 404
            );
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
        $result = ( new BulkOptimizeService() )->queue( $post_ids, get_current_user_id(), $groups, (bool) $request->get_param( 'featured_image' ) );

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'     => true,
                'queued'      => $result['queued'],
                'skipped'     => $result['skipped'],
                'too_long'    => $result['too_long'],
                'in_progress' => $result['in_progress'],
                'not_audited' => $result['not_audited'],
                'batch_id'    => $result['batch_id'],
            ),
            202
        );
    }

    /**
     * Get the progress of the current user's bulk batches.
     *
     * Lists every batch still tracked, running or finished, oldest first;
     * each post counts as completed or failed once its own webhook arrives
     * ({@see BulkProgress}).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response Batches, each with its batch ID, kind and progress.
     */
    public function get_bulk_status( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature; user derived from session.
        unset( $request );

        return new WP_REST_Response( array( 'batches' => ( new BulkProgress() )->statuses( get_current_user_id() ) ), 200 );
    }

    /**
     * Cancel one of the current user's bulk batches.
     *
     * Statute Cloud cancels and refunds the posts of that batch it has not
     * started; posts already running still finish and their results are
     * applied. The user's other batches keep running ({@see BulkCancelService}).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with batch_id.
     *
     * @return WP_REST_Response What the cancel did (message, refunded, cancelled, running), or error.
     */
    public function cancel_bulk_optimize( WP_REST_Request $request ): WP_REST_Response {
        $result = ( new BulkCancelService() )->cancel( get_current_user_id(), (string) $request->get_param( 'batch_id' ) );
        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response( array_merge( array( 'success' => true ), $result ), 200 );
    }

    /**
     * Permission callback: the Statute SEO optimizer capability or manage_options.
     *
     * A user without it is told which permission they need and who can give
     * it, instead of the generic REST not-allowed message.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return true|WP_Error True when allowed, else a 403 error saying who can.
     */
    public function check_permission( WP_REST_Request $request ): bool|WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        if ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            __( 'Optimizing with AI needs the Content Optimizer permission of Statute SEO. Ask a site administrator to give it to your role in the Role Manager.', 'statute-seo' ),
            array( 'status' => rest_authorization_required_code() )
        );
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
     * 403 response for a post the current user may not edit.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response Error response.
     */
    private function forbidden(): WP_REST_Response {
        return new WP_REST_Response( array( 'error' => __( 'You are not allowed to edit this post.', 'statute-seo' ) ), 403 );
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
     * Not connected, out of credits and plan gates use the shared cloud error
     * body, so the browser opens the Connect or credits dialog.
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
        } elseif ( '' !== CloudErrorMapper::map( $error )['cta'] ) {
            return CloudErrorMapper::to_rest_response( $error );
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
