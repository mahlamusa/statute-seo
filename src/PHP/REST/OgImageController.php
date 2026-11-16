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
use StatuteSeo\Cloud\OgImage\OgImagePreviewService;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Cloud\OgImage\OgImageTemplate;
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
 * - `POST statute-seo/v1/ai/og-image` asks for a free preview of the social
 *   image of `post_id` over a `background` (featured, ai or plain) with a
 *   `template` (gradient, minimal or overlay): 200 `{ status: ready, url,
 *   background, template }` when Statute Cloud had it, else `{ status: queued,
 *   job_id, eta_seconds }`. Nothing else is saved for the post.
 * - `POST statute-seo/v1/ai/og-image/use` saves the ready preview of
 *   `post_id` into the Media Library, sets it as the Facebook and Twitter
 *   image and saves its background and template for the post: 200 `{ status:
 *   ready, attachment_id, url, width, height, applied }`.
 * - `POST statute-seo/v1/ai/og-image/discard` drops the preview of `post_id`.
 * - `GET statute-seo/v1/ai/og-image?post_id=` returns the preview and the
 *   latest render the post uses (checking queued ones with Statute Cloud),
 *   the saved background and template, and the featured and AI background
 *   images, for the SEO panel to show and poll.
 * - `POST statute-seo/v1/ai/og-image/background` makes an AI background
 *   image for `post_id` (charged at the AI image price) and keeps it:
 *   200 `{ attachment_id, url }`. It spends site credits, so it also needs
 *   the Content Optimizer capability or `manage_options`, as AI images do.
 *   All these are for users who can edit the post and upload files.
 * - `GET statute-seo/v1/ai/og-image/defaults` returns the site-wide template,
 *   colours and logo, and whether the user may change them.
 * - `POST statute-seo/v1/ai/og-image/defaults` saves them (users with the
 *   Statute SEO settings capability or `manage_options`, like the other AI
 *   settings).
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
                    'callback'            => array( $this, 'preview' ),
                    'permission_callback' => array( $this, 'can_generate' ),
                    'args'                => array(
                        'post_id'    => $post_id,
                        'background' => array(
                            'type'     => 'string',
                            'required' => true,
                            'enum'     => OgImageBackground::CHOICES,
                        ),
                        'template'   => array(
                            'type'     => 'string',
                            'required' => true,
                            'enum'     => OgImageTemplate::CHOICES,
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/og-image/use',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'use_preview' ),
                'permission_callback' => array( $this, 'can_generate' ),
                'args'                => array( 'post_id' => $post_id ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/ai/og-image/discard',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'discard_preview' ),
                'permission_callback' => array( $this, 'can_generate' ),
                'args'                => array( 'post_id' => $post_id ),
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
     * Uses the same permission as the other AI settings, which are saved
     * through the settings route.
     *
     * @since 1.0.0
     *
     * @return bool True when the user has the Statute SEO settings capability or `manage_options`.
     */
    public function can_save_defaults(): bool {
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * Ask for a preview of the social image of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 with the preview or the queued render, or the mapped error.
     */
    public function preview( WP_REST_Request $request ): WP_REST_Response {
        return $this->respond(
            $this->previews()->preview(
                (int) $request->get_param( 'post_id' ),
                (string) $request->get_param( 'background' ),
                (string) $request->get_param( 'template' )
            )
        );
    }

    /**
     * Use the preview of a post as its Facebook and Twitter image.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 with the image in the Media Library, or the mapped error.
     */
    public function use_preview( WP_REST_Request $request ): WP_REST_Response {
        return $this->respond( $this->previews()->use_preview( (int) $request->get_param( 'post_id' ) ) );
    }

    /**
     * Drop the preview of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 `{ discarded: true }`.
     */
    public function discard_preview( WP_REST_Request $request ): WP_REST_Response {
        $this->previews()->discard( (int) $request->get_param( 'post_id' ) );

        return new WP_REST_Response( array( 'discarded' => true ), 200 );
    }

    /**
     * A service result as a REST response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|WP_Error $result Service result.
     *
     * @return WP_REST_Response 200 with the result, or the mapped error.
     */
    private function respond( array|WP_Error $result ): WP_REST_Response {
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * Make an AI background image for a post and keep it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response 200 `{ attachment_id, url }`, or the mapped error.
     */
    public function make_background( WP_REST_Request $request ): WP_REST_Response {
        return $this->respond( $this->ai_background()->make( (int) $request->get_param( 'post_id' ) ) );
    }

    /**
     * The social image state of a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Incoming request.
     *
     * @return WP_REST_Response `{ preview, render, background, template, site_template, featured_url, ai_background, fields, chosen }`:
     *                          the preview or null, the latest render the post uses or null, the saved background and
     *                          template, the site template, the featured image thumbnail URL (empty without one), the
     *                          newest AI background `{ attachment_id, url }` or null, the saved Facebook and Twitter image fields
     *                          (a render may have replaced them) and the networks whose image the owner set.
     */
    public function get_state( WP_REST_Request $request ): WP_REST_Response {
        $post_id    = (int) $request->get_param( 'post_id' );
        $background = $this->background();
        $template   = $this->template();
        $preview    = $this->previews()->check( $post_id );
        $render     = $this->service()->check( $post_id );
        $ai_id      = $background->newest_ai_attachment_id( $post_id );
        $choice     = $background->choice( $post_id );

        return new WP_REST_Response(
            array(
                'preview'       => null === $preview ? null : array_intersect_key( $preview, array_flip( array( 'status', 'message', 'url', 'background', 'template' ) ) ),
                'render'        => null === $render ? null : array_intersect_key( $render, array_flip( array( 'status', 'message', 'attachment_id', 'url' ) ) ),
                'background'    => $choice,
                'template'      => $template->choice( $post_id, $background->attachment_id( $post_id, $choice ) > 0 ),
                'site_template' => $template->default_template( false ),
                'featured_url'  => (string) get_the_post_thumbnail_url( $post_id, 'medium' ),
                'ai_background' => $ai_id > 0 ? array(
                    'attachment_id' => $ai_id,
                    'url'           => (string) wp_get_attachment_image_url( $ai_id, 'medium' ),
                ) : null,
                'fields'        => $this->image_fields( $post_id ),
                'chosen'        => $this->fields()->chosen_networks( $post_id ),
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
     * The preview service.
     *
     * @since 1.0.0
     *
     * @return OgImagePreviewService Service wired to the plugin API client.
     */
    protected function previews(): OgImagePreviewService {
        return OgImagePreviewService::make();
    }

    /**
     * The per-post template choice.
     *
     * @since 1.0.0
     *
     * @return OgImageTemplate Template choice.
     */
    protected function template(): OgImageTemplate {
        return new OgImageTemplate( new OgImageDefaults() );
    }

    /**
     * The post's Facebook and Twitter image fields.
     *
     * @since 1.0.0
     *
     * @return OgImageFields Image fields.
     */
    protected function fields(): OgImageFields {
        return new OgImageFields();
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
