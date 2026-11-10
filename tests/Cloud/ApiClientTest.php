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
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof \WP_Error;
            }
        );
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

        // Mock wp_remote_request.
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

        // Mock wp_remote_request.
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
        $this->assertSame(
            array(
                'status'         => 429,
                'code'           => 'credits_exhausted',
                'credit_balance' => 0,
            ),
            $result->get_error_data()
        );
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

        // Mock wp_remote_request.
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
     * A 426 plan gate keeps the plan_upgrade_required code and both plans.
     *
     * @return void
     */
    public function test_request_keeps_plan_gate_details_on_426(): void {
        $account = new Account( 'acc_123', 'test@test.com', 'free', 'mock-token', 'mock-refresh-token', 'mock-webhook-secret', time() + 3600 );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $mock_response = array( 'response' => array( 'code' => 426 ) );
        Functions\expect( 'wp_remote_request' )->once()->andReturn( $mock_response );
        Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 426 );
        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->andReturn( '{"error":"plan_upgrade_required","current_plan":"free","required_plan":"starter"}' );

        $result = ( new ApiClient( $store, Mockery::mock( OAuthClient::class ) ) )->generate_meta( 12, 'hash' );

        $this->assertSame( 'upgrade_required', $result->get_error_code() );
        $this->assertSame(
            array(
                'status'        => 426,
                'code'          => 'plan_upgrade_required',
                'current_plan'  => 'free',
                'required_plan' => 'starter',
            ),
            $result->get_error_data()
        );
    }
}
