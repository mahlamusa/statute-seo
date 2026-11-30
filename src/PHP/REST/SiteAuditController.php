<?php
namespace StatuteSeo\REST;

use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Services\SiteHealthAccess;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for site-wide SEO audit.
 */
class SiteAuditController {

    /**
     * Site-wide audit engine instance.
     *
     * @since 1.0.0
     *
     * @var SiteAuditEngine
     */
    private $service;

    /**
     * Constructor — instantiates the site-wide audit engine.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->service = new SiteAuditEngine();
    }

    /**
     * Register routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/site-audit/run',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'run_audit' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/site-audit/results',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_results' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/site-audit/status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_status' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/site-audit/process-next',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'process_next_batch' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/site-audit/cancel',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cancel_audit' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Start a site-wide audit.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function run_audit( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
        unset( $request );
        $result = $this->service->start_audit();
        $code   = $result['success'] ? 202 : 409;
        return new WP_REST_Response( $result, $code );
    }

    /**
     * Get latest audit results.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_results( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
        unset( $request );
        return new WP_REST_Response( $this->service->get_results(), 200 );
    }

    /**
     * Get current audit status / progress.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_status( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
        unset( $request );
        return new WP_REST_Response( $this->service->get_status(), 200 );
    }

    /**
     * Process the next batch synchronously and return updated status.
     * Called by the frontend polling loop to advance the audit without relying on wp-cron.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function process_next_batch( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
        unset( $request );
        $status = $this->service->get_status();

        if ( 'running' !== $status['state'] ) {
            return new WP_REST_Response( $status, 200 );
        }

        $completed = (int) $status['completed'];
        $total     = (int) $status['total'];

        try {
            if ( $completed < $total ) {
                $this->service->process_batch( $completed, 5 );
            } else {
                // All posts processed but state still running - force finalize.
                $this->service->process_batch( $completed, 5 );
            }
        } catch ( Throwable $e ) {
            return new WP_REST_Response(
                array(
                    'state'   => 'error',
                    'message' => $e->getMessage(),
                ),
                200
            );
        }

        return new WP_REST_Response( $this->service->get_status(), 200 );
    }

    /**
     * Cancel a running audit.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function cancel_audit( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
        unset( $request );
        $result = $this->service->cancel_audit();
        $code   = $result['success'] ? 200 : 409;
        return new WP_REST_Response( $result, $code );
    }

    /**
     * Permission callback: the Site Auditor capability or manage_options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object.
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST permission_callback signature.
        unset( $_request );
        return SiteHealthAccess::can_audit_site();
    }
}
