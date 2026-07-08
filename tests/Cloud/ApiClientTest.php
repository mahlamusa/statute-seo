<?php
/**
 * Tests for ApiClient.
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
use StatuteSeo\Cloud\OAuthClient;

/**
 * ApiClient test suite.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientTest extends TestCase {

    /**
     * Set up Brain\Monkey and stub translator.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias( function( $thing ) {
            return $thing instanceof \WP_Error;
        } );
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * ApiClient should extract a specific error message from flat JSON response when status >= 400.
     *
     * @return void
     */
    public function test_request_extracts_specific_error_message_from_json(): void {
        $account = new Account(
            'acc_123',
            'test@test.com',
            'pro',
            'mock-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $oauth = Mockery::mock( OAuthClient::class );

        // Mock wp_remote_request
        $response_body = '{"message": "You have run out of AI credits. Please upgrade your subscription.", "code": "out_of_credits"}';
        $mock_response = array(
            'body'     => $response_body,
            'response' => array(
                'code' => 402,
            ),
        );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( $mock_response );

        Functions\expect( 'wp_remote_retrieve_response_code' )
            ->once()
            ->with( $mock_response )
            ->andReturn( 402 );

        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->with( $mock_response )
            ->andReturn( $response_body );

        $client = new ApiClient( $store, $oauth );
        $result = $client->generate_meta( 12, 'hash' );

        $this->assertTrue( is_wp_error( $result ) );
        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertSame( 'You have run out of AI credits. Please upgrade your subscription.', $result->get_error_message() );
    }

    /**
     * ApiClient should extract a nested error message from JSON response when status >= 400.
     *
     * @return void
     */
    public function test_request_extracts_nested_error_message_from_json(): void {
        $account = new Account(
            'acc_123',
            'test@test.com',
            'pro',
            'mock-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $oauth = Mockery::mock( OAuthClient::class );

        // Mock wp_remote_request
        $response_body = '{"error": {"code": "credits_exhausted", "message": "Insufficient credits to submit job.", "credit_balance": 0}}';
        $mock_response = array(
            'body'     => $response_body,
            'response' => array(
                'code' => 429,
            ),
        );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( $mock_response );

        Functions\expect( 'wp_remote_retrieve_response_code' )
            ->once()
            ->with( $mock_response )
            ->andReturn( 429 );

        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->with( $mock_response )
            ->andReturn( $response_body );

        $client = new ApiClient( $store, $oauth );
        $result = $client->generate_meta( 12, 'hash' );

        $this->assertTrue( is_wp_error( $result ) );
        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertSame( 'Insufficient credits to submit job.', $result->get_error_message() );
    }

    /**
     * ApiClient should extract and format a flat error string from JSON response when status >= 400.
     *
     * @return void
     */
    public function test_request_extracts_flat_error_string_from_json(): void {
        $account = new Account(
            'acc_123',
            'test@test.com',
            'pro',
            'mock-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $oauth = Mockery::mock( OAuthClient::class );

        // Mock wp_remote_request
        $response_body = '{"error": "plan_upgrade_required"}';
        $mock_response = array(
            'body'     => $response_body,
            'response' => array(
                'code' => 403,
            ),
        );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( $mock_response );

        Functions\expect( 'wp_remote_retrieve_response_code' )
            ->once()
            ->with( $mock_response )
            ->andReturn( 403 );

        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->with( $mock_response )
            ->andReturn( $response_body );

        $client = new ApiClient( $store, $oauth );
        $result = $client->generate_meta( 12, 'hash' );

        $this->assertTrue( is_wp_error( $result ) );
        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertSame( 'Plan Upgrade Required', $result->get_error_message() );
    }

    /**
     * ApiClient should fall back to generic error message if JSON is invalid or lacks message/error keys.
     *
     * @return void
     */
    public function test_request_falls_back_to_generic_error_message(): void {
        $account = new Account(
            'acc_123',
            'test@test.com',
            'pro',
            'mock-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $oauth = Mockery::mock( OAuthClient::class );

        $mock_response = array(
            'body'     => 'Not Found',
            'response' => array(
                'code' => 404,
            ),
        );

        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( $mock_response );

        Functions\expect( 'wp_remote_retrieve_response_code' )
            ->once()
            ->with( $mock_response )
            ->andReturn( 404 );

        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->with( $mock_response )
            ->andReturn( 'Not Found' );

        $client = new ApiClient( $store, $oauth );
        $result = $client->generate_meta( 12, 'hash' );

        $this->assertTrue( is_wp_error( $result ) );
        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertSame( 'Statute Cloud returned an error.', $result->get_error_message() );
    }

    /**
     * test_prune_stale_jobs_triggers_action
     *
     * @return void
     */
    public function test_prune_stale_jobs_triggers_action(): void {
        $store  = Mockery::mock( CredentialStore::class );
        $oauth  = Mockery::mock( OAuthClient::class );
        $client = new ApiClient( $store, $oauth );

        // Mock transients to not block pruning
        Functions\when( 'get_transient' )->alias( function( $transient ) {
            return false;
        } );
        Functions\when( 'set_transient' )->justReturn( true );

        // Mock apply_filters for TTL
        Functions\when( 'apply_filters' )->alias( function( $filter, $val ) {
            if ( 'statute_seo_pending_job_ttl' === $filter ) {
                return 3600; // 1 hour
            }
            return $val;
        } );

        // Mock pending jobs option
        $now        = time();
        $stale_time = $now - 4000; // > 3600 sec
        $fresh_time = $now - 1000; // < 3600 sec

        $jobs = array(
            'job_stale' => array(
                'post_id'      => 101,
                'type'         => 'optimize',
                'submitted_at' => $stale_time,
            ),
            'job_fresh' => array(
                'post_id'      => 102,
                'type'         => 'optimize',
                'submitted_at' => $fresh_time,
            ),
        );

        Functions\when( 'get_option' )->alias( function( $option, $default = array() ) use ( $jobs ) {
            if ( 'statute_seo_pending_jobs' === $option ) {
                return $jobs;
            }
            return $default;
        } );

        // We expect update_option to be called with the pruned list (only job_fresh remaining)
        $expected_updated = array(
            'job_fresh' => array(
                'post_id'      => 102,
                'type'         => 'optimize',
                'submitted_at' => $fresh_time,
            ),
        );
        Functions\expect( 'update_option' )
            ->once()
            ->with( 'statute_seo_pending_jobs', $expected_updated, false )
            ->andReturn( true );

        // We expect the action to be triggered for the stale job
        Monkey\Actions\expectDone( 'statute_seo_pending_job_pruned' )
            ->once()
            ->with( 'job_stale', $jobs['job_stale'] );

        // Invoke the private prune_stale_jobs method
        $ref = new \ReflectionMethod( ApiClient::class, 'prune_stale_jobs' );
        $ref->setAccessible( true );
        $ref->invoke( $client );

        $this->assertTrue( true );
    }
}
