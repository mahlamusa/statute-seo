<?php
/**
 * Tests for the BrokenLinkService HTTP check.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Tests\Support\BrokenLinkWpdbFake;
use WP_Error;

/**
 * A link is judged by GET when HEAD is rejected, and stale rows are cleared.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\BrokenLinkService
 */
class BrokenLinkServiceTest extends TestCase {

    /**
     * URL under test; support.google.com answers HEAD with 404 and GET with 200.
     *
     * @since 1.0.0
     */
    const URL = 'https://support.google.com/webmasters/answer/9012289';

    /**
     * Previous global wpdb, restored after each test.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    private $previous_wpdb;

    /**
     * Set up Brain\Monkey and the response helpers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'];
            }
        );
    }

    /**
     * Tear down Brain\Monkey and restore wpdb.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $GLOBALS['wpdb'] = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Stub the HEAD and GET status codes; a null GET code means GET must not run.
     *
     * @since 1.0.0
     *
     * @param int      $head HEAD status code.
     * @param int|null $get  GET status code, or null when no GET is expected.
     *
     * @return void
     */
    private function stub_codes( int $head, ?int $get ): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( array( 'response' => array( 'code' => $head ) ) );
        if ( null === $get ) {
            Functions\expect( 'wp_safe_remote_get' )->never();
            return;
        }
        Functions\expect( 'wp_safe_remote_get' )->once()->andReturn( array( 'response' => array( 'code' => $get ) ) );
    }

    /**
     * Run the protected perform_check() for the test URL.
     *
     * @since 1.0.0
     *
     * @return array Check result.
     */
    private function check(): array {
        $method = new ReflectionMethod( BrokenLinkService::class, 'perform_check' );
        $method->setAccessible( true );

        return $method->invoke( new BrokenLinkService(), self::URL );
    }

    /**
     * A service whose only extracted link is the test URL and which skips caching.
     *
     * @since 1.0.0
     *
     * @return BrokenLinkService Service under test.
     */
    private function service_for_test_url(): BrokenLinkService {
        return new class() extends BrokenLinkService {
            /**
             * Return the test URL as the post's only link.
             *
             * @since 1.0.0
             *
             * @param int $post_id Post ID.
             *
             * @return string[] URLs.
             */
            public function extract_links( int $post_id ): array {
                unset( $post_id );
                return array( BrokenLinkServiceTest::URL );
            }

            /**
             * Skip caching; Settings is not loaded in unit tests.
             *
             * @since 1.0.0
             *
             * @param string $url    URL.
             * @param array  $result Result.
             *
             * @return void
             */
            protected function cache_result( string $url, array $result ): void {
                unset( $url, $result );
            }
        };
    }

    /**
     * HEAD 404 then GET 200 is not broken.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_404_get_200_is_not_broken(): void {
        $this->stub_codes( 404, 200 );

        $result = $this->check();

        $this->assertTrue( $result['ok'] );
        $this->assertSame( 200, $result['status_code'] );
    }

    /**
     * HEAD 404 then GET 404 is broken.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_404_get_404_is_broken(): void {
        $this->stub_codes( 404, 404 );

        $result = $this->check();

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 404, $result['status_code'] );
    }

    /**
     * HEAD 405 then GET 200 is not broken.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_405_get_200_is_not_broken(): void {
        $this->stub_codes( 405, 200 );

        $this->assertTrue( $this->check()['ok'] );
    }

    /**
     * HEAD 200 makes no GET call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_200_makes_no_get(): void {
        $this->stub_codes( 200, null );

        $this->assertTrue( $this->check()['ok'] );
    }

    /**
     * A failed GET after a failed HEAD reports the GET error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_error_reports_get_error(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( new WP_Error( 'http_request_failed', 'head failed' ) );
        Functions\expect( 'wp_safe_remote_get' )->once()->andReturn( new WP_Error( 'http_request_failed', 'get failed' ) );

        $result = $this->check();

        $this->assertFalse( $result['ok'] );
        $this->assertNull( $result['status_code'] );
        $this->assertSame( 'get failed', $result['error_message'] );
    }

    /**
     * A HEAD timeout makes no GET call and is reported as broken.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_timeout_makes_no_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' ) );
        Functions\expect( 'wp_safe_remote_get' )->never();

        $result = $this->check();

        $this->assertFalse( $result['ok'] );
        $this->assertNull( $result['status_code'] );
    }

    /**
     * A stored broken row for a URL that now answers GET with 200 is removed
     * on the next check of its post, and the HEAD-only cache is not reused.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_post_clears_stored_row_once_url_works(): void {
        $this->stub_codes( 404, 200 );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'current_time' )->justReturn( '2026-11-24 10:00:00' );
        Functions\expect( 'get_site_transient' )->once()->with( 'statute_seo_link_status_' . md5( self::URL ) )->andReturn( false );

        $wpdb            = new BrokenLinkWpdbFake();
        $wpdb->existing  = array(
            array(
                'id'             => 42,
                'url_hash'       => sha1( self::URL ),
                'first_detected' => '2026-11-21 10:00:00',
            ),
        );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $service = $this->service_for_test_url();

        $summary = $service->check_post( 7 );

        $this->assertSame( 0, $summary['broken'] );
        $this->assertSame( 1, $summary['removed'] );
        $this->assertCount( 1, $wpdb->queries );
        $this->assertStringContainsString( 'DELETE FROM', $wpdb->queries[0] );
        $this->assertStringContainsString( '42', $wpdb->queries[0] );
    }

    /**
     * A cached 404 from before the linked page went live is checked again
     * instead of being recorded as a broken link.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_post_rechecks_a_cached_failure(): void {
        $this->stub_codes( 200, null );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'current_time' )->justReturn( '2026-11-28 21:18:35' );
        Functions\expect( 'get_site_transient' )->once()->with( 'statute_seo_link_status_' . md5( self::URL ) )->andReturn(
            array(
                'ok'            => false,
                'status_code'   => 404,
                'error_message' => null,
            )
        );

        $wpdb            = new BrokenLinkWpdbFake();
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        $summary = $this->service_for_test_url()->check_post( 7 );

        $this->assertSame( 1, $summary['checked'] );
        $this->assertSame( 0, $summary['broken'] );
        $this->assertSame( array(), $wpdb->inserts );
    }

    /**
     * A cached working result is reused without a request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_links_reuses_a_cached_success(): void {
        Functions\expect( 'wp_safe_remote_head' )->never();
        Functions\expect( 'get_site_transient' )->once()->andReturn(
            array(
                'ok'            => true,
                'status_code'   => 200,
                'error_message' => null,
            )
        );

        $results = $this->service_for_test_url()->check_links( array( self::URL ) );

        $this->assertTrue( $results[ self::URL ]['ok'] );
    }

    /**
     * With the default settings only internal links are collected for checking; external ones need the opt-in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_extract_links_skips_external_links_unless_turned_on(): void {
        $stored = array();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( &$stored ) {
                return 'statute_seo_settings' === $name ? $stored : $fallback;
            }
        );
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'url_to_postid' )->justReturn( 0 );
        Functions\when( 'get_post_field' )->justReturn( '<a href="https://example.test/about/">About</a> <a href="https://other.test/page">Other</a>' );

        $service = new BrokenLinkService();
        $this->assertSame( array( 'https://example.test/about/' ), $service->extract_links( 3 ) );

        $stored = array( 'broken_links' => array( 'check_external' => true ) );
        $this->assertSame( array( 'https://example.test/about/', 'https://other.test/page' ), $service->extract_links( 3 ) );
    }
}
