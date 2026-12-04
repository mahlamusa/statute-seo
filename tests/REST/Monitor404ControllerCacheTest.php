<?php
/**
 * Tests for the 404 monitor read cache.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use StatuteSeo\Utils\QueryCache;
use WP_REST_Request;

/**
 * The 404 log list and stats are served from the object cache until any
 * write to the 404 logs table.
 *
 * Each test runs in its own process because the module registry and the
 * redirection service are replaced with mocks for the promote action.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\Monitor404Controller
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class Monitor404ControllerCacheTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Fake database.
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Stub WordPress and the database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\stubTranslationFunctions();
        Functions\when( 'current_time' )->justReturn( '2026-11-17 10:00:00' );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'current_user_can' )->justReturn( true );

        $this->db        = new CountingWpdb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build a log list request.
     *
     * @since 1.0.0
     *
     * @param int $page Page number.
     *
     * @return WP_REST_Request
     */
    private function logs_request( int $page = 1 ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'page', $page );
        $request->set_param( 'per_page', 20 );
        $request->set_param( 'orderby', 'hits' );
        $request->set_param( 'order', 'desc' );
        return $request;
    }

    /**
     * A second read of the same page and of the stats does not query the database.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_are_served_from_the_cache(): void {
        $controller        = new Monitor404Controller();
        $this->db->var     = 1;
        $this->db->results = array( array( 'uri' => '/a' ) );
        $this->db->row     = array( 'total' => 1 );

        $logs  = $controller->get_logs( $this->logs_request() )->get_data();
        $stats = $controller->get_stats()->get_data();
        $reads = $this->db->reads;

        $this->assertSame( $logs, $controller->get_logs( $this->logs_request() )->get_data() );
        $this->assertSame( $stats, $controller->get_stats()->get_data() );
        $this->assertSame( $reads, $this->db->reads, 'A second call must not query the database.' );

        $controller->get_logs( $this->logs_request( 2 ) );
        $this->assertSame( $reads + 2, $this->db->reads, 'Another page is a different read.' );
    }

    /**
     * Every write action of the controller.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string}>
     */
    public static function writes(): array {
        $names = array( 'create_redirect', 'ignore', 'delete', 'bulk_redirect', 'bulk_ignore', 'bulk_delete', 'clear_all', 'promote' );
        return array_combine( $names, array_map( static fn( $name ) => array( $name ), $names ) );
    }

    /**
     * Run one write action.
     *
     * @since 1.0.0
     *
     * @param Monitor404Controller $controller Controller.
     * @param string               $write      Name of the write action.
     *
     * @return void
     */
    private function run_write( Monitor404Controller $controller, string $write ): void {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $request->set_param( 'ids', array( 5, 6 ) );
        $request->set_param( 'redirect_to', 'https://example.test/' );
        $request->set_param( 'redirect_type', 301 );
        $request->set_param( 'target_url', 'https://example.test/' );
        $request->set_param( 'header_code', 301 );

        switch ( $write ) {
            case 'create_redirect':
                $controller->create_redirect( $request );
                break;
            case 'ignore':
                $controller->ignore_log( $request );
                break;
            case 'delete':
                $controller->delete_log( $request );
                break;
            case 'bulk_redirect':
            case 'bulk_ignore':
            case 'bulk_delete':
                $request->set_param( 'action', substr( $write, 5 ) );
                $controller->bulk_action( $request );
                break;
            case 'clear_all':
                $controller->clear_all();
                break;
            case 'promote':
                Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturn( true );
                Mockery::mock( 'overload:\StatuteSeo\Services\RedirectionService' )->shouldReceive( 'create' )->andReturn( 12 );
                $controller->promote_to_redirect( $request );
                break;
        }
    }

    /**
     * After a write the cached redirect map is cleared and the next reads
     * query the database and return fresh data.
     *
     * @since 1.0.0
     *
     * @dataProvider writes
     *
     * @param string $write Name of the write action.
     *
     * @return void
     */
    public function test_write_invalidates_cached_reads( string $write ): void {
        $controller        = new Monitor404Controller();
        $this->db->var     = 1;
        $this->db->results = array( array( 'uri' => '/a' ) );
        $this->db->row     = array(
            'id'    => 5,
            'uri'   => '/a',
            'total' => 1,
        );

        $controller->get_logs( $this->logs_request() );
        $controller->get_stats();
        wp_cache_set( Monitor404::REDIRECTS_CACHE_KEY, array( '/a' => array() ), QueryCache::GROUP );

        $this->run_write( $controller, $write );
        $this->assertNotEmpty( $this->db->writes );
        $this->assertFalse( wp_cache_get( Monitor404::REDIRECTS_CACHE_KEY, QueryCache::GROUP ), 'A write must clear the cached redirect map.' );

        $this->db->var     = 0;
        $this->db->results = array();
        $this->db->row     = array( 'total' => 0 );
        $reads             = $this->db->reads;

        $logs  = $controller->get_logs( $this->logs_request() )->get_data();
        $stats = $controller->get_stats()->get_data();

        $this->assertSame( $reads + 4, $this->db->reads, 'The reads after a write must query the database.' );
        $this->assertSame( 0, $logs['total'] );
        $this->assertSame( array(), $logs['logs'] );
        $this->assertSame( 0, $stats['total'] );
    }
}
