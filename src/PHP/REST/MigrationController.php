<?php
namespace SeoMaestro\REST;

use SeoMaestro\Services\MigrationService;
use SeoMaestro\Jobs\MigratePluginDataJob;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints for detecting and running SEO plugin migrations.
 */
class MigrationController {

    /**
     * Register migrations routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/migrations/detect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'detect' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/migrations/start',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'start' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'plugin_key' => array(
                        'type'     => 'string',
                        'required' => true,
                    ),
                ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/migrations/status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'status' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Detect installed SEO plugins that can be migrated.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function detect( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $plugins = MigrationService::detect_installed_plugins();
        return new WP_REST_Response( array( 'plugins' => $plugins ), 200 );
    }

    /**
     * Start migration from a plugin (by plugin_key).
     *
     * @param WP_REST_Request $request Request with plugin_key in body.
     * @return WP_REST_Response
     */
    public function start( WP_REST_Request $request ) {
        $plugin_key = $request->get_param( 'plugin_key' );
        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'seo_maestro_migrate_plugin', array( $plugin_key ) );
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'message' => 'Migration queued',
                ),
                202
            );
        }
        MigratePluginDataJob::execute( $plugin_key );
        $history = get_option( 'seo_maestro_migration_history', array() );
        return new WP_REST_Response(
            array(
                'success' => true,
                'history' => array_slice( $history, -5 ),
            ),
            200
        );
    }

    /**
     * Return migration history.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function status( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $history = get_option( 'seo_maestro_migration_history', array() );
        return new WP_REST_Response( array( 'history' => $history ), 200 );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'seo_maestro_settings' ) || current_user_can( 'manage_options' );
    }
}
