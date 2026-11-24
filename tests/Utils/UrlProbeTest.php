<?php
/**
 * Tests for UrlProbe.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\UrlProbe;
use WP_Error;

/**
 * HEAD is trusted only below 400; anything else is retried with GET.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\UrlProbe
 */
class UrlProbeTest extends TestCase {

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
     * Tear down Brain\Monkey.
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
     * Build a response array with the given status code.
     *
     * @since 1.0.0
     *
     * @param int $code HTTP status code.
     *
     * @return array Response array.
     */
    private function response( int $code ): array {
        return array( 'response' => array( 'code' => $code ) );
    }

    /**
     * A 2xx HEAD response is returned without a GET request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_successful_head_makes_no_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( $this->response( 200 ) );
        Functions\expect( 'wp_safe_remote_get' )->never();

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/', array() )['response']['code'] );
    }

    /**
     * A 4xx HEAD response is retried with GET and the GET response returned.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_error_status_falls_back_to_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( $this->response( 404 ) );
        Functions\expect( 'wp_safe_remote_get' )->once()->andReturn( $this->response( 200 ) );

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/', array( 'timeout' => 3 ) )['response']['code'] );
    }

    /**
     * The GET fallback caps the body size and keeps HEAD's redirect default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_fallback_limits_size_and_redirects(): void {
        Functions\expect( 'wp_remote_head' )->once()->with( 'https://example.test/a.jpg', array( 'timeout' => 5 ) )->andReturn( $this->response( 404 ) );
        Functions\expect( 'wp_remote_get' )->once()->with(
            'https://example.test/a.jpg',
            array(
                'timeout'             => 5,
                'redirection'         => 0,
                'limit_response_size' => 65536,
            )
        )->andReturn( $this->response( 200 ) );

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/a.jpg', array( 'timeout' => 5 ), false )['response']['code'] );
    }

    /**
     * A caller redirect count is used on both requests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_fallback_keeps_caller_redirection(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->with( 'https://example.test/', array( 'redirection' => 5 ) )->andReturn( $this->response( 404 ) );
        Functions\expect( 'wp_safe_remote_get' )->once()->with(
            'https://example.test/',
            array(
                'redirection'         => 5,
                'limit_response_size' => 65536,
            )
        )->andReturn( $this->response( 200 ) );

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/', array( 'redirection' => 5 ) )['response']['code'] );
    }

    /**
     * A 5xx HEAD response is retried with GET.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_server_error_falls_back_to_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( $this->response( 503 ) );
        Functions\expect( 'wp_safe_remote_get' )->once()->andReturn( $this->response( 200 ) );

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/', array() )['response']['code'] );
    }

    /**
     * A failed HEAD request is retried with GET.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_request_error_falls_back_to_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect: Connection refused' ) );
        Functions\expect( 'wp_safe_remote_get' )->once()->andReturn( $this->response( 200 ) );

        $this->assertSame( 200, UrlProbe::request( 'https://example.test/', array() )['response']['code'] );
    }

    /**
     * A HEAD that timed out (cURL error 28) is returned without a GET request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_curl_timeout_makes_no_get(): void {
        Functions\expect( 'wp_safe_remote_head' )->once()->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received' ) );
        Functions\expect( 'wp_safe_remote_get' )->never();

        $this->assertInstanceOf( WP_Error::class, UrlProbe::request( 'https://example.test/', array() ) );
    }

    /**
     * A HEAD timeout reported without the cURL code makes no GET request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_head_timed_out_message_makes_no_get(): void {
        Functions\expect( 'wp_remote_head' )->once()->andReturn( new WP_Error( 'http_request_failed', 'Resolving timed out after 5000 milliseconds' ) );
        Functions\expect( 'wp_remote_get' )->never();

        $this->assertInstanceOf( WP_Error::class, UrlProbe::request( 'https://example.test/', array(), false ) );
    }

    /**
     * With safe off, the plain wp_remote_* functions are used.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unsafe_uses_plain_remote_functions(): void {
        Functions\expect( 'wp_remote_head' )->once()->andReturn( $this->response( 404 ) );
        Functions\expect( 'wp_remote_get' )->once()->andReturn( $this->response( 404 ) );
        Functions\expect( 'wp_safe_remote_head' )->never();
        Functions\expect( 'wp_safe_remote_get' )->never();

        $this->assertSame( 404, UrlProbe::request( 'http://localhost/a.jpg', array(), false )['response']['code'] );
    }
}
