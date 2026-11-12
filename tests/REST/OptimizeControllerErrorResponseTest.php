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
use WP_REST_Request;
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
     * A locked organization uses the cloud error body, so the dialog explains the lock.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_organization_locked_uses_the_cloud_error_body(): void {
        $response = $this->error_response(
            new WP_Error(
                'api_error',
                'Organization Locked',
                array(
                    'status'              => 423,
                    'code'                => 'organization_locked',
                    'organization_status' => 'deleted',
                )
            )
        );

        $this->assertSame( 423, $response->get_status() );
        $this->assertSame( 'organization_locked', $response->get_data()['code'] );
        $this->assertSame( 'support', $response->get_data()['cta'] );
    }

    /**
     * Users without the Content Optimizer permission are told which permission they need and who gives it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permission_denial_says_who_can(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\when( 'rest_authorization_required_code' )->justReturn( 403 );

        $denied = ( new OptimizeController() )->check_permission( new WP_REST_Request() );

        $this->assertInstanceOf( WP_Error::class, $denied );
        $this->assertSame( 'rest_forbidden', $denied->get_error_code() );
        $this->assertSame( 'Optimizing with AI needs the Content Optimizer permission of Statute SEO. Ask a site administrator to give it to your role in the Role Manager.', $denied->get_error_message() );
        $this->assertSame( array( 'status' => 403 ), $denied->get_error_data() );
    }

    /**
     * Users with the Content Optimizer permission may run it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_optimizers_are_allowed(): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) {
                return 'statute_seo_optimizer' === $cap;
            }
        );

        $this->assertTrue( ( new OptimizeController() )->check_permission( new WP_REST_Request() ) );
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
