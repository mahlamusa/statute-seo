<?php
/**
 * Social image REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Cloud\OgImage\OgImageRequestBuilder;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Plugin;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes of the social image generator.
 *
 * - `POST statute-seo/v1/ai/og-image` generates the image of `post_id` and
 *   saves it into the Media Library: 200 `{ status: ready, attachment_id,
 *   url, width, height }`, or 202 `{ status: rendering, retry_after }` when
 *   the same request should be sent again later. For users who can edit the
 *   post and upload files.
 * - `GET statute-seo/v1/ai/og-image/defaults` returns the site-wide template,
 *   colours and logo, and whether the user may change them.
 * - `POST statute-seo/v1/ai/og-image/defaults` saves them (administrators).
 *
 * Cloud errors go through CloudErrorMapper so the browser opens the Connect,
 * credits or upgrade dialog.
 *
 * @since 1.0.0
 */
class OgImageController {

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
            '/ai/og-image',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'generate' ),
                'permission_callback' => array( $this, 'can_generate' ),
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
            '/ai/og-image/defaults',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_defaults' ),
                    'permission_callback' => array( $this, 'can_read_defaults' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_defaults' ),
                    'permission_callback' => array( $this, 'can_save_defaults' ),
                ),
            )
        );
    }

    /**
     * Whether the user may generate an image for the post.
     *
     * A user who may not is told who can, instead of the generic REST
     * not-allowed message.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return true|WP_Error True when the user can edit the post and upload files, else a 403 error saying who can.
     */
    public function can_generate( WP_REST_Request $request ): bool|WP_Error {
        $post_id = (int) $request->get_param( 'post_id' );
        if ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) && current_user_can( 'upload_files' ) ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            __( 'Only users who can edit this post and upload files can generate its social image. Ask an editor or a site administrator to generate it.', 'statute-seo' ),
            array( 'status' => rest_authorization_required_code() )
        );
    }

    /**
     * Whether the user may read the site defaults.
     *
     * @since 1.0.0
     *
     * @return bool True when the user can edit posts.
     */
    public function can_read_defaults(): bool {
        return current_user_can( 'edit_posts' );
    }

    /**
     * Whether the user may change the site defaults.
     *
     * @since 1.0.0
     *
     * @return bool True for administrators.
     */
    public function can_save_defaults(): bool {
        return current_user_can( 'manage_options' );
    }

    /**
     * Generate the social image of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 with the attachment, 202 while rendering, or the mapped error.
     */
    public function generate( WP_REST_Request $request ): WP_REST_Response {
        $result = $this->service()->generate( (int) $request->get_param( 'post_id' ) );

        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        return new WP_REST_Response( $result, OgImageService::RENDERING === $result['status'] ? 202 : 200 );
    }

    /**
     * The site defaults.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response Defaults plus `can_edit` and the template list.
     */
    public function get_defaults(): WP_REST_Response {
        return $this->defaults_response( ( new OgImageDefaults() )->get() );
    }

    /**
     * Save the site defaults.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with template, primary_color, secondary_color, logo_source and logo_url.
     *
     * @return WP_REST_Response The saved defaults.
     */
    public function save_defaults( WP_REST_Request $request ): WP_REST_Response {
        $params = $request->get_json_params();

        return $this->defaults_response( ( new OgImageDefaults() )->save( is_array( $params ) ? $params : array() ) );
    }

    /**
     * Response body of the defaults routes.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $defaults Defaults.
     *
     * @return WP_REST_Response Defaults plus `can_edit` and `templates`.
     */
    private function defaults_response( array $defaults ): WP_REST_Response {
        return new WP_REST_Response(
            array_merge(
                $defaults,
                array(
                    'can_edit'  => $this->can_save_defaults(),
                    'templates' => OgImageDefaults::TEMPLATES,
                )
            ),
            200
        );
    }

    /**
     * The generation service.
     *
     * @since 1.0.0
     *
     * @return OgImageService Service wired to the plugin API client.
     */
    protected function service(): OgImageService {
        return new OgImageService(
            Plugin::get_instance()->get_cloud_api(),
            new OgImageRequestBuilder(),
            new OgImageDefaults(),
            new OgImageMediaImporter()
        );
    }
}
