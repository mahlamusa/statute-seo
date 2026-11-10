<?php
/**
 * Tests for the optimize REST error responses.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\REST\OptimizeController;
use WP_Error;
use WP_REST_Response;

/**
 * Cloud errors the browser can act on use the shared cloud error body; the
 * rest keep the optimize error body.
 *
 * @covers \StatuteSeo\REST\OptimizeController
 * @since 1.0.0
 */
class OptimizeControllerErrorResponseTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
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
     * Out of credits opens the credits dialog.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_credits_exhausted_uses_the_cloud_error_body(): void {
        $response = $this->error_response(
            new WP_Error(
                'api_error',
                'Out of credits.',
                array(
                    'status' => 429,
                    'code'   => 'credits_exhausted',
                )
            )
        );

        $this->assertSame( 402, $response->get_status() );
        $this->assertSame( 'insufficient_credits', $response->get_data()['code'] );
        $this->assertSame( 'top_up', $response->get_data()['cta'] );
    }

    /**
     * Not connected opens the Connect dialog.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_not_connected_uses_the_cloud_error_body(): void {
        $response = $this->error_response( new WP_Error( 'not_connected', 'Not connected.' ) );

        $this->assertSame( 'not_connected', $response->get_data()['code'] );
        $this->assertSame( 'connect', $response->get_data()['cta'] );
    }

    /**
     * Local and other cloud errors keep the optimize error body.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_errors_keep_the_optimize_error_body(): void {
        $local = $this->error_response( new WP_Error( OptimizeService::NO_SCOPE, 'Pick a scope.' ) );
        $this->assertSame( 400, $local->get_status() );
        $this->assertSame( 'Pick a scope.', $local->get_data()['error'] );

        $rate_limited = $this->error_response(
            new WP_Error(
                'api_error',
                'Slow down.',
                array(
                    'status' => 429,
                    'code'   => 'rate_limited',
                )
            )
        );
        $this->assertSame( 429, $rate_limited->get_status() );
        $this->assertSame( 'rate_limited', $rate_limited->get_data()['code'] );
    }

    /**
     * Call the private error_response() method.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error to convert.
     *
     * @return WP_REST_Response Response.
     */
    private function error_response( WP_Error $error ): WP_REST_Response {
        $method = new ReflectionMethod( OptimizeController::class, 'error_response' );
        $method->setAccessible( true );

        return $method->invoke( new OptimizeController(), $error );
    }
}
