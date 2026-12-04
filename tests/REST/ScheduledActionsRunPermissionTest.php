<?php
/**
 * Tests that only admins may run migration actions from Scheduled Actions.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ScheduledActionsController;
use StatuteSeo\Tests\Support\RoutePermissions;
use WP_REST_Request;

/**
 * A migration action re-imports redirects, settings and robots.txt from its
 * stored args, so running it needs manage_options. Other actions, and
 * cancelling or deleting a migration action, keep the Status & Tools check.
 *
 * Each test runs in its own process because Action Scheduler's store is an
 * alias mock, which another test in this suite also defines.
 *
 * @since 1.0.0
 */
class ScheduledActionsRunPermissionTest extends TestCase {

    use RoutePermissions;

    /**
     * The mocked Action Scheduler store.
     *
     * @since 1.0.0
     *
     * @var Mockery\MockInterface
     */
    private $store;

    /**
     * Set up Brain Monkey and a store holding a migration action (1) and an audit action (2).
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();

        $this->store = Mockery::mock();
        $this->store->shouldReceive( 'fetch_action' )->with( 1 )->andReturn( $this->action( 'statute_seo_migrate_plugin' ) );
        $this->store->shouldReceive( 'fetch_action' )->with( 2 )->andReturn( $this->action( 'statute_seo_run_audit_post' ) );
        $store_class = Mockery::mock( 'alias:\ActionScheduler_Store' );
        $store_class->shouldReceive( 'instance' )->andReturn( $this->store );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A stored action for a hook.
     *
     * @since 1.0.0
     *
     * @param string $hook Action Scheduler hook.
     *
     * @return Mockery\MockInterface
     */
    private function action( string $hook ) {
        $action = Mockery::mock();
        $action->shouldReceive( 'get_hook' )->andReturn( $hook );
        $action->shouldReceive( 'get_args' )->andReturn( array( 'plugin_key' => 'rank-math' ) );

        return $action;
    }

    /**
     * A request with params.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Request params.
     *
     * @return WP_REST_Request
     */
    private function request( array $params ): WP_REST_Request {
        $request = new WP_REST_Request();
        foreach ( $params as $name => $value ) {
            $request->set_param( $name, $value );
        }

        return $request;
    }

    /**
     * Users without manage_options get a 403 and the migration never runs.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_non_admins_cannot_run_a_migration_action(): void {
        Functions\expect( 'do_action_ref_array' )->never();
        $this->store->shouldNotReceive( 'mark_complete' );

        foreach ( array( 'editor', 'settings' ) as $persona ) {
            $this->act_as( $persona );
            $response = ( new ScheduledActionsController() )->run_action( $this->request( array( 'id' => 1 ) ) );

            $this->assertSame( 403, $response->get_status(), $persona );
        }
    }

    /**
     * Bulk run skips the migration action for users without manage_options and still runs the rest.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_run_refuses_the_migration_action_for_non_admins(): void {
        Functions\expect( 'do_action_ref_array' )->once()->with( 'statute_seo_run_audit_post', Mockery::type( 'array' ) );
        $this->store->shouldReceive( 'mark_complete' )->once()->with( 2 );

        $this->act_as( 'editor' );
        $data = ( new ScheduledActionsController() )->bulk_run( $this->request( array( 'ids' => array( 1, 2 ) ) ) )->get_data();

        $this->assertSame( 1, $data['succeeded'] );
        $this->assertSame( 1, $data['failed'] );
        $this->assertSame( 1, $data['errors'][0]['id'] );
    }

    /**
     * Status & Tools users may still cancel and delete a migration action.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_non_admins_can_cancel_and_delete_a_migration_action(): void {
        $this->store->shouldReceive( 'cancel_action' )->once()->with( 1 );
        $this->store->shouldReceive( 'delete_action' )->once()->with( 1 );

        $this->act_as( 'editor' );
        $controller = new ScheduledActionsController();

        $this->assertSame( 200, $controller->cancel_action( $this->request( array( 'id' => 1 ) ) )->get_status() );
        $this->assertSame( 200, $controller->delete_action( $this->request( array( 'id' => 1 ) ) )->get_status() );
    }

    /**
     * Admins run a migration action as before.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_admins_can_run_a_migration_action(): void {
        Functions\expect( 'do_action_ref_array' )->once()->with( 'statute_seo_migrate_plugin', array( 'plugin_key' => 'rank-math' ) );
        $this->store->shouldReceive( 'mark_complete' )->once()->with( 1 );

        $this->act_as( 'admin' );
        $response = ( new ScheduledActionsController() )->run_action( $this->request( array( 'id' => 1 ) ) );

        $this->assertSame( 200, $response->get_status() );
    }
}
