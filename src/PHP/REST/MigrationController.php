<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\MigrationService;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\MigratePluginDataJob;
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
            'statute-seo/v1',
            '/migrations/detect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'detect' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'force' => array(
                        'type'     => 'boolean',
                        'required' => false,
                        'default'  => false,
                    ),
                ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/migrations/start',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'start' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'plugin_key'       => array(
                        'type'     => 'string',
                        'required' => true,
                    ),
                    'migrate_data'     => array(
                        'type'     => 'boolean',
                        'required' => false,
                        'default'  => true,
                    ),
                    'migrate_settings' => array(
                        'type'     => 'boolean',
                        'required' => false,
                        'default'  => true,
                    ),
                ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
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
     * @since 1.0.0 Accepts a `force` flag that bypasses the detection transient (spec 043).
     *
     * @param WP_REST_Request $request Request, optionally carrying a `force` boolean.
     *
     * @return WP_REST_Response
     */
    public function detect( WP_REST_Request $request ) {
        $force   = (bool) $request->get_param( 'force' );
        $plugins = MigrationService::detect_installed_plugins( $force );
        return new WP_REST_Response( array( 'plugins' => $plugins ), 200 );
    }

    /**
     * Start migration from a plugin (by plugin_key).
     *
     * @since 1.0.0 Added migrate_data and migrate_settings params (spec 043).
     *
     * @param WP_REST_Request $request Request with plugin_key (required) and optional migrate_data / migrate_settings flags.
     *
     * @return WP_REST_Response
     */
    public function start( WP_REST_Request $request ) {
        $plugin_key       = (string) $request->get_param( 'plugin_key' );
        $migrate_data     = (bool) $request->get_param( 'migrate_data' );
        $migrate_settings = (bool) $request->get_param( 'migrate_settings' );

        JobDispatcher::async( new MigratePluginDataJob( $plugin_key, $migrate_data, $migrate_settings ) );
        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => 'Migration queued',
            ),
            202
        );
    }

    /**
     * Return migration history.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function status( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $history = get_option( 'statute_seo_migration_history', array() );
        return new WP_REST_Response( array( 'history' => $history ), 200 );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }
}
