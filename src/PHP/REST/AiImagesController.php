<?php
/**
 * AI images REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use WP_Error;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/images`: the routes the AI images feature fills in.
 *
 * `POST /images/generate` and `POST /images/sideload` exist so the editor
 * script has a stable contract to call; until the images feature ships they
 * answer 501 `not_implemented`. The AI images feature replaces the two
 * callbacks and keeps the routes, permissions and the JavaScript client.
 *
 * @since 1.0.0
 */
class AiImagesController {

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
                    'callback'            => array( $this, 'not_implemented' ),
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
     * Answer that AI images are not available yet.
     *
     * @since 1.0.0
     *
     * @return WP_Error 501 `not_implemented`.
     */
    public function not_implemented(): WP_Error {
        return new WP_Error( 'not_implemented', __( 'AI images are not available yet.', 'statute-seo' ), array( 'status' => 501 ) );
    }
}
