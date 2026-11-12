<?php
/**
 * Tests for CallbackLockdownExemption.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\CallbackLockdownExemption;
use WP_Error;

/**
 * Covers letting Statute Cloud callbacks past a site REST lockdown while
 * every other route keeps the error the site configured.
 *
 * @covers \StatuteSeo\Cloud\CallbackLockdownExemption
 */
class CallbackLockdownExemptionTest extends TestCase {

    /**
     * The WP global held before each test.
     *
     * @var mixed
     */
    private $previous_wp;

    /**
     * Set up Brain\Monkey and stub WordPress helpers.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'untrailingslashit' )->alias(
            static function ( $value ) {
                return rtrim( $value, '/\\' );
            }
        );
        $this->previous_wp = $GLOBALS['wp'] ?? null;
    }

    /**
     * Restore the WP global and tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        $GLOBALS['wp'] = $this->previous_wp; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Point the current request at a REST route, as WordPress does for both
     * pretty /wp-json/ URLs and the ?rest_route= query form.
     *
     * @param mixed $route The rest_route query var.
     *
     * @return void
     */
    private function request_route( $route ): void {
        $GLOBALS['wp'] = (object) array( 'query_vars' => array( 'rest_route' => $route ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * A lockdown error stand-in.
     *
     * @return WP_Error
     */
    private function lockdown_error(): WP_Error {
        return new WP_Error( 'rest_not_logged_in', 'Only logged in users can use the REST API.', array( 'status' => 401 ) );
    }

    /**
     * The filter runs after every default and typical lockdown filter.
     *
     * @return void
     */
    public function test_registers_late_on_rest_authentication_errors(): void {
        $exemption = new CallbackLockdownExemption();
        $exemption->register_hooks();

        $this->assertSame( PHP_INT_MAX, has_filter( 'rest_authentication_errors', array( $exemption, 'allow_cloud_callback' ) ) );
    }

    /**
     * Callback routes, job results and the ownership challenge, have their lockdown error cleared.
     *
     * @dataProvider callback_routes
     *
     * @param string $route The rest_route query var.
     *
     * @return void
     */
    public function test_clears_error_for_cloud_callback_route( string $route ): void {
        $this->request_route( $route );

        $this->assertNull( ( new CallbackLockdownExemption() )->allow_cloud_callback( $this->lockdown_error() ) );
    }

    /**
     * Routes WordPress dispatches to the callback handler.
     *
     * @return array<string, array{0: string}>
     */
    public static function callback_routes(): array {
        return array(
            'job id'                  => array( '/statute-seo/v1/cloud-callback/job_abc-123' ),
            'trailing slash'          => array( '/statute-seo/v1/cloud-callback/job_abc-123/' ),
            'mixed case'              => array( '/Statute-SEO/v1/Cloud-Callback/job1' ),
            'ownership challenge'     => array( '/statute-seo/v1/cloud-callback' ),
            'challenge with slash'    => array( '/statute-seo/v1/cloud-callback/' ),
            'challenge in mixed case' => array( '/Statute-SEO/v1/Cloud-Callback' ),
        );
    }

    /**
     * Any other route keeps the error the site configured.
     *
     * @dataProvider other_routes
     *
     * @param mixed $route The rest_route query var.
     *
     * @return void
     */
    public function test_keeps_error_for_other_routes( $route ): void {
        $this->request_route( $route );
        $error = $this->lockdown_error();

        $this->assertSame( $error, ( new CallbackLockdownExemption() )->allow_cloud_callback( $error ) );
    }

    /**
     * Routes that must never be let through.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function other_routes(): array {
        return array(
            'core users'           => array( '/wp/v2/users' ),
            'plugin admin route'   => array( '/statute-seo/v1/cloud/connect' ),
            'callback name prefix' => array( '/statute-seo/v1/cloud-callbacks' ),
            'callback prefix'      => array( '/statute-seo/v1/cloud-callback/job1/extra' ),
            'callback as suffix'   => array( '/wp/v2/users/statute-seo/v1/cloud-callback/job1' ),
            'callback in a query'  => array( '/wp/v2/users?x=/statute-seo/v1/cloud-callback/job1' ),
            'other namespace'      => array( '/other/v1/cloud-callback/job1' ),
            'batch'                => array( '/batch/v1' ),
            'not a string'         => array( array( '/statute-seo/v1/cloud-callback/job1' ) ),
            'empty'                => array( '' ),
        );
    }

    /**
     * Without a parsed request there is no route to exempt.
     *
     * @return void
     */
    public function test_keeps_error_without_wp_global(): void {
        unset( $GLOBALS['wp'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $error = $this->lockdown_error();

        $this->assertSame( $error, ( new CallbackLockdownExemption() )->allow_cloud_callback( $error ) );
    }

    /**
     * A result that is not an error passes through untouched on the callback route.
     *
     * @dataProvider non_error_results
     *
     * @param mixed $result Earlier filter result.
     *
     * @return void
     */
    public function test_passes_non_errors_through( $result ): void {
        $this->request_route( '/statute-seo/v1/cloud-callback/job1' );

        $this->assertSame( $result, ( new CallbackLockdownExemption() )->allow_cloud_callback( $result ) );
    }

    /**
     * Results that are not errors.
     *
     * @return array<string, array{0: mixed}>
     */
    public static function non_error_results(): array {
        return array(
            'null' => array( null ),
            'true' => array( true ),
        );
    }
}
