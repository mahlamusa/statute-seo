<?php
/**
 * Tests that only users who can manage redirects may remove a 404-monitor redirect.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\Monitor404Controller;
use StatuteSeo\Tests\Support\CountingWpdb;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use StatuteSeo\Tests\Support\RoutePermissions;

/**
 * A redirected 404 log entry is a live redirect. Ignoring, deleting or
 * clearing it switches the redirect off, so Status & Tools users may only do
 * that to entries that are not redirected.
 *
 * @since 1.0.0
 */
class Monitor404RedirectedEntriesTest extends TestCase {

    use ObjectCacheStub;
    use RoutePermissions;

    /**
     * Database stand-in.
     *
     * @since 1.0.0
     *
     * @var CountingWpdb
     */
    private $db;

    /**
     * Set up Brain Monkey and the database stand-in.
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
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );

        $this->db        = new CountingWpdb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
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
        unset( $GLOBALS['wpdb'] );
        parent::tearDown();
    }

    /**
     * Log write routes with the params that name the entries.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function log_writes(): array {
        return array(
            'ignore'      => array( 'POST /404-monitor/ignore', array( 'id' => 5 ) ),
            'delete'      => array( 'DELETE /404-monitor/logs/(?P<id>\d+)', array( 'id' => 5 ) ),
            'bulk ignore' => array(
                'POST /404-monitor/bulk',
                array(
                    'action' => 'ignore',
                    'ids'    => array( 5, 6 ),
                ),
            ),
            'bulk delete' => array(
                'POST /404-monitor/bulk',
                array(
                    'action' => 'delete',
                    'ids'    => array( 5, 6 ),
                ),
            ),
        );
    }

    /**
     * Status & Tools users may not ignore or delete a redirected entry; admins may.
     *
     * @dataProvider log_writes
     *
     * @since 1.0.0
     *
     * @param string               $route  "METHOD /route".
     * @param array<string, mixed> $params Request params.
     *
     * @return void
     */
    public function test_redirected_entries_need_manage_options( string $route, array $params ): void {
        $routes        = $this->routes_of( new Monitor404Controller() );
        $this->db->var = 1;

        $this->act_as( 'editor' );
        $this->assertFalse( $this->allowed( $routes, $route, $params ), 'editor' );

        $this->act_as( 'settings' );
        $this->assertFalse( $this->allowed( $routes, $route, $params ), 'settings' );

        $this->act_as( 'admin' );
        $this->assertTrue( $this->allowed( $routes, $route, $params ), 'admin' );
    }

    /**
     * Status & Tools users may still ignore and delete entries that are not redirected.
     *
     * @dataProvider log_writes
     *
     * @since 1.0.0
     *
     * @param string               $route  "METHOD /route".
     * @param array<string, mixed> $params Request params.
     *
     * @return void
     */
    public function test_other_entries_stay_on_status_tools( string $route, array $params ): void {
        $routes        = $this->routes_of( new Monitor404Controller() );
        $this->db->var = 0;

        $this->act_as( 'editor' );
        $this->assertTrue( $this->allowed( $routes, $route, $params ) );
        $this->assertSame( 1, $this->db->reads, 'The check must read the current status of the entries.' );
    }

    /**
     * The status check counts redirected rows among the requested IDs only.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_status_check_reads_redirected_rows_of_the_requested_ids(): void {
        $this->db        = new class() extends CountingWpdb {
            /**
             * Queries passed to get_var().
             *
             * @since 1.0.0
             *
             * @var array<int, string>
             */
            public $read_queries = array();

            /**
             * Record the query and return the stubbed value.
             *
             * @since 1.0.0
             *
             * @param string $sql Prepared query.
             *
             * @return mixed
             */
            public function get_var( $sql = '' ) {
                $this->read_queries[] = $sql;
                return parent::get_var();
            }
        };
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

        $routes = $this->routes_of( new Monitor404Controller() );
        $this->act_as( 'editor' );
        $this->allowed(
            $routes,
            'POST /404-monitor/bulk',
            array(
                'action' => 'delete',
                'ids'    => array( 5, '6', 0 ),
            )
        );

        $this->assertCount( 1, $this->db->read_queries );
        $this->assertStringContainsString( "WHERE status = 'redirected' AND id IN (%d,%d)", $this->db->read_queries[0] );
        $this->assertStringEndsWith( ',5,6]]', $this->db->read_queries[0] );
    }

    /**
     * Clear all keeps redirected entries for users who cannot manage redirects.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_clear_all_keeps_redirects_for_status_tools_users(): void {
        $this->act_as( 'editor' );
        ( new Monitor404Controller() )->clear_all();

        $this->assertCount( 1, $this->db->writes );
        $this->assertStringContainsString( "DELETE FROM %i WHERE status != 'redirected'", $this->db->writes[0] );
    }

    /**
     * Clear all empties the whole table for admins.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_clear_all_empties_the_table_for_admins(): void {
        $this->act_as( 'admin' );
        ( new Monitor404Controller() )->clear_all();

        $this->assertCount( 1, $this->db->writes );
        $this->assertStringContainsString( 'TRUNCATE TABLE %i', $this->db->writes[0] );
    }
}
