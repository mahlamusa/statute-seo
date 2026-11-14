<?php
/**
 * Tests for CloudErrorMapper.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\CloudErrorMapper;
use WP_Error;

/**
 * Covers mapping cloud errors to the not connected, credits and plan dialogs.
 *
 * @covers \StatuteSeo\Cloud\CloudErrorMapper
 */
class CloudErrorMapperTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub the translator.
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
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Missing credentials, a failed refresh and a lasting 401 ask the user to connect.
     *
     * @return void
     */
    public function test_maps_not_connected(): void {
        $errors = array(
            new WP_Error( 'not_connected', 'x' ),
            new WP_Error( 'refresh_failed', 'x' ),
            new WP_Error( 'api_error', 'x', array( 'status' => 401 ) ),
        );

        foreach ( $errors as $error ) {
            $mapped = CloudErrorMapper::map( $error );
            $this->assertSame( CloudErrorMapper::NOT_CONNECTED, $mapped['code'] );
            $this->assertSame( 'connect', $mapped['cta'] );
            $this->assertSame( 409, $mapped['status'] );
        }
    }

    /**
     * A 429 with credits_exhausted, as Statute Connect sends it, means no credits.
     *
     * @return void
     */
    public function test_maps_credits_exhausted_429(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Insufficient credits to submit job.',
                array(
                    'status'         => 429,
                    'code'           => 'credits_exhausted',
                    'credit_balance' => 3,
                )
            )
        );

        $this->assertSame( CloudErrorMapper::INSUFFICIENT_CREDITS, $mapped['code'] );
        $this->assertSame( 'top_up', $mapped['cta'] );
        $this->assertSame( 402, $mapped['status'] );
        $this->assertSame( 3, $mapped['credit_balance'] );
    }

    /**
     * A 402 means no credits whatever the code.
     *
     * @return void
     */
    public function test_maps_402(): void {
        $mapped = CloudErrorMapper::map( new WP_Error( 'api_error', 'x', array( 'status' => 402 ) ) );

        $this->assertSame( CloudErrorMapper::INSUFFICIENT_CREDITS, $mapped['code'] );
        $this->assertNull( $mapped['credit_balance'] );
    }

    /**
     * A 429 without credits_exhausted is rate limiting and passes through.
     *
     * @return void
     */
    public function test_rate_limit_passes_through(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Too Many Attempts.',
                array(
                    'status' => 429,
                    'code'   => '',
                )
            )
        );

        $this->assertSame( 'api_error', $mapped['code'] );
        $this->assertSame( 'Too Many Attempts.', $mapped['message'] );
        $this->assertSame( '', $mapped['cta'] );
        $this->assertSame( 429, $mapped['status'] );
    }

    /**
     * A 429 rate_limited with a known wait says when to try again.
     *
     * @return void
     */
    public function test_rate_limited_says_when_to_try_again(): void {
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === (int) $number ? $single : $plural;
            }
        );

        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Too many requests.',
                array(
                    'status'      => 429,
                    'code'        => 'rate_limited',
                    'retry_after' => 1,
                )
            )
        );

        $this->assertSame( 'Too many requests. Try again in 1 second.', $mapped['message'] );
        $this->assertSame( 429, $mapped['status'] );
    }

    /**
     * A 426 plan gate asks the user to upgrade and keeps the plans.
     *
     * @return void
     */
    public function test_maps_plan_gate(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'upgrade_required',
                'x',
                array(
                    'status'        => 426,
                    'code'          => 'plan_upgrade_required',
                    'current_plan'  => 'free',
                    'required_plan' => 'starter',
                )
            )
        );

        $this->assertSame( CloudErrorMapper::PLAN_REQUIRED, $mapped['code'] );
        $this->assertSame( 'upgrade', $mapped['cta'] );
        $this->assertSame( 426, $mapped['status'] );
        $this->assertSame( 'free', $mapped['current_plan'] );
        $this->assertSame( 'starter', $mapped['required_plan'] );
    }

    /**
     * A 426 without the plan code means the plugin is outdated and passes through.
     *
     * @return void
     */
    public function test_outdated_plugin_passes_through(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'upgrade_required',
                'Please update Statute SEO.',
                array(
                    'status' => 426,
                    'code'   => '',
                )
            )
        );

        $this->assertSame( 'upgrade_required', $mapped['code'] );
        $this->assertSame( '', $mapped['cta'] );
    }

    /**
     * A 423 site_locked, sent for a site removed or paused in Statute Cloud, asks the user to reconnect.
     *
     * @return void
     */
    public function test_maps_site_locked(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Site Locked',
                array(
                    'status' => 423,
                    'code'   => 'site_locked',
                )
            )
        );

        $this->assertSame( CloudErrorMapper::SITE_LOCKED, $mapped['code'] );
        $this->assertSame( 'This site was removed from or paused in Statute Cloud. Reconnect it from the settings page.', $mapped['message'] );
        $this->assertSame( 'connect', $mapped['cta'] );
        $this->assertSame( 423, $mapped['status'] );
    }

    /**
     * A 423 organization_locked says why the organization is locked, from the status Statute Cloud sends.
     *
     * @since 1.0.0
     *
     * @dataProvider organization_locked_cases
     *
     * @param array<string, string> $data     Error data besides status and code.
     * @param string                $expected Expected message.
     *
     * @return void
     */
    public function test_maps_organization_locked( array $data, string $expected ): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Organization Locked',
                array_merge(
                    array(
                        'status' => 423,
                        'code'   => 'organization_locked',
                    ),
                    $data
                )
            )
        );

        $this->assertSame( CloudErrorMapper::ORGANIZATION_LOCKED, $mapped['code'] );
        $this->assertSame( $expected, $mapped['message'] );
        $this->assertSame( 'support', $mapped['cta'] );
        $this->assertSame( 423, $mapped['status'] );
        $this->assertSame( '', $mapped['support_email'] );
    }

    /**
     * A locked organization answer keeps the support email Statute Cloud sends, when it is a valid address.
     *
     * @since 1.0.0
     *
     * @dataProvider support_email_cases
     *
     * @param mixed  $sent     Support email in the error data.
     * @param string $expected Support email in the mapped error.
     *
     * @return void
     */
    public function test_organization_locked_keeps_a_valid_support_email( $sent, string $expected ): void {
        Functions\when( 'sanitize_email' )->alias( 'trim' );
        Functions\when( 'is_email' )->alias(
            static function ( string $email ) {
                return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
            }
        );

        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Organization Locked',
                array(
                    'status'        => 423,
                    'code'          => 'organization_locked',
                    'support_email' => $sent,
                )
            )
        );

        $this->assertSame( $expected, $mapped['support_email'] );
    }

    /**
     * Support emails Statute Cloud may send and what the mapper keeps.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: mixed, 1: string}> Cases.
     */
    public static function support_email_cases(): array {
        return array(
            'valid'     => array( 'support@statute.test', 'support@statute.test' ),
            'empty'     => array( '', '' ),
            'not email' => array( 'javascript:alert(1)', '' ),
            'not text'  => array( 42, '' ),
        );
    }

    /**
     * Organization statuses and the message each gets; an unknown status is never shown.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: array<string, string>, 1: string}> Cases.
     */
    public static function organization_locked_cases(): array {
        $general = 'Your Statute Cloud organization is locked, so AI features are paused. Contact Statute Cloud support to restore it.';

        return array(
            'suspended'      => array(
                array( 'organization_status' => 'suspended' ),
                'Your Statute Cloud organization is suspended, so AI features are paused on every site it owns. Contact Statute Cloud support to find out why and to restore it.',
            ),
            'deleted'        => array(
                array( 'organization_status' => 'deleted' ),
                'Your Statute Cloud organization was deleted, so this site can no longer use AI features. Contact Statute Cloud support if this is a mistake.',
            ),
            'unknown status' => array( array( 'organization_status' => '<b>frozen</b>' ), $general ),
            'no status'      => array( array(), $general ),
        );
    }

    /**
     * A job held back because the site address changed keeps its message and asks the user to reconnect.
     *
     * @return void
     */
    public function test_maps_site_moved(): void {
        $mapped = CloudErrorMapper::map( new WP_Error( 'site_moved', 'Reconnect to keep using AI.' ) );

        $this->assertSame( CloudErrorMapper::SITE_MOVED, $mapped['code'] );
        $this->assertSame( 'Reconnect to keep using AI.', $mapped['message'] );
        $this->assertSame( 'connect', $mapped['cta'] );
        $this->assertSame( 409, $mapped['status'] );
    }

    /**
     * A 423 without the site_locked code passes through.
     *
     * @return void
     */
    public function test_other_423_passes_through(): void {
        $mapped = CloudErrorMapper::map(
            new WP_Error(
                'api_error',
                'Locked',
                array(
                    'status' => 423,
                    'code'   => '',
                )
            )
        );

        $this->assertSame( 'api_error', $mapped['code'] );
        $this->assertSame( 'Locked', $mapped['message'] );
        $this->assertSame( '', $mapped['cta'] );
    }

    /**
     * Errors without an HTTP status get a sensible one.
     *
     * @return void
     */
    public function test_default_status(): void {
        $this->assertSame( 503, CloudErrorMapper::map( new WP_Error( 'cloud_unreachable', 'x' ) )['status'] );
        $this->assertSame( 500, CloudErrorMapper::map( new WP_Error( 'invalid_response', 'x' ) )['status'] );
    }

    /**
     * The REST response carries the mapped body and status.
     *
     * @return void
     */
    public function test_to_rest_response(): void {
        $response = CloudErrorMapper::to_rest_response(
            new WP_Error(
                'upgrade_required',
                'x',
                array(
                    'status' => 426,
                    'code'   => 'plan_upgrade_required',
                )
            )
        );

        $this->assertSame( 426, $response->get_status() );
        $this->assertSame( CloudErrorMapper::PLAN_REQUIRED, $response->get_data()['code'] );
        $this->assertArrayNotHasKey( 'status', $response->get_data() );
    }
}
