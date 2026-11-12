<?php
/**
 * Site Auditor cloud audit REST endpoints.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudAuditTool;
use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\SiteCloudAudit;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/site-audit/cloud`: read and start the site-level cloud audit.
 *
 * GET returns the latest run's state and the stored result; POST submits a
 * new cloud audit. Cloud errors use the cloud error mapper body so the Site
 * Auditor opens the Connect or credits dialog. Open to the users who can see
 * the Site Auditor page and the cloud audit tool card.
 *
 * @since 1.0.0
 */
class CloudAuditController {

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/site-audit/cloud',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_state' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'start' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );
    }

    /**
     * Whether the current user may read and start the cloud audit.
     *
     * Uses the capability of the cloud audit tool card, which is also the
     * one the Site Auditor submenu needs.
     *
     * @since 1.0.0
     *
     * @return bool True when the user has the cloud audit capability.
     */
    public function check_permission(): bool {
        return current_user_can( CloudAuditTool::CAPABILITY );
    }

    /**
     * Return the latest run's state and the stored result.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response State.
     */
    public function get_state(): WP_REST_Response {
        return new WP_REST_Response( SiteCloudAudit::create()->state(), 200 );
    }

    /**
     * Submit a site-level cloud audit.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response State with HTTP 202, or the mapped cloud error.
     */
    public function start(): WP_REST_Response {
        $state = SiteCloudAudit::create()->start();
        if ( is_wp_error( $state ) ) {
            return CloudErrorMapper::to_rest_response( $state );
        }

        return new WP_REST_Response( $state, 202 );
    }
}
