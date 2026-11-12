<?php
/**
 * Keyword research REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use StatuteSeo\Plugin;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/keyword-research`: start a run and read the current user's latest run.
 *
 * - `POST` `{ seed, source }` starts a run and returns 202 with the record
 *   (status `pending`, or `completed` when the cloud answered from cache).
 * - `GET` returns the record; the keyword research panel polls it until the
 *   status is `completed` or `failed`.
 *
 * Cloud errors come back through {@see CloudErrorMapper} so the panel can
 * open the Connect or credits dialog. A run spends site credits without a
 * post to check edit rights against, so it needs the Content Optimizer
 * capability or `manage_options`, like the bulk meta tool.
 *
 * @since 1.0.0
 */
class KeywordResearchController {

    /**
     * Register the route.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/keyword-research',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_results' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'start' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'seed'   => array(
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'source' => array(
                            'type'    => 'string',
                            'default' => KeywordResearchService::SOURCE_AI,
                            'enum'    => array( KeywordResearchService::SOURCE_AI, KeywordResearchService::SOURCE_DATAFORSEO ),
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Whether the current user may use keyword research.
     *
     * @since 1.0.0
     *
     * @return bool True when the user has the Content Optimizer capability or can manage options.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Return the current user's latest run.
     *
     * A pending run whose pending job is gone reads as failed.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response The record.
     */
    public function get_results(): WP_REST_Response {
        return new WP_REST_Response( UserJobStatus::present( KeywordResearchStore::get( get_current_user_id() ) ), 200 );
    }

    /**
     * Start a run for the current user.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `seed` and `source`.
     *
     * @return WP_REST_Response 202 with the record, or the mapped cloud error.
     */
    public function start( WP_REST_Request $request ): WP_REST_Response {
        $service = new KeywordResearchService( Plugin::get_instance()->get_cloud_api() );
        $record  = $service->start(
            get_current_user_id(),
            (string) $request->get_param( 'seed' ),
            (string) $request->get_param( 'source' )
        );

        if ( is_wp_error( $record ) ) {
            return CloudErrorMapper::to_rest_response( $record );
        }

        return new WP_REST_Response( $record, 202 );
    }
}
