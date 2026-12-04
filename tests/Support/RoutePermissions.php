<?php
/**
 * Test helper that checks REST route permissions as different users.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Support;

use Brain\Monkey\Functions;
use WP_REST_Request;

/**
 * Registers a controller's routes and runs their permission callbacks as an
 * editor, a non-admin holding every Statute SEO capability, or an admin.
 *
 * The callbacks are taken from what the controller passed to
 * register_rest_route(), so a test also proves the route is wired to them.
 *
 * @since 1.0.0
 */
trait RoutePermissions {

    /**
     * The Statute SEO capabilities editors get by default (see CapabilityManager).
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private static $editor_caps = array(
        'statute_seo_dashboard',
        'statute_seo_optimizer',
        'statute_seo_site_auditor',
        'statute_seo_status_tools',
    );

    /**
     * Every capability the Role Manager can hand out, Settings included.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private static $delegated_caps = array(
        'statute_seo_dashboard',
        'statute_seo_optimizer',
        'statute_seo_site_auditor',
        'statute_seo_status_tools',
        'statute_seo_role_manager',
        'statute_seo_settings',
        'statute_seo_ai_templates',
    );

    /**
     * Stub current_user_can() for one kind of user.
     *
     * @since 1.0.0
     *
     * @param string $persona `editor`, `settings` (a non-admin with every Statute SEO capability) or `admin`.
     *
     * @return void
     */
    protected function act_as( string $persona ): void {
        $caps = array(
            'editor'   => self::$editor_caps,
            'settings' => self::$delegated_caps,
            'admin'    => array_merge( self::$delegated_caps, array( 'manage_options' ) ),
        )[ $persona ];

        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( $caps ) {
                return in_array( $cap, $caps, true );
            }
        );
    }

    /**
     * Register a controller's routes and collect their handlers.
     *
     * @since 1.0.0
     *
     * @param object $controller Controller with a register_routes() method.
     *
     * @return array<string, array<string, mixed>> Handler args keyed by "METHOD /route".
     */
    protected function routes_of( $controller ): array {
        $routes = array();
        Functions\when( 'register_rest_route' )->alias(
            static function ( $route_namespace, $route, $args ) use ( &$routes ) {
                $handlers = isset( $args['methods'] ) ? array( $args ) : $args;
                foreach ( $handlers as $handler ) {
                    $routes[ $handler['methods'] . ' ' . $route ] = $handler;
                }
                return true;
            }
        );

        $controller->register_routes();

        return $routes;
    }

    /**
     * Run the permission callback of one route.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $routes  Routes from routes_of().
     * @param string                              $key     "METHOD /route".
     * @param array<string, mixed>                $params  Request params, also sent as the JSON body.
     *
     * @return bool Whether the route lets the current user in.
     */
    protected function allowed( array $routes, string $key, array $params = array() ): bool {
        $this->assertArrayHasKey( $key, $routes );

        $request = new WP_REST_Request();
        foreach ( $params as $name => $value ) {
            $request->set_param( $name, $value );
        }
        $request->set_json_params( $params );
        $request->set_header( 'x_wp_nonce', 'valid-nonce' );

        return true === call_user_func( $routes[ $key ]['permission_callback'], $request );
    }
}
