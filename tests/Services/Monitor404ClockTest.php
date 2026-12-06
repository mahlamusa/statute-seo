<?php
/**
 * Tests that the 404 log times come from one clock.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use StatuteSeo\Database;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Tests\Support\ObjectCacheStub;

/**
 * Checks that hits and status changes never move updated_at before created_at.
 *
 * The fake table behaves like the live one on a site two hours ahead of
 * its database clock: a column a write leaves out gets the database time,
 * as DEFAULT CURRENT_TIMESTAMP and ON UPDATE CURRENT_TIMESTAMP would set it.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Database
 * @covers \StatuteSeo\Frontend\Monitor404
 * @covers \StatuteSeo\Services\Monitor404Service
 */
class Monitor404ClockTest extends TestCase {

    use ObjectCacheStub;

    /**
     * The wpdb global before the test.
     *
     * @var mixed
     */
    private $saved_wpdb;

    /**
     * Fake wpdb holding one 404 row.
     *
     * @var object
     */
    private $db;

    /**
     * Site time current_time() answers.
     *
     * @var string
     */
    private $site_now = '2026-11-14 10:00:00';

    /**
     * Stub WordPress and install the fake wpdb.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        $this->stub_object_cache();
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? array() : $fallback;
            }
        );
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'untrailingslashit' )->alias(
            static function ( $value ) {
                return rtrim( (string) $value, '/' );
            }
        );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'current_time' )->alias(
            function () {
                return $this->site_now;
            }
        );

        $settings = new ReflectionProperty( Monitor404::class, 'settings' );
        $settings->setAccessible( true );
        $settings->setValue( null, null );

        global $wpdb;
        $this->saved_wpdb = $wpdb ?? null;
        $this->db         = new class() {

            /**
             * Table prefix.
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Database clock, two hours behind the site time.
             *
             * @var string
             */
            public $db_now = '2026-11-14 08:00:00';

            /**
             * The stored 404 row, or null before the first hit.
             *
             * @var array<string, mixed>|null
             */
            public $row = null;

            /**
             * Queries run through get_var().
             *
             * @var array<int, string>
             */
            public $vars = array();

            /**
             * Substitute placeholders, quoting strings and identifiers.
             *
             * @since 1.0.0
             *
             * @param string $sql     SQL with placeholders.
             * @param mixed  ...$args Values, or one array of values.
             *
             * @return string
             */
            public function prepare( $sql, ...$args ) {
                if ( 1 === count( $args ) && is_array( $args[0] ) ) {
                    $args = $args[0];
                }
                return vsprintf( str_replace( array( '%s', '%d', '%i' ), array( "'%s'", '%d', '`%s`' ), $sql ), $args );
            }

            /**
             * Return the stored row for the logger lookup.
             *
             * @since 1.0.0
             *
             * @return array<string, mixed>|null
             */
            public function get_row() {
                return $this->row;
            }

            /**
             * Answer the table check with the table, and a count otherwise.
             *
             * @since 1.0.0
             *
             * @param string $sql SQL.
             *
             * @return string|int
             */
            public function get_var( $sql ) {
                $this->vars[] = $sql;
                if ( 0 === strpos( $sql, 'SHOW TABLES' ) ) {
                    return 'wp_statute_seo_404_logs';
                }
                return null === $this->row ? 0 : 1;
            }

            /**
             * Store the row; a time left out gets the database clock.
             *
             * @since 1.0.0
             *
             * @param string               $table Table.
             * @param array<string, mixed> $data  Columns.
             *
             * @return int
             */
            public function insert( $table, $data ) {
                $this->row = array_merge(
                    array(
                        'id'         => 5,
                        'status'     => 'active',
                        'created_at' => $this->db_now,
                        'updated_at' => $this->db_now,
                    ),
                    $data
                );
                return 1;
            }

            /**
             * Apply an update; updated_at follows the database clock when left out.
             *
             * @since 1.0.0
             *
             * @param string               $table Table.
             * @param array<string, mixed> $data  Columns.
             *
             * @return int
             */
            public function update( $table, $data ) {
                $this->row = array_merge( $this->row, array( 'updated_at' => $this->db_now ), $data );
                return 1;
            }

            /**
             * Apply a raw UPDATE to the row, with the same ON UPDATE rule.
             *
             * @since 1.0.0
             *
             * @param string $sql SQL.
             *
             * @return int
             */
            public function query( $sql ) {
                if ( 0 !== strpos( $sql, 'UPDATE' ) || null === $this->row ) {
                    return 0;
                }
                if ( false !== strpos( $sql, 'hits = hits + 1' ) ) {
                    ++$this->row['hits'];
                }
                if ( preg_match( "/status = '([a-z]+)'/", $sql, $status ) && false === strpos( $sql, 'WHERE uri' ) ) {
                    $this->row['status'] = $status[1];
                }
                $this->row['updated_at'] = preg_match( "/updated_at = '([^']+)'/", $sql, $time ) ? $time[1] : $this->db_now;
                return 1;
            }
        };
        $wpdb             = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * Restore wpdb and the request URI, tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        global $wpdb;
        $wpdb = $this->saved_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        unset( $_SERVER['REQUEST_URI'] );
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Log a 404 hit on /old-page at a given site time.
     *
     * @since 1.0.0
     *
     * @param string $site_now Site time of the hit.
     *
     * @return void
     */
    private function hit( string $site_now ): void {
        Functions\when( 'is_404' )->justReturn( true );
        $_SERVER['REQUEST_URI'] = '/old-page';
        $this->site_now         = $site_now;

        ( new Monitor404() )->capture_404();
    }

    /**
     * Assert the row's last-seen time is the site time and not before first seen.
     *
     * @since 1.0.0
     *
     * @param string $expected Expected updated_at.
     *
     * @return void
     */
    private function assert_last_seen( string $expected ): void {
        $this->assertSame( $expected, $this->db->row['updated_at'] );
        $this->assertGreaterThanOrEqual( $this->db->row['created_at'], $this->db->row['updated_at'] );
    }

    /**
     * The first hit stamps both times with the site time.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_first_hit_sets_both_times_from_the_site_clock(): void {
        $this->hit( '2026-11-14 10:00:00' );

        $this->assertSame( '2026-11-14 10:00:00', $this->db->row['created_at'] );
        $this->assert_last_seen( '2026-11-14 10:00:00' );
    }

    /**
     * A repeat hit moves updated_at forward on the site clock, never before created_at.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_repeat_hit_never_moves_updated_at_before_created_at(): void {
        $this->hit( '2026-11-14 10:00:00' );
        $this->hit( '2026-11-14 10:05:00' );

        $this->assertSame( 2, $this->db->row['hits'] );
        $this->assertSame( '2026-11-14 10:00:00', $this->db->row['created_at'] );
        $this->assert_last_seen( '2026-11-14 10:05:00' );
    }

    /**
     * A hit on a redirected entry stamps updated_at with the site clock.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_redirected_hit_never_moves_updated_at_before_created_at(): void {
        $this->hit( '2026-11-14 10:00:00' );
        $this->db->row['status'] = 'redirected';
        $this->site_now          = '2026-11-14 10:05:00';
        Functions\when( 'is_admin' )->justReturn( false );
        Functions\when( 'get_transient' )->justReturn(
            array(
                '/old-page' => array(
                    'uri'           => '/old-page',
                    'redirect_to'   => 'https://example.test/',
                    'redirect_type' => 301,
                ),
            )
        );
        Functions\when( 'wp_safe_redirect' )->alias(
            static function () {
                throw new RuntimeException( 'redirected' );
            }
        );

        try {
            ( new Monitor404() )->execute_redirects();
            $this->fail( 'The redirect was not sent.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'redirected', $e->getMessage() );
        }

        $this->assertSame( 2, $this->db->row['hits'] );
        $this->assert_last_seen( '2026-11-14 10:05:00' );
    }

    /**
     * Ignoring an entry, alone or in bulk, keeps updated_at on the site clock after a repeat hit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_status_change_never_moves_updated_at_before_created_at(): void {
        $service = new Monitor404Service();
        $this->hit( '2026-11-14 10:00:00' );
        $this->hit( '2026-11-14 10:05:00' );

        $this->site_now = '2026-11-14 10:10:00';
        $service->ignore( 5 );

        $this->assertSame( 'ignored', $this->db->row['status'] );
        $this->assert_last_seen( '2026-11-14 10:10:00' );

        $this->hit( '2026-11-14 10:15:00' );
        $this->site_now = '2026-11-14 10:20:00';
        $service->bulk_ignore( array( 5 ) );

        $this->assert_last_seen( '2026-11-14 10:20:00' );
    }

    /**
     * The weekly count compares created_at with the timestamp in the site time zone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_count_since_compares_in_site_time(): void {
        Functions\expect( 'wp_date' )->once()->with( 'Y-m-d H:i:s', 1763107200 )->andReturn( '2026-11-14 10:00:00' );

        Database::count_404s_since( 1763107200 );

        $this->assertStringContainsString( "created_at > '2026-11-14 10:00:00'", (string) end( $this->db->vars ) );
    }
}
