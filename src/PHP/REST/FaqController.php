<?php
/**
 * FAQ generator REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\Faq\FaqRequestBuilder;
use StatuteSeo\Cloud\Faq\FaqService;
use StatuteSeo\Cloud\Faq\FaqStatus;
use StatuteSeo\Plugin;
use StatuteSeo\Services\ModuleRegistry;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes of the FAQ generator in the editor drawer AI tab.
 *
 * - `POST statute-seo/v1/ai/faq` queues a job for `post_id` (202 `{ job_id, status }`).
 * - `GET statute-seo/v1/ai/faq/<post_id>` returns the post's FAQ status, which
 *   the drawer polls until the pairs arrive.
 *
 * Open to users who can edit the post, while the Content AI module is on.
 * Cloud errors go through CloudErrorMapper so the drawer opens the right dialog.
 *
 * @since 1.0.0
 */
class FaqController {

    /**
     * REST namespace.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/faq',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'start' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/faq/(?P<post_id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'status' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );
    }

    /**
     * Allow users who can edit the post while the Content AI module is on.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return bool True when the user may use the FAQ generator on the post.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        if ( ! ModuleRegistry::is_enabled( 'content-ai' ) ) {
            return false;
        }
        $post_id = (int) $request->get_param( 'post_id' );
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Queue a FAQ job for a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 202 with the job ID, or the mapped error.
     */
    public function start( WP_REST_Request $request ): WP_REST_Response {
        $service = new FaqService( Plugin::get_instance()->get_cloud_api(), new FaqRequestBuilder() );
        $receipt = $service->start( (int) $request->get_param( 'post_id' ) );

        if ( is_wp_error( $receipt ) ) {
            return CloudErrorMapper::to_rest_response( $receipt );
        }

        return new WP_REST_Response(
            array(
                'job_id' => $receipt->job_id,
                'status' => FaqStatus::QUEUED,
            ),
            202
        );
    }

    /**
     * The post's latest FAQ status.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response Status (`status: none` when the generator never ran), with `faqs` once completed.
     */
    public function status( WP_REST_Request $request ): WP_REST_Response {
        $status = FaqStatus::get( (int) $request->get_param( 'post_id' ) );

        return new WP_REST_Response(
            null === $status ? array(
                'status' => 'none',
                'faqs'   => array(),
            ) : $status,
            200
        );
    }
}
