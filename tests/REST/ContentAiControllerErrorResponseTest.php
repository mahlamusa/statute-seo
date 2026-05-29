<?php
/**
 * Regression tests for ContentAiController::error_response() WP_Error → HTTP status mapping.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\REST\ContentAiController;
use WP_Error;
use WP_REST_Response;

/**
 * Pins the contract that ContentAiController::error_response() depends on for
 * resolving HTTP status codes from WP_Errors raised by ApiClient::request().
 *
 * Regression guard for spec 053: ApiClient transport-level WP_Errors
 * (`not_connected`, `cloud_unreachable` from a network failure,
 * `invalid_response`) MUST be left bare — i.e. without a `data['status']`
 * key — so this controller's ERROR_STATUS_MAP fallback continues to assign
 * the correct HTTP status (e.g. 503 for `not_connected`). Conversely,
 * HTTP-status WP_Errors (>= 400, including 426 plan_upgrade_required) MUST
 * carry `data['status']` so that explicit status wins over the fallback map.
 *
 * @covers \StatuteSeo\REST\ContentAiController
 * @since 1.0.0
 */
class ContentAiControllerErrorResponseTest extends TestCase {

    /**
     * Initialize Brain\Monkey and stub WP helpers used by the controller.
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
     * Tear down Brain\Monkey between tests.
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
     * A bare `not_connected` WP_Error (no `data['status']`) must resolve to
     * HTTP 503 via the ERROR_STATUS_MAP fallback — NOT to 0 or any other
     * value an over-broad enrichment in ApiClient::request() might inject.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_response_uses_fallback_map_for_bare_not_connected_error(): void {
        $error = new WP_Error(
            'not_connected',
            'Statute Cloud is not connected.'
        );

        $response = $this->invoke_error_response( $error );

        $this->assertInstanceOf( WP_REST_Response::class, $response );
        $this->assertSame( 503, $response->get_status() );

        $data = $response->get_data();
        $this->assertSame( 'not_connected', $data['code'] );
        $this->assertFalse( $data['success'] );
    }

    /**
     * A bare `cloud_unreachable` WP_Error (no `data['status']`) — which is
     * what ApiClient::request() raises on a wp_remote_request transport
     * failure — must resolve to HTTP 503 via the ERROR_STATUS_MAP fallback.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_response_uses_fallback_map_for_bare_cloud_unreachable_error(): void {
        $error = new WP_Error(
            'cloud_unreachable',
            'Statute Cloud unreachable.'
        );

        $response = $this->invoke_error_response( $error );

        $this->assertSame( 503, $response->get_status() );
    }

    /**
     * The legitimate post-fix enrichment path: a WP_Error of code
     * `upgrade_required` (raised by ApiClient on HTTP 426) carrying
     * `data['status'] => 426` must produce HTTP 426 — proving the explicit
     * status still wins over the fallback map for HTTP-status responses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_error_response_honors_explicit_status_for_http_status_error(): void {
        $error = new WP_Error(
            'upgrade_required',
            'Please update Statute SEO.',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );

        $response = $this->invoke_error_response( $error );

        $this->assertSame( 426, $response->get_status() );

        $data = $response->get_data();
        $this->assertSame( 'upgrade_required', $data['code'] );
    }

    /**
     * Invoke the private error_response() method on a fresh controller.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error The error to convert.
     *
     * @return WP_REST_Response
     */
    private function invoke_error_response( WP_Error $error ): WP_REST_Response {
        $controller = new ContentAiController();
        $method     = new ReflectionMethod( ContentAiController::class, 'error_response' );
        $method->setAccessible( true );
        return $method->invoke( $controller, $error );
    }
}
