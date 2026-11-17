<?php
/**
 * Tests for the 404 Monitor logger.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Tests\Support\ObjectCacheStub;
use StatuteSeo\Utils\QueryCache;

/**
 * Checks when 404s are logged and that a logged hit keeps the entry status.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\Monitor404
 */
class Monitor404Test extends TestCase {

    use ObjectCacheStub;

    /**
     * The wpdb global before the test.
     *
     * @var mixed
     */
    private $saved_wpdb;

    /**
     * Fake wpdb that records queries and keeps one 404 row in memory.
     *
     * @var object
     */
    private $db;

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
        Functions\when( 'current_time' )->justReturn( '2026-11-14 10:00:00' );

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
             * The stored 404 row.
             *
             * @var array<string, mixed>
             */
            public $row = array(
                'id'     => 5,
                'uri'    => '/old-page',
                'hits'   => 3,
                'status' => 'ignored',
            );

            /**
             * Queries run through query().
             *
             * @var array<int, string>
             */
            public $queries = array();

            /**
             * Substitute placeholders without escaping, enough for assertions.
             *
             * Identifiers are quoted with backticks, like core.
             *
             * @since 1.0.0
             *
             * @param string $sql  SQL with placeholders.
             * @param mixed  ...$args Values.
             *
             * @return string
             */
            public function prepare( $sql, ...$args ) {
                return vsprintf( str_replace( array( '%s', '%d', '%i' ), array( "'%s'", '%d', '`%s`' ), $sql ), $args );
            }

            /**
             * Rows the redirect map query returns.
             *
             * @var array<int, array<string, mixed>>
             */
            public $redirect_rows = array();

            /**
             * Number of redirect map queries run.
             *
             * @var int
             */
            public $map_queries = 0;

            /**
             * Count a redirect map query and return its rows.
             *
             * @since 1.0.0
             *
             * @return array<int, array<string, mixed>>
             */
            public function get_results() {
                ++$this->map_queries;
                return $this->redirect_rows;
            }

            /**
             * Return the stored row for any lookup.
             *
             * @return array<string, mixed>
             */
            public function get_row() {
                return $this->row;
            }

            /**
             * Record the query and apply a hits increment to the row.
             *
             * @param string $sql SQL.
             *
             * @return int
             */
            public function query( $sql ) {
                $this->queries[] = $sql;
                if ( false !== strpos( $sql, 'hits = hits + 1' ) ) {
                    ++$this->row['hits'];
                    if ( preg_match( "/status = IF\\(status = 'redirected', 'redirected', 'active'\\)/", $sql ) && 'redirected' !== $this->row['status'] ) {
                        $this->row['status'] = 'active';
                    }
                }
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
     * The 404 is logged on template_redirect after the redirect handlers.
     *
     * Redirections and this module redirect at priority 1 and the canonical
     * redirect at 10; all of them exit, so logging later means a redirected
     * URL is never recorded as a 404.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_404_is_logged_after_redirects(): void {
        $monitor = new Monitor404();
        $monitor->register_hooks();

        $this->assertFalse( has_action( 'wp', array( $monitor, 'capture_404' ) ) );
        $this->assertGreaterThan( 10, has_action( 'template_redirect', array( $monitor, 'capture_404' ) ) );
        $this->assertSame( 1, has_action( 'template_redirect', array( $monitor, 'execute_redirects' ) ) );
    }

    /**
     * A repeat hit on an ignored entry counts the hit and keeps it ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignored_entry_stays_ignored(): void {
        Functions\when( 'is_404' )->justReturn( true );
        $_SERVER['REQUEST_URI'] = '/old-page';

        ( new Monitor404() )->capture_404();

        $this->assertSame( 4, $this->db->row['hits'] );
        $this->assertSame( 'ignored', $this->db->row['status'] );
        $this->assertStringNotContainsString( 'status', $this->db->queries[0] );
    }

    /**
     * A redirected entry counts the hit before the redirect exits.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_redirected_entry_counts_the_hit(): void {
        $this->db->row['status'] = 'redirected';
        $_SERVER['REQUEST_URI']  = '/old-page';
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

        $this->assertSame( 4, $this->db->row['hits'] );
        $this->assertStringContainsString( "WHERE uri = '/old-page' AND status = 'redirected'", $this->db->queries[0] );
    }

    /**
     * Logging a hit invalidates the cached reads of the 404 logs table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_logged_hit_invalidates_cached_reads(): void {
        Functions\when( 'is_404' )->justReturn( true );
        $_SERVER['REQUEST_URI'] = '/old-page';
        $key                    = QueryCache::key( '404_logs_stats', array( QueryCache::LOGS_404 ), array() );

        ( new Monitor404() )->capture_404();

        $this->assertNotSame( $key, QueryCache::key( '404_logs_stats', array( QueryCache::LOGS_404 ), array() ) );
    }

    /**
     * The redirect map is read once, kept in the object cache, and read again
     * after the redirect cache is cleared; counting a redirect hit invalidates
     * the cached reads of the table but keeps the map.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_redirect_map_is_cached_until_cleared(): void {
        $this->db->row['status'] = 'redirected';
        $this->db->redirect_rows = array(
            array(
                'uri'           => '/old-page',
                'redirect_to'   => 'https://example.test/',
                'redirect_type' => 301,
            ),
        );
        $_SERVER['REQUEST_URI']  = '/old-page';
        $transients              = array();
        Functions\when( 'is_admin' )->justReturn( false );
        Functions\when( 'get_transient' )->alias(
            static function ( $name ) use ( &$transients ) {
                return $transients[ $name ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            static function ( $name, $value ) use ( &$transients ) {
                $transients[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            static function ( $name ) use ( &$transients ) {
                unset( $transients[ $name ] );
                return true;
            }
        );
        Functions\when( 'wp_safe_redirect' )->alias(
            static function () {
                throw new RuntimeException( 'redirected' );
            }
        );
        $redirect = static function () {
            try {
                ( new Monitor404() )->execute_redirects();
            } catch ( RuntimeException $e ) {
                return $e->getMessage();
            }
            return 'not redirected';
        };
        $key      = QueryCache::key( '404_logs_stats', array( QueryCache::LOGS_404 ), array() );

        $this->assertSame( 'redirected', $redirect() );
        $this->assertSame( 'redirected', $redirect() );
        $this->assertSame( 1, $this->db->map_queries, 'The second redirect must not query the redirect map.' );
        $this->assertNotSame( $key, QueryCache::key( '404_logs_stats', array( QueryCache::LOGS_404 ), array() ) );

        Monitor404::clear_redirect_cache();
        $this->db->redirect_rows = array();

        $this->assertSame( 'not redirected', $redirect() );
        $this->assertSame( 2, $this->db->map_queries );
    }
}
