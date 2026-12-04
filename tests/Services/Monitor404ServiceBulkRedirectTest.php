<?php
/**
 * Tests for redirecting several 404 log entries at once.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use WP_REST_Request;

/**
 * A bulk redirect the database refuses is reported as a failure, not as created redirects.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\Monitor404Service::bulk_redirect
 * @covers \StatuteSeo\REST\Monitor404Controller::bulk_action
 */
class Monitor404ServiceBulkRedirectTest extends TestCase {

    use ObjectCacheStub;

    /**
     * Database stand-in.
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Set up Brain\Monkey and a database that accepts writes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_object_cache();
        Functions\stubTranslationFunctions();
        Functions\when( 'current_time' )->justReturn( '2026-12-05 10:00:00' );
        Functions\when( 'delete_transient' )->justReturn( true );
        $this->use_db( new CountingWpdb() );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * Swap in a database that refuses every query.
     *
     * @return void
     */
    private function refuse_queries(): void {
        $this->use_db(
            new class() extends CountingWpdb {

                /**
                 * Record the query and refuse it.
                 *
                 * @param string $sql SQL.
                 *
                 * @return false
                 */
                public function query( $sql ) {
                    $this->writes[] = $sql;
                    return false;
                }
            }
        );
    }

    /**
     * Use a database stand-in as the global wpdb.
     *
     * @param CountingWpdb $db Database stand-in.
     *
     * @return void
     */
    private function use_db( CountingWpdb $db ): void {
        $this->db        = $db;
        $GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * A bulk redirect request for two entries.
     *
     * @return WP_REST_Request Request.
     */
    private static function request(): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'action', 'redirect' );
        $request->set_param( 'ids', array( 1, 2 ) );
        $request->set_param( 'redirect_to', 'https://example.test/new/' );
        $request->set_param( 'redirect_type', 301 );

        return $request;
    }

    /**
     * A write the database takes reports success.
     *
     * @return void
     */
    public function test_bulk_redirect_reports_a_saved_write(): void {
        $this->assertTrue( ( new Monitor404Service() )->bulk_redirect( array( 1, 2 ), 'https://example.test/new/', 301 ) );

        $response = ( new Monitor404Controller() )->bulk_action( self::request() );

        $this->assertSame( 200, $response->get_status() );
        $this->assertTrue( $response->get_data()['success'] );
    }

    /**
     * A refused write is a failure for the service and a 500 for the route.
     *
     * @return void
     */
    public function test_bulk_redirect_reports_a_refused_write(): void {
        $this->refuse_queries();

        $this->assertFalse( ( new Monitor404Service() )->bulk_redirect( array( 1, 2 ), 'https://example.test/new/', 301 ) );

        $response = ( new Monitor404Controller() )->bulk_action( self::request() );

        $this->assertSame( 500, $response->get_status() );
        $this->assertFalse( $response->get_data()['success'] );
        $this->assertCount( 2, $this->db->writes );
    }

    /**
     * A target of the stored maximum is written; one character more is refused with no write, and the route answers 400.
     *
     * @return void
     */
    public function test_bulk_redirect_refuses_a_target_longer_than_the_column(): void {
        $longest = 'https://example.test/' . str_repeat( 'é', Monitor404Service::MAX_TARGET_LENGTH - 21 );

        $this->assertTrue( ( new Monitor404Service() )->bulk_redirect( array( 1, 2 ), $longest, 301 ) );
        $this->assertCount( 1, $this->db->writes );

        $this->db->writes = array();
        $request          = self::request();
        $request->set_param( 'redirect_to', $longest . 'x' );

        $this->assertFalse( ( new Monitor404Service() )->bulk_redirect( array( 1, 2 ), $longest . 'x', 301 ) );

        $response = ( new Monitor404Controller() )->bulk_action( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertFalse( $response->get_data()['success'] );
        $this->assertStringContainsString( '2048', $response->get_data()['message'] );
        $this->assertSame( array(), $this->db->writes );
    }

    /**
     * The single redirect route refuses a target longer than the column with a 400 and no write.
     *
     * @return void
     */
    public function test_single_redirect_refuses_a_target_longer_than_the_column(): void {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 1 );
        $request->set_param( 'redirect_to', '/' . str_repeat( 'a', Monitor404Service::MAX_TARGET_LENGTH ) );
        $request->set_param( 'redirect_type', 301 );

        $this->assertFalse( ( new Monitor404Service() )->redirect( 1, '/' . str_repeat( 'a', Monitor404Service::MAX_TARGET_LENGTH ), 301 ) );

        $response = ( new Monitor404Controller() )->create_redirect( $request );

        $this->assertSame( 400, $response->get_status() );
        $this->assertStringContainsString( '2048', $response->get_data()['message'] );
        $this->assertSame( array(), $this->db->writes );
    }
}
