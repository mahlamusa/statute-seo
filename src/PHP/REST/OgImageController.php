<?php
/**
 * Social image REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\OgImage\OgImageAiBackground;
use StatuteSeo\Cloud\OgImage\OgImageBackground;
use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Cloud\OgImage\OgImageFields;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Plugin;
use StatuteSeo\Writing\ImageContextBuilder;
use StatuteSeo\Writing\ImageHouseStyle;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\ProductContext;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes of the social image generator.
 *
 * - `POST statute-seo/v1/ai/og-image` saves the `background` chosen for
 *   `post_id` (featured, ai or plain) and asks for its free social image:
 *   200 `{ status: ready, attachment_id, url, width, height, applied }` when
 *   Statute Cloud had it, else `{ status: queued, job_id, eta_seconds }`.
 * - `GET statute-seo/v1/ai/og-image?post_id=` returns the latest render
 *   (checking a queued one with Statute Cloud), the chosen background and the
 *   featured and AI background images, for the SEO panel to show and poll.
 * - `POST statute-seo/v1/ai/og-image/background` makes an AI background
 *   image for `post_id` (charged at the AI image price) and chooses it:
 *   200 `{ attachment_id, url }`. It spends site credits, so it also needs
 *   the Content Optimizer capability or `manage_options`, as AI images do.
 *   All three are for users who can edit the post and upload files.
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
        $post_id = array(
            'type'              => 'integer',
            'required'          => true,
            'sanitize_callback' => 'absint',
        );
        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/og-image',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_state' ),
                    'permission_callback' => array( $this, 'can_generate' ),
                    'args'                => array( 'post_id' => $post_id ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'generate' ),
                    'permission_callback' => array( $this, 'can_generate' ),
                    'args'                => array(
                        'post_id'    => $post_id,
                        'background' => array(
                            'type'     => 'string',
                            'required' => true,
                            'enum'     => OgImageBackground::CHOICES,
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/og-image/background',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'make_background' ),
                'permission_callback' => array( $this, 'can_make_background' ),
                'args'                => array( 'post_id' => $post_id ),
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
     * Whether the user may make a paid AI background for the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return true|WP_Error True when the user may generate the post's social image and use AI images, else a 403 error saying who can.
     */
    public function can_make_background( WP_REST_Request $request ): bool|WP_Error {
        $allowed = $this->can_generate( $request );
        if ( true === $allowed && ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) ) ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            __( 'Only users who can edit this post, upload files and use AI images can make a background image. Ask an editor or a site administrator to make it.', 'statute-seo' ),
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
     * Save the chosen background and ask for the social image of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 with the image or the queued render, or the mapped error.
     */
    public function generate( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        $this->background()->choose( $post_id, (string) $request->get_param( 'background' ) );

        $result = $this->service()->generate( $post_id );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * Make an AI background image for a post and choose it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 `{ attachment_id, url }`, or the mapped error.
     */
    public function make_background( WP_REST_Request $request ): WP_REST_Response {
        $result = $this->ai_background()->make( (int) $request->get_param( 'post_id' ) );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * The social image state of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response `{ render, background, featured_url, ai_background, fields }`: the latest render or null,
     *                          the chosen background, the featured image thumbnail URL (empty without one), the AI
     *                          background `{ attachment_id, url }` or null, and the saved Facebook and Twitter image
     *                          fields, which a render may have replaced.
     */
    public function get_state( WP_REST_Request $request ): WP_REST_Response {
        $post_id    = (int) $request->get_param( 'post_id' );
        $background = $this->background();
        $render     = $this->service()->check( $post_id );
        $ai_id      = $background->ai_attachment_id( $post_id );

        return new WP_REST_Response(
            array(
                'render'        => null === $render ? null : array_intersect_key( $render, array_flip( array( 'status', 'message', 'attachment_id', 'url' ) ) ),
                'background'    => $background->choice( $post_id ),
                'featured_url'  => (string) get_the_post_thumbnail_url( $post_id, 'medium' ),
                'ai_background' => $ai_id > 0 ? array(
                    'attachment_id' => $ai_id,
                    'url'           => (string) wp_get_attachment_image_url( $ai_id, 'medium' ),
                ) : null,
                'fields'        => $this->image_fields( $post_id ),
            ),
            200
        );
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
     * The saved Facebook and Twitter image fields of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, string> Field value by meta key.
     */
    private function image_fields( int $post_id ): array {
        $fields = array();
        foreach ( OgImageFields::FIELDS as $field ) {
            foreach ( $field as $key ) {
                $fields[ $key ] = (string) get_post_meta( $post_id, $key, true );
            }
        }

        return $fields;
    }

    /**
     * The generation service.
     *
     * @since 1.0.0
     *
     * @return OgImageService Service wired to the plugin API client.
     */
    protected function service(): OgImageService {
        return OgImageService::make();
    }

    /**
     * The per-post background choice.
     *
     * @since 1.0.0
     *
     * @return OgImageBackground Background choice.
     */
    protected function background(): OgImageBackground {
        return new OgImageBackground();
    }

    /**
     * The AI background maker.
     *
     * @since 1.0.0
     *
     * @return OgImageAiBackground Maker wired to the plugin API client.
     */
    protected function ai_background(): OgImageAiBackground {
        $api = Plugin::get_instance()->get_cloud_api();

        return new OgImageAiBackground( $api, new ImageSideloader( $api ), $this->background(), new ImageContextBuilder( new ProductContext() ), new ImageHouseStyle() );
    }
}
