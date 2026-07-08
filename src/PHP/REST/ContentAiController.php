<?php
/**
 * Content AI REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Plugin;
use StatuteSeo\Services\ContentAiService;
use StatuteSeo\Services\ModuleRegistry;
use WP_Error;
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
 * Each route returns one of two shapes:
 *   - 200 { cached: true, hash, data: {...} } when a cached result exists.
 *   - 202 { cached: false, hash, job_id, message } when an async job was queued.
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
    }

    /**
     * Permission callback — module must be enabled and the user must be able
     * to edit the target post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming REST request.
     *
     * @return bool True when the module is enabled and the user can edit the post.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        if ( ! ModuleRegistry::is_enabled( 'content-ai' ) ) {
            return false;
        }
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
            return $this->error_response( $result );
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
                'message' => __( 'Suggestions queued. Re-click in a few seconds to load the cached result.', 'statute-seo' ),
            ),
            202
        );
    }

    /**
     * Convert a WP_Error from the service into an HTTP response.
     *
     * Error data with an explicit `status` key wins; otherwise the code is
     * looked up in {@see ERROR_STATUS_MAP}. Unknown codes default to 400.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Service error.
     *
     * @return WP_REST_Response
     */
    private function error_response( WP_Error $error ): WP_REST_Response {
        $code = $error->get_error_code();
        $data = $error->get_error_data();

        if ( is_array( $data ) && isset( $data['status'] ) ) {
            $status = (int) $data['status'];
        } else {
            $status = self::ERROR_STATUS_MAP[ $code ] ?? 400;
        }

        return new WP_REST_Response(
            array(
                'success' => false,
                'code'    => $code,
                'message' => $error->get_error_message(),
            ),
            $status
        );
    }

    /**
     * Map of WP_Error codes returned by the service to HTTP status codes.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const ERROR_STATUS_MAP = array(
        'cloud_unreachable' => 503,
        'not_connected'     => 503,
        'upgrade_required'  => 426,
        'post_not_found'    => 404,
        // ApiClient::request() uses 'api_error' for all >=400 responses that are
        // not 401 / 426 / 5xx. The data['status'] field carries the real HTTP status
        // and is checked first in error_response(). This entry is the fallback for
        // callers that use the map directly or when structured data is absent.
        'api_error'         => 400,
        // ApiClient::request() emits 'invalid_response' when the cloud returns a
        // non-JSON body on an otherwise successful status. 502 (Bad Gateway) is
        // the correct semantic: valid transport, garbled upstream payload.
        'invalid_response'  => 502,
    );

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
