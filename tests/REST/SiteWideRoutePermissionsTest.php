<?php
/**
 * Tests that redirects, migrations, robots.txt, settings, Search Console,
 * instant indexing and role changes need manage_options.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\GscController;
use StatuteSeo\REST\ImportExportController;
use StatuteSeo\REST\InstantIndexingController;
use StatuteSeo\REST\MigrationController;
use StatuteSeo\REST\ModulesController;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\REST\OgImageController;
use StatuteSeo\REST\RedirectionsController;
use StatuteSeo\REST\RobotsTxtController;
use StatuteSeo\REST\RoleManagerController;
use StatuteSeo\REST\ScheduledActionsController;
use StatuteSeo\REST\SettingsController;
use StatuteSeo\Tests\Support\RoutePermissions;

/**
 * Runs the permission callback of each affected route as an editor, a
 * non-admin with every Statute SEO capability, and an admin.
 *
 * @since 1.0.0
 */
class SiteWideRoutePermissionsTest extends TestCase {

    use RoutePermissions;

    /**
     * Set up Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );
        // The import and export routes also check the REST nonce the helper sends.
        Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Routes with who may use them.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, bool>}>
     */
    public static function routes(): array {
        $admin_only   = array(
            'editor'   => false,
            'settings' => false,
            'admin'    => true,
        );
        $status_tools = array(
            'editor'   => true,
            'settings' => true,
            'admin'    => true,
        );
        $settings_cap = array(
            'editor'   => false,
            'settings' => true,
            'admin'    => true,
        );

        return array(
            'redirections list'             => array( RedirectionsController::class, 'GET /redirections', array(), $admin_only ),
            'redirections create'           => array( RedirectionsController::class, 'POST /redirections', array(), $admin_only ),
            'redirections import'           => array( RedirectionsController::class, 'POST /redirections/import', array(), $admin_only ),
            '404 redirect'                  => array( Monitor404Controller::class, 'POST /404-monitor/redirect', array(), $admin_only ),
            '404 promote'                   => array( Monitor404Controller::class, 'POST /404-monitor/(?P<id>\d+)/promote-to-redirect', array(), $admin_only ),
            '404 bulk redirect'             => array( Monitor404Controller::class, 'POST /404-monitor/bulk', array( 'action' => 'redirect' ), $admin_only ),
            '404 bulk unknown action'       => array( Monitor404Controller::class, 'POST /404-monitor/bulk', array( 'action' => 'promote' ), $admin_only ),
            '404 bulk without action'       => array( Monitor404Controller::class, 'POST /404-monitor/bulk', array(), $admin_only ),
            '404 bulk ignore'               => array( Monitor404Controller::class, 'POST /404-monitor/bulk', array( 'action' => 'ignore' ), $status_tools ),
            '404 bulk delete'               => array( Monitor404Controller::class, 'POST /404-monitor/bulk', array( 'action' => 'delete' ), $status_tools ),
            '404 logs'                      => array( Monitor404Controller::class, 'GET /404-monitor/logs', array(), $status_tools ),
            '404 ignore'                    => array( Monitor404Controller::class, 'POST /404-monitor/ignore', array(), $status_tools ),
            '404 delete'                    => array( Monitor404Controller::class, 'DELETE /404-monitor/logs/(?P<id>\d+)', array(), $status_tools ),
            'migration start'               => array( MigrationController::class, 'POST /migrations/start', array(), $admin_only ),
            'migration detect'              => array(
                MigrationController::class,
                'POST /migrations/detect',
                array(),
                array(
                    'editor'   => false,
                    'settings' => true,
                    'admin'    => true,
                ),
            ),
            'robots.txt save'               => array( RobotsTxtController::class, 'POST /robots-txt', array(), $admin_only ),
            'robots.txt read'               => array( RobotsTxtController::class, 'GET /robots-txt', array(), $status_tools ),
            'scheduled actions run'         => array( ScheduledActionsController::class, 'POST /scheduled-actions/run', array(), $status_tools ),
            'scheduled actions bulk-run'    => array( ScheduledActionsController::class, 'POST /scheduled-actions/bulk-run', array(), $status_tools ),
            'scheduled actions cancel'      => array( ScheduledActionsController::class, 'POST /scheduled-actions/cancel', array(), $status_tools ),
            'settings save redirections'    => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'redirections' => array( 'enabled' => false ) ) ), $admin_only ),
            'settings save modules'         => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'modules' => array( 'enabled' => array() ) ) ), $admin_only ),
            'settings save other group'     => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'titles' => array( 'title_separator' => '|' ) ) ), $admin_only ),
            'settings save ai group'        => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'content_ai' => array( 'creativity' => 'balanced' ) ) ), $settings_cap ),
            'settings save meta on publish' => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'content_ai' => array( 'generate_meta_on_publish' => true ) ) ), $admin_only ),
            'settings save ai retention'    => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'content_ai' => array( 'history_retention' => '7' ) ) ), $admin_only ),
            'settings save ai suggestions'  => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'content_ai' => array( 'suggestion_count' => 10 ) ) ), $admin_only ),
            'settings save ai mixed fields' => array(
                SettingsController::class,
                'POST /settings',
                array(
                    'settings' => array(
                        'content_ai' => array(
                            'creativity'        => 'balanced',
                            'history_retention' => '7',
                        ),
                    ),
                ),
                $admin_only,
            ),
            'settings save ai not an array' => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'content_ai' => 'x' ) ), $admin_only ),
            'settings save image style'     => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'ai_images' => array( 'style_notes' => '' ) ) ), $settings_cap ),
            'settings save ai page fields'  => array(
                SettingsController::class,
                'POST /settings',
                array(
                    'settings' => array(
                        'content_ai' => array(
                            'creativity'        => 'balanced',
                            'length_preference' => 'balanced',
                            'include_emoji'     => false,
                        ),
                        'ai_images'  => array(
                            'default_style'    => 'photo',
                            'style_notes'      => '',
                            'use_brand_colors' => true,
                        ),
                    ),
                ),
                $settings_cap,
            ),
            'settings save hub sync'        => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'hub' => array( 'send_daily_stats' => true ) ) ), $admin_only ),
            'settings save wrong case'      => array( SettingsController::class, 'POST /settings', array( 'settings' => array( 'Content_AI' => array( 'creativity' => 'balanced' ) ) ), $admin_only ),
            'settings save not an array'    => array( SettingsController::class, 'POST /settings', array( 'settings' => 'content_ai' ), $admin_only ),
            'settings save ai and other'    => array(
                SettingsController::class,
                'POST /settings',
                array(
                    'settings' => array(
                        'content_ai' => array( 'creativity' => 'balanced' ),
                        'general'    => array( 'google_verify' => 'abc' ),
                    ),
                ),
                $admin_only,
            ),
            'settings save no group'        => array( SettingsController::class, 'POST /settings', array(), $admin_only ),
            'settings read'                 => array( SettingsController::class, 'GET /settings', array(), $settings_cap ),
            'settings onboarding done'      => array( SettingsController::class, 'POST /settings/onboarding-complete', array(), $admin_only ),
            'settings test email'           => array( SettingsController::class, 'POST /settings/test-email', array(), $admin_only ),
            'settings import'               => array( ImportExportController::class, 'POST /settings/import', array(), $settings_cap ),
            'settings export'               => array( ImportExportController::class, 'GET /settings/export', array(), $settings_cap ),
            'gsc connect'                   => array( GscController::class, 'POST /gsc/connect', array(), $admin_only ),
            'gsc property'                  => array( GscController::class, 'POST /gsc/property', array(), $admin_only ),
            'gsc properties refresh'        => array( GscController::class, 'POST /gsc/properties/refresh', array(), $admin_only ),
            'gsc disconnect'                => array( GscController::class, 'DELETE /gsc/disconnect', array(), $admin_only ),
            'gsc refresh'                   => array( GscController::class, 'POST /gsc/refresh', array(), $admin_only ),
            'gsc status'                    => array( GscController::class, 'GET /gsc/status', array(), $settings_cap ),
            'gsc performance'               => array( GscController::class, 'GET /gsc/performance', array(), $settings_cap ),
            'indexing submit'               => array( InstantIndexingController::class, 'POST /instant-indexing/submit', array(), $admin_only ),
            'indexing clear history'        => array( InstantIndexingController::class, 'POST /instant-indexing/clear-history', array(), $admin_only ),
            'indexing regenerate key'       => array( InstantIndexingController::class, 'POST /instant-indexing/regenerate-key', array(), $admin_only ),
            'indexing history'              => array( InstantIndexingController::class, 'GET /instant-indexing/history', array(), $settings_cap ),
            'indexing check key'            => array( InstantIndexingController::class, 'GET /instant-indexing/check-key', array(), $settings_cap ),
            'og image defaults save'        => array( OgImageController::class, 'POST /ai/og-image/defaults', array(), $admin_only ),
            'role manager save'             => array( RoleManagerController::class, 'POST /role-manager', array( 'isReset' => true ), $admin_only ),
            'role manager read'             => array( RoleManagerController::class, 'GET /role-manager', array(), $settings_cap ),
            'settings save mixed groups'    => array(
                SettingsController::class,
                'POST /settings',
                array(
                    'settings' => array(
                        'titles'       => array( 'title_separator' => '|' ),
                        'redirections' => array( 'enabled' => false ),
                    ),
                ),
                $admin_only,
            ),
            'modules toggle'                => array( ModulesController::class, 'POST /modules/toggle', array( 'module' => 'redirections' ), $admin_only ),
            'modules list'                  => array( ModulesController::class, 'GET /modules', array(), $settings_cap ),
        );
    }

    /**
     * Each route lets in exactly the users it should.
     *
     * Scheduled action runs pass the route check for Status & Tools users;
     * a migration action is refused when it runs, see ScheduledActionsRunPermissionTest.
     *
     * @dataProvider routes
     *
     * @since 1.0.0
     *
     * @param string               $controller Controller class.
     * @param string               $route      "METHOD /route".
     * @param array<string, mixed> $params     Request params.
     * @param array<string, bool>  $expected   Whether each persona is let in.
     *
     * @return void
     */
    public function test_route_permission( string $controller, string $route, array $params, array $expected ): void {
        $routes = $this->routes_of( new $controller() );

        foreach ( $expected as $persona => $allowed ) {
            $this->act_as( $persona );
            $this->assertSame( $allowed, $this->allowed( $routes, $route, $params ), $persona );
        }
    }
}
