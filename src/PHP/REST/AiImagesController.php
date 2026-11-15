<?php
/**
 * AI images REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Writing\ImageGenerateRequest;
use StatuteSeo\Writing\ImageGenerator;
use StatuteSeo\Writing\ImageSideloader;
use StatuteSeo\Writing\ImageSideloadRequest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/images`: generate AI image options and add the chosen one to the Media Library.
 *
 * - `POST /images/generate` with `{ prompt, style, aspect_ratio, count, post_id? }`
 *   answers `{ run_id, images: [{ id, url, mime, width, height, alt }],
 *   expires_at, requested, generated, refused, failed, credits_charged,
 *   credit_balance, history_id }`. The URLs are Statute Cloud's signed
 *   preview URLs, valid for 15 minutes; nothing is downloaded yet.
 * - `POST /images/sideload` with `{ url, alt, title?, prompt, post_id? }` for
 *   the one option the user chose answers the attachment
 *   `{ id, url, alt, title }`.
 *
 * Used by the media modal Generate with AI tab, the drawer Write tab Image
 * tool and the article wizard's Images step.
 *
 * @since 1.0.0
 */
class AiImagesController {

    /**
     * Error codes the image services raise, answered as they are.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const OWN_ERRORS = array(
        'invalid_image_request',
        'invalid_image',
        'rest_forbidden',
        ImageGenerator::UNAVAILABLE,
        'image_refused',
        'image_failed',
        'image_timeout',
        'provider_unavailable',
        'rate_limited',
        'image_host_rejected',
        'image_expired',
        'image_not_found',
        'image_download_failed',
        'image_too_large',
        'image_type_rejected',
    );

    /**
     * Generation request validator.
     *
     * @since 1.0.0
     *
     * @var ImageGenerateRequest
     */
    private ImageGenerateRequest $generate_requests;

    /**
     * Sideload request validator.
     *
     * @since 1.0.0
     *
     * @var ImageSideloadRequest
     */
    private ImageSideloadRequest $sideload_requests;

    /**
     * Image generator.
     *
     * @since 1.0.0
     *
     * @var ImageGenerator
     */
    private ImageGenerator $generator;

    /**
     * Image sideloader.
     *
     * @since 1.0.0
     *
     * @var ImageSideloader
     */
    private ImageSideloader $sideloader;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ImageGenerateRequest $generate_requests Generation request validator.
     * @param ImageSideloadRequest $sideload_requests Sideload request validator.
     * @param ImageGenerator       $generator         Image generator.
     * @param ImageSideloader      $sideloader        Image sideloader.
     */
    public function __construct( ImageGenerateRequest $generate_requests, ImageSideloadRequest $sideload_requests, ImageGenerator $generator, ImageSideloader $sideloader ) {
        $this->generate_requests = $generate_requests;
        $this->sideload_requests = $sideload_requests;
        $this->generator         = $generator;
        $this->sideloader        = $sideloader;
    }

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        foreach ( array( 'generate', 'sideload' ) as $route ) {
            register_rest_route(
                'statute-seo/v1',
                '/images/' . $route,
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, $route ),
                    'permission_callback' => array( $this, 'check_permission' ),
                )
            );
        }
    }

    /**
     * Whether the current user may generate images.
     *
     * Spends site credits and adds to the Media Library, so it needs the
     * Content Optimizer capability or `manage_options`, and the right to upload.
     *
     * @since 1.0.0
     *
     * @return bool True when allowed.
     */
    public function check_permission(): bool {
        return ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) ) && current_user_can( 'upload_files' );
    }

    /**
     * Generate image options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `prompt`, `style`, `aspect_ratio`, `count` and optional `post_id`.
     *
     * @return WP_REST_Response 200 with the options, or the error.
     */
    public function generate( WP_REST_Request $request ): WP_REST_Response {
        $clean = $this->generate_requests->clean( (array) $request->get_json_params() );
        if ( is_wp_error( $clean ) ) {
            return $this->error( $clean );
        }

        $result = $this->generator->generate( $clean, get_current_user_id() );

        return is_wp_error( $result ) ? $this->error( $result ) : new WP_REST_Response( $result, 200 );
    }

    /**
     * Add the chosen image to the Media Library.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `url`, `alt`, optional `title`, `prompt` and optional `post_id`.
     *
     * @return WP_REST_Response 201 with the attachment, or the error.
     */
    public function sideload( WP_REST_Request $request ): WP_REST_Response {
        $clean = $this->sideload_requests->clean( (array) $request->get_json_params() );
        if ( is_wp_error( $clean ) ) {
            return $this->error( $clean );
        }

        $attachment_id = $this->sideloader->sideload( $clean );
        if ( is_wp_error( $attachment_id ) ) {
            return $this->error( $attachment_id );
        }

        return new WP_REST_Response(
            array(
                'id'    => $attachment_id,
                'url'   => (string) wp_get_attachment_url( $attachment_id ),
                'alt'   => $clean['alt'],
                'title' => $clean['title'],
            ),
            201
        );
    }

    /**
     * Answer an error.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error.
     *
     * @return WP_REST_Response The error body with its status.
     */
    private function error( WP_Error $error ): WP_REST_Response {
        if ( ! in_array( $error->get_error_code(), self::OWN_ERRORS, true ) ) {
            return CloudErrorMapper::to_rest_response( $error );
        }

        $data   = $error->get_error_data();
        $status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

        return new WP_REST_Response(
            array(
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
            ),
            $status > 0 ? $status : 400
        );
    }
}
