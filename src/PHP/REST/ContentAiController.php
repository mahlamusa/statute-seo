<?php
/**
 * Content AI REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Plugin;
use StatuteSeo\Services\ContentAiService;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST surface for the Content AI suggestions tab in the editor drawer.
 *
 * Routes are namespaced under `statute-seo/v1`. Permission is granted to any
 * user who can edit the target post; the Statute Cloud (not the plugin) is
 * responsible for credit accounting and rejecting unfunded requests.
 *
 * Each POST route returns one of two shapes:
 *   - 200 { cached: true, hash, data: {...} } when a cached result exists.
 *   - 202 { cached: false, hash, job_id, message } when an async job was queued.
 *
 * A queued job is then polled through `GET /ai/{tool}/status` until its
 * result is stored, so the result shows up without a second click. The
 * same route without a job ID reports the tool's latest job, so a panel
 * that opens again picks up a job that is still running. Cloud
 * errors go through {@see CloudErrorMapper} so the browser can open the
 * Connect or credits dialog.
 *
 * @since 1.0.0
 */
class ContentAiController {

    /**
     * REST namespace shared with every other Statute SEO controller.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Job type of each tool, keyed by the route segment.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const TOOL_TYPES = array(
        'generate-meta' => 'generate_meta',
        'keywords'      => 'suggest_keywords',
        'readability'   => 'analyze_readability',
    );

    /**
     * Register every /ai/* route.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $shared_args = array(
            'post_id'        => array(
                'type'              => 'integer',
                'required'          => true,
                'sanitize_callback' => 'absint',
            ),
            'post_title'     => array(
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => 'sanitize_text_field',
            ),
            'post_content'   => array(
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => 'wp_kses_post',
            ),
            'post_slug'      => array(
                'type'              => 'string',
                'required'          => false,
                'sanitize_callback' => array( $this, 'sanitize_slug' ),
            ),
            'focus_keywords' => array(
                'type'     => 'array',
                'required' => false,
                'items'    => array(
                    'type' => 'string',
                ),
            ),
            'force'          => array(
                'type'              => 'boolean',
                'required'          => false,
                'sanitize_callback' => 'rest_sanitize_boolean',
            ),
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/generate-meta',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'generate_meta' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $shared_args,
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/keywords',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'suggest_keywords' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $shared_args,
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/readability',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'analyze_readability' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $shared_args,
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/(?P<tool>generate-meta|keywords|readability)/status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'job_status' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_id' => $shared_args['post_id'],
                    'job_id'  => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'hash'    => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    /**
     * Permission callback — the user must be able to edit the target post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     *
     * @return bool True when the user can edit the post.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $post_id = (int) $request->get_param( 'post_id' );
        if ( $post_id < 1 ) {
            return false;
        }
        return current_user_can( 'edit_post', $post_id );
    }

    /**
     * POST /ai/generate-meta — produce SEO title and description suggestions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     *
     * @return WP_REST_Response
     */
    public function generate_meta( WP_REST_Request $request ): WP_REST_Response {
        return $this->dispatch( $request, 'generate_meta' );
    }

    /**
     * POST /ai/keywords — produce related/LSI/question keyword suggestions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     *
     * @return WP_REST_Response
     */
    public function suggest_keywords( WP_REST_Request $request ): WP_REST_Response {
        return $this->dispatch( $request, 'suggest_keywords' );
    }

    /**
     * POST /ai/readability — run readability analysis with paragraph suggestions.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     *
     * @return WP_REST_Response
     */
    public function analyze_readability( WP_REST_Request $request ): WP_REST_Response {
        return $this->dispatch( $request, 'analyze_readability' );
    }

    /**
     * GET /ai/{tool}/status — status of a queued suggestions job.
     *
     * Without a job ID it reports the tool's latest job for the post
     * instead, so the editor drawer can resume it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with tool, post_id and, for one job, job_id and hash.
     *
     * @return WP_REST_Response Status `queued`, `completed` (with `data`) or `failed` (with `message`); `idle` when no job ID was given and nothing is running or stored.
     */
    public function job_status( WP_REST_Request $request ): WP_REST_Response {
        $service = new ContentAiService( Plugin::get_instance()->get_cloud_api() );
        $type    = self::TOOL_TYPES[ (string) $request->get_param( 'tool' ) ] ?? '';
        $post_id = (int) $request->get_param( 'post_id' );
        $job_id  = (string) $request->get_param( 'job_id' );

        return new WP_REST_Response(
            '' === $job_id
                ? $service->latest_job( $type, $post_id )
                : $service->job_status( $type, $post_id, $job_id, (string) $request->get_param( 'hash' ) ),
            200
        );
    }

    /**
     * Dispatch the call to the matching service method and shape the response.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     * @param string          $method  Service method name (generate_meta | suggest_keywords | analyze_readability).
     *
     * @return WP_REST_Response
     */
    private function dispatch( WP_REST_Request $request, string $method ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        $service = new ContentAiService( Plugin::get_instance()->get_cloud_api() );

        $overrides = array();
        if ( $request->has_param( 'post_title' ) ) {
            $overrides['post_title'] = $request->get_param( 'post_title' );
        }
        if ( $request->has_param( 'post_content' ) ) {
            $overrides['post_content'] = $request->get_param( 'post_content' );
        }
        if ( $request->has_param( 'post_slug' ) ) {
            $overrides['post_slug'] = $request->get_param( 'post_slug' );
        }
        if ( $request->has_param( 'focus_keywords' ) ) {
            $overrides['focus_keywords'] = $request->get_param( 'focus_keywords' );
        }
        if ( $request->has_param( 'force' ) ) {
            $overrides['force'] = (bool) $request->get_param( 'force' );
        }

        $result = $service->{$method}( $post_id, $overrides );

        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        if ( ! empty( $result['cached'] ) ) {
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'cached'  => true,
                    'hash'    => $result['hash'],
                    'data'    => $result['data'],
                ),
                200
            );
        }

        $receipt = $result['receipt'];

        return new WP_REST_Response(
            array(
                'success' => true,
                'cached'  => false,
                'hash'    => $result['hash'],
                'queued'  => true,
                'job_id'  => $receipt->job_id,
                'message' => __( 'Suggestions queued. They appear here as soon as they are ready.', 'statute-seo' ),
            ),
            202
        );
    }

    /**
     * Sanitize a post-slug value for use as a REST API argument.
     *
     * @since 1.0.0
     *
     * @param mixed $slug Raw slug value from the request.
     *
     * @return string Sanitized slug.
     */
    public function sanitize_slug( $slug ): string {
        return sanitize_title( (string) $slug );
    }
}
