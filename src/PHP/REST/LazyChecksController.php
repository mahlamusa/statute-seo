<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\LazyEvaluationEngine;
use StatuteSeo\TrackedPostTypes;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoint for lazy SEO score hydration on admin list tables.
 *
 * The Posts/Pages list table emits placeholder spans for un-scored rows; the
 * list-table-scores JS entry batches their IDs and POSTs them here in a
 * single request. This controller delegates the heavy lifting to
 * {@see LazyEvaluationEngine}.
 *
 * @since 1.0.0
 */
class LazyChecksController {

    /**
     * Lazy evaluation engine.
     *
     * @since 1.0.0
     *
     * @var LazyEvaluationEngine
     */
    private LazyEvaluationEngine $engine;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param LazyEvaluationEngine|null $engine Optional engine override; a fresh
     *                                          instance is constructed when null.
     */
    public function __construct( ?LazyEvaluationEngine $engine = null ) {
        $this->engine = null === $engine ? new LazyEvaluationEngine() : $engine;
    }

    /**
     * Register REST routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/checks/page',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'evaluate_page' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_ids' => array(
                        'type'     => 'array',
                        'required' => true,
                        'items'    => array(
                            'type'    => 'integer',
                            'minimum' => 1,
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Handle a batch summary request.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response|WP_Error Map of post_id => summary for the posts
     *                                   the user may edit, or an error when the
     *                                   payload is malformed.
     */
    public function evaluate_page( WP_REST_Request $request ) {
        $post_ids = $request->get_param( 'post_ids' );
        if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
            return new WP_Error(
                'statute_seo_invalid_post_ids',
                __( 'post_ids must be a non-empty array of integers.', 'statute-seo' ),
                array( 'status' => 400 )
            );
        }

        // Returned as-is — json_encode serializes a non-sequential int-keyed array
        // to a JSON object with string keys, which is the API contract.
        $summaries = $this->engine->summarize_many( $post_ids );

        return new WP_REST_Response( $summaries, 200 );
    }

    /**
     * Permission callback.
     *
     * Admits a user who may edit posts of at least one tracked post type,
     * so a role that can edit only KB articles gets its own scores while a
     * subscriber is refused. The engine then checks `edit_post` for each ID
     * and leaves out the posts the user may not edit.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return TrackedPostTypes::current_user_can_edit_any();
    }
}
