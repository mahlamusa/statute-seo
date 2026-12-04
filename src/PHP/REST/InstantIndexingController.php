<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Services\SiteWideAccess;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for Instant Indexing (IndexNow).
 *
 * @since 1.0.0
 */
class InstantIndexingController {

    /**
     * IndexNow service instance.
     *
     * @var IndexNowService
     */
    private $service;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->service = new IndexNowService();
    }

    /**
     * Register all instant indexing routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/instant-indexing/submit',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'submit_urls' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
                'args'                => array(
                    'urls' => array(
                        'required'          => true,
                        'type'              => 'array',
                        'items'             => array( 'type' => 'string' ),
                        'sanitize_callback' => function ( $urls ) {
                            return array_map( 'esc_url_raw', array_map( 'trim', (array) $urls ) );
                        },
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/instant-indexing/history',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_history' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'filter'   => array(
                        'type'              => 'string',
                        'default'           => 'all',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'page'     => array(
                        'type'    => 'integer',
                        'default' => 1,
                    ),
                    'per_page' => array(
                        'type'    => 'integer',
                        'default' => 20,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/instant-indexing/clear-history',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'clear_history' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/instant-indexing/regenerate-key',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'regenerate_key' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/instant-indexing/check-key',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'check_key' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Submit URLs to IndexNow.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function submit_urls( WP_REST_Request $request ): WP_REST_Response {
        $urls    = $request->get_param( 'urls' );
        $results = $this->service->submit_urls( $urls, 'manual' );

        if ( empty( $results ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'No valid URLs to submit. URLs must belong to this site.', 'statute-seo' ),
                    'results' => array(),
                ),
                400
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'results' => $results,
            ),
            200
        );
    }

    /**
     * Get submission history.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_history( WP_REST_Request $request ): WP_REST_Response {
        $filter   = $request->get_param( 'filter' );
        $page     = $request->get_param( 'page' );
        $per_page = $request->get_param( 'per_page' );

        $data = $this->service->get_history( $filter, $page, $per_page );

        return new WP_REST_Response( $data, 200 );
    }

    /**
     * Clear all submission history.
     *
     * @return WP_REST_Response
     */
    public function clear_history(): WP_REST_Response {
        $this->service->clear_history();

        return new WP_REST_Response(
            array( 'success' => true ),
            200
        );
    }

    /**
     * Regenerate the IndexNow API key.
     *
     * @return WP_REST_Response
     */
    public function regenerate_key(): WP_REST_Response {
        $new_key = $this->service->regenerate_key();

        return new WP_REST_Response(
            array(
                'success'      => true,
                'api_key'      => $new_key,
                'key_location' => home_url( '/' . $new_key . '.txt' ),
            ),
            200
        );
    }

    /**
     * Check if the key verification file is accessible.
     *
     * @return WP_REST_Response
     */
    public function check_key(): WP_REST_Response {
        $result = $this->service->check_key_file();

        return new WP_REST_Response(
            array(
                'success'     => 200 === $result['status_code'],
                'status_code' => $result['status_code'],
                'url'         => $result['url'],
            ),
            200
        );
    }

    /**
     * Permission check for the read routes: the Settings capability or manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user may read the submission history and key status.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * Permission check for submitting URLs, clearing the history and regenerating the key: manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user can manage options.
     */
    public function check_write_permission(): bool {
        return SiteWideAccess::can_manage();
    }
}
