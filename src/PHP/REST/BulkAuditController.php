<?php
/**
 * Bulk SEO audit REST route.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Services\BulkAuditService;
use StatuteSeo\TrackedPostTypes;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Queues an SEO audit for a list of posts, as the Posts list "Run SEO Audit"
 * bulk action does.
 *
 * For screens that run the bulk action in the browser, such as the Licensio
 * Knowledge Base Articles app. The Posts list offers the action to everyone
 * who may edit the listed posts; this route takes any IDs, so it queues only
 * the posts the user may edit and reports how many it skipped. It refuses
 * the request only when the user may edit none of them. Posts of a type
 * Statute SEO does not track have no SEO audit, so they are skipped too, as
 * are IDs that match no post: the skipped count is the same either way, so
 * it does not tell the user which posts exist.
 *
 * @since 1.0.0
 */
class BulkAuditController {

    /**
     * Most posts one request may queue. Callers send larger selections in batches.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 100;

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
            '/posts/bulk-audit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'queue' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_ids' => array(
                        'type'     => 'array',
                        'required' => true,
                        'minItems' => 1,
                        'maxItems' => self::MAX_POSTS,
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
     * Queue an SEO audit for each post of a tracked type the user may edit.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids.
     *
     * @return WP_REST_Response The number of posts queued, as `queued`, and of the other IDs, as `skipped`.
     */
    public function queue( WP_REST_Request $request ): WP_REST_Response {
        $tracked     = TrackedPostTypes::get();
        $post_ids    = $this->post_ids( $request );
        $tracked_ids = array_filter(
            $post_ids,
            static function ( int $post_id ) use ( $tracked ): bool {
                return in_array( get_post_type( $post_id ), $tracked, true );
            }
        );

        $result = ( new BulkAuditService() )->queue( $tracked_ids );

        // Count missing and untracked posts as skipped too, so the counts never tell which IDs exist.
        $result['skipped'] += count( $post_ids ) - count( $tracked_ids );

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * Permission callback: the user may edit at least one post in the request.
     *
     * The posts the user may not edit are skipped when the audits are queued.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids.
     *
     * @return true|WP_Error True when allowed.
     */
    public function check_permission( WP_REST_Request $request ) {
        $post_ids = $this->post_ids( $request );
        _prime_post_caches( $post_ids, false, false );

        foreach ( $post_ids as $post_id ) {
            if ( current_user_can( 'edit_post', $post_id ) ) {
                return true;
            }
        }

        return new WP_Error(
            'rest_forbidden',
            __( 'You are not allowed to edit any of these posts, so none were queued for SEO audit.', 'statute-seo' ),
            array( 'status' => rest_authorization_required_code() )
        );
    }

    /**
     * The unique post IDs of a request.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with post_ids.
     *
     * @return int[] Post IDs.
     */
    private function post_ids( WP_REST_Request $request ): array {
        return array_values( array_unique( array_filter( array_map( 'absint', (array) $request->get_param( 'post_ids' ) ) ) ) );
    }
}
