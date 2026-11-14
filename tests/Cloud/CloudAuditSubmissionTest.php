<?php
/**
 * Tests for ApiClient::cloud_audit() submission.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\OAuthClient;
use WP_Error;

/**
 * Covers the new service-agnostic cloud audit submission method.
 *
 * @covers \StatuteSeo\Cloud\ApiClient::cloud_audit
 */
class CloudAuditSubmissionTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Set up Brain\Monkey, stub translator, and reset captured state.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        // No site address remembered: job submissions are not held back.
        Functions\when( 'get_option' )->justReturn( '' );
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias(
            function ( $value ) {
                return json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stub for wp_json_encode() in unit tests.
            }
        );
        $this->stub_pending_jobs();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build a connected Account stub.
     *
     * @return Account
     */
    private function build_account(): Account {
        return new Account(
            'acc_123',
            'test@example.test',
            'starter',
            'mock-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );
    }

    /**
     * Successful 202 response stores a `cloud_audit` pending row and returns
     * a JobReceipt populated from the body.
     *
     * @return void
     */
    public function test_cloud_audit_posts_to_v1_audit_and_stores_pending_row(): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->build_account() );
        $oauth = Mockery::mock( OAuthClient::class );

        $captured_url  = null;
        $captured_args = null;

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturnUsing(
                function ( $url, $args ) use ( &$captured_url, &$captured_args ) {
                    $captured_url  = $url;
                    $captured_args = $args;
                    return array(
                        'body'     => '{"job_id":"job_abc","status":"queued","eta_seconds":30}',
                        'response' => array( 'code' => 202 ),
                    );
                }
            );

        Functions\expect( 'wp_remote_retrieve_response_code' )->andReturn( 202 );
        Functions\expect( 'wp_remote_retrieve_body' )->andReturn(
            '{"job_id":"job_abc","status":"queued","eta_seconds":30}'
        );

        $client = new ApiClient( $store, $oauth );
        $result = $client->cloud_audit(
            array(
                'site_url' => 'https://example.test',
                'post_id'  => 42,
                'options'  => array(
                    'depth'             => 'site',
                    'include_backlinks' => true,
                    'max_keywords'      => 100,
                ),
            )
        );

        $this->assertInstanceOf( JobReceipt::class, $result );
        $this->assertSame( 'job_abc', $result->job_id );
        $this->assertSame( 'queued', $result->status );
        $this->assertSame( 30, $result->eta_seconds );

        $this->assertIsString( $captured_url );
        $this->assertStringEndsWith( '/v1/audit', $captured_url );
        $this->assertStringNotContainsString( '/v1/external', $captured_url );

        $this->assertIsArray( $captured_args );
        $this->assertSame( 'POST', $captured_args['method'] );

        // Pending row stored under correct shape.
        $this->assertIsArray( $this->pending_jobs );
        $this->assertArrayHasKey( 'job_abc', $this->pending_jobs );
        $row = $this->pending_jobs['job_abc'];
        $this->assertSame( 'cloud_audit', $row['type'] );
        $this->assertSame( 42, $row['post_id'] );
    }

    /**
     * Site-level audits (no post_id supplied) store the pending row with
     * post_id = 0.
     *
     * @return void
     */
    public function test_cloud_audit_defaults_post_id_to_zero_for_site_level(): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->build_account() );
        $oauth = Mockery::mock( OAuthClient::class );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn(
                array(
                    'body'     => '{"job_id":"job_site","status":"queued","eta_seconds":15}',
                    'response' => array( 'code' => 202 ),
                )
            );
        Functions\expect( 'wp_remote_retrieve_response_code' )->andReturn( 202 );
        Functions\expect( 'wp_remote_retrieve_body' )->andReturn(
            '{"job_id":"job_site","status":"queued","eta_seconds":15}'
        );

        $client = new ApiClient( $store, $oauth );
        $result = $client->cloud_audit( array( 'site_url' => 'https://example.test' ) );

        $this->assertInstanceOf( JobReceipt::class, $result );
        $this->assertIsArray( $this->pending_jobs );
        $this->assertArrayHasKey( 'job_site', $this->pending_jobs );
        $this->assertSame( 0, $this->pending_jobs['job_site']['post_id'] );
        $this->assertSame( 'cloud_audit', $this->pending_jobs['job_site']['type'] );
    }

    /**
     * 422 validation error → WP_Error preserving HTTP status + API code; no
     * pending row stored.
     *
     * @return void
     */
    public function test_cloud_audit_422_returns_wp_error_with_status_and_code(): void {
        $body = '{"code":"validation_failed","message":"Invalid site_url"}';
        $this->assert_error_envelope_for_status( 422, $body, 'validation_failed' );
    }

    /**
     * 426 plan_upgrade_required → WP_Error preserving HTTP status + API code.
     *
     * @return void
     */
    public function test_cloud_audit_426_returns_wp_error_with_plan_upgrade_required(): void {
        $body = '{"code":"plan_upgrade_required","message":"Upgrade required"}';
        $this->assert_error_envelope_for_status( 426, $body, 'plan_upgrade_required' );
    }

    /**
     * 429 rate-limit / credit depletion → WP_Error preserving HTTP status +
     * API code.
     *
     * @return void
     */
    public function test_cloud_audit_429_returns_wp_error_with_status_and_code(): void {
        $body = '{"code":"rate_limited","message":"Slow down"}';
        $this->assert_error_envelope_for_status( 429, $body, 'rate_limited' );
    }

    /**
     * 503 no_provider_available transient → WP_Error preserving HTTP status
     * + API code (so callers can branch on the documented case).
     *
     * @return void
     */
    public function test_cloud_audit_503_returns_wp_error_with_no_provider_available(): void {
        $body = '{"code":"no_provider_available","message":"All providers unhealthy"}';
        $this->assert_error_envelope_for_status( 503, $body, 'no_provider_available' );
    }

    /**
     * Shared assertion helper for the four error-status cases. Verifies the
     * returned WP_Error carries `status` and `code` in its data payload,
     * that no pending row is stored on error, and that the coded error does
     * not mark the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @param int    $status   HTTP status to simulate.
     * @param string $body     Raw response body.
     * @param string $api_code Expected API code on the WP_Error data array.
     *
     * @return void
     */
    private function assert_error_envelope_for_status( int $status, string $body, string $api_code ): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->build_account() );
        $oauth = Mockery::mock( OAuthClient::class );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn(
                array(
                    'body'     => $body,
                    'response' => array( 'code' => $status ),
                )
            );
        Functions\expect( 'wp_remote_retrieve_response_code' )->andReturn( $status );
        Functions\expect( 'wp_remote_retrieve_body' )->andReturn( $body );
        Functions\when( 'wp_remote_retrieve_header' )->justReturn( '' );

        $client = new ApiClient( $store, $oauth );
        $result = $client->cloud_audit( array( 'site_url' => 'https://example.test' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $data = $result->get_error_data();
        $this->assertIsArray( $data );
        $this->assertArrayHasKey( 'status', $data );
        $this->assertSame( $status, $data['status'] );
        $this->assertArrayHasKey( 'code', $data );
        $this->assertSame( $api_code, $data['code'] );

        // No pending row stored on error, and a coded error never marks the cloud unreachable.
        $this->assertSame( array(), $this->pending_jobs );
        $this->assertArrayNotHasKey( ApiClient::UNREACHABLE_TRANSIENT, $this->transients );
    }
}
