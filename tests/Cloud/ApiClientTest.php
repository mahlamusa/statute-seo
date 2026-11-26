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
use StatuteSeo\Cloud\CloudSiteUrl;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Utils\TimeLimit;
use WP_Error;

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
        // No site address remembered: job submissions are not held back.
        Functions\when( 'get_option' )->justReturn( '' );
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

    /**
     * A locked organization keeps its code, status and support email, so the error mapper can say why it is locked and whom to contact.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_keeps_organization_status_on_423(): void {
        $account = new Account( 'acc_123', 'test@test.com', 'free', 'mock-token', 'mock-refresh-token', 'mock-webhook-secret', time() + 3600 );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $mock_response = array( 'response' => array( 'code' => 423 ) );
        Functions\expect( 'wp_remote_request' )->once()->andReturn( $mock_response );
        Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( 423 );
        Functions\expect( 'wp_remote_retrieve_body' )
            ->once()
            ->andReturn( '{"error":"organization_locked","organization_status":"suspended","support_email":"support@statute.test"}' );

        $result = ( new ApiClient( $store, Mockery::mock( OAuthClient::class ) ) )->generate_meta( 12, 'hash' );

        $this->assertSame( 'api_error', $result->get_error_code() );
        $this->assertSame(
            array(
                'status'              => 423,
                'code'                => 'organization_locked',
                'organization_status' => 'suspended',
                'support_email'       => 'support@statute.test',
            ),
            $result->get_error_data()
        );
    }

    /**
     * Coded 5xx bodies Statute Cloud sends while it is up but cannot serve the request.
     *
     * @since 1.0.0
     *
     * @return array<string, array{int, string, string, string}> Status, body, expected code and message.
     */
    public static function structured_server_error_provider(): array {
        return array(
            'nested provider_unavailable 503'  => array( 503, '{"error":{"code":"provider_unavailable","message":"The AI provider is unavailable."}}', 'provider_unavailable', 'The AI provider is unavailable.' ),
            'nested no_provider_available 503' => array( 503, '{"error":{"code":"no_provider_available","message":"No provider is available."}}', 'no_provider_available', 'No provider is available.' ),
            'nested serp_not_configured 503'   => array( 503, '{"error":{"code":"serp_not_configured","message":"Search data is not configured."}}', 'serp_not_configured', 'Search data is not configured.' ),
            'nested render_failed 502'         => array( 502, '{"error":{"code":"render_failed","message":"The image could not be rendered."}}', 'render_failed', 'The image could not be rendered.' ),
            'nested image_fetch_failed 502'    => array( 502, '{"error":{"code":"image_fetch_failed"}}', 'image_fetch_failed', 'Statute Cloud returned an error.' ),
            'flat code 503'                    => array( 503, '{"code":"no_provider_available","message":"All providers unhealthy"}', 'no_provider_available', 'All providers unhealthy' ),
            'string error 503'                 => array( 503, '{"error":"serp_not_configured"}', 'serp_not_configured', 'Serp Not Configured' ),
        );
    }

    /**
     * A coded 5xx returns that error and does not mark the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @dataProvider structured_server_error_provider
     *
     * @param int    $status  HTTP status to simulate.
     * @param string $body    Response body.
     * @param string $code    Expected WP_Error code.
     * @param string $message Expected WP_Error message.
     *
     * @return void
     */
    public function test_structured_server_error_returns_coded_error_without_unreachable_transient( int $status, string $body, string $code, string $message ): void {
        $this->mock_response( $status, $body );
        Functions\expect( 'set_transient' )->never();

        $result = $this->new_client()->generate_meta( 12, 'hash' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( $code, $result->get_error_code() );
        $this->assertSame( $message, $result->get_error_message() );
        $this->assertSame( $status, $result->get_error_data()['status'] );
        $this->assertSame( $code, $result->get_error_data()['code'] );
    }

    /**
     * 5xx bodies that carry no Statute error code.
     *
     * @since 1.0.0
     *
     * @return array<string, array{int, string}> Status and body.
     */
    public static function plain_server_error_provider(): array {
        return array(
            'empty 502'         => array( 502, '' ),
            'html 503'          => array( 503, '<html><body>Service Unavailable</body></html>' ),
            'empty 504'         => array( 504, '' ),
            'json without code' => array( 503, '{"message":"Server Error"}' ),
        );
    }

    /**
     * A 5xx without a coded body still marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @dataProvider plain_server_error_provider
     *
     * @param int    $status HTTP status to simulate.
     * @param string $body   Response body.
     *
     * @return void
     */
    public function test_plain_server_error_marks_cloud_unreachable( int $status, string $body ): void {
        $this->mock_response( $status, $body );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $result = $this->new_client()->generate_meta( 12, 'hash' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( $status, $result->get_error_data()['status'] );
    }

    /**
     * A network error or timeout marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_network_error_marks_cloud_unreachable(): void {
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $result = $this->new_client()->generate_meta( 12, 'hash' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
    }

    /**
     * A timeout on a call with a longer timeout, such as the image call, means Statute Cloud is slow: it does not mark the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_timeout_on_a_slow_call_does_not_mark_cloud_unreachable(): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 60001 milliseconds with 0 bytes received' ) );
        Functions\expect( 'set_transient' )->never();

        $result = $this->new_client()->generate_images(
            array(
                'prompt'       => 'A red fox',
                'style'        => 'photo',
                'aspect_ratio' => '1:1',
                'count'        => 1,
            )
        );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_timeout', $result->get_error_code() );
        $this->assertSame( 504, $result->get_error_data()['status'] );
    }

    /**
     * Search Console calls that wait on Google.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: callable}> Each case calls one Search Console method.
     */
    public static function gsc_call_provider(): array {
        return array(
            'exchange-session' => array( static fn ( ApiClient $client ) => $client->gsc_exchange_session( 'session-token' ) ),
            'property'         => array( static fn ( ApiClient $client ) => $client->gsc_select_property( 'https://example.com/' ) ),
            'proxy'            => array( static fn ( ApiClient $client ) => $client->gsc_proxy( 'webmasters.sites.list' ) ),
            'coverage'         => array( static fn ( ApiClient $client ) => $client->gsc_coverage() ),
            'properties'       => array( static fn ( ApiClient $client ) => $client->gsc_properties() ),
            'disconnect'       => array( static fn ( ApiClient $client ) => $client->gsc_disconnect() ),
        );
    }

    /**
     * A Search Console call waits 30 seconds, and a timeout on it does not mark the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @dataProvider gsc_call_provider
     *
     * @param callable $call Calls one Search Console method on the client.
     *
     * @return void
     */
    public function test_gsc_call_waits_on_google_without_marking_cloud_unreachable( callable $call ): void {
        $timeout = null;
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturnUsing(
                function ( $url, $args ) use ( &$timeout ) {
                    $timeout = $args['timeout'];
                    return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received' );
                }
            );
        Functions\expect( 'set_transient' )->never();

        $result = $call( $this->new_client() );

        $this->assertSame( 30, $timeout );
        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_timeout', $result->get_error_code() );
    }

    /**
     * A connection failure on a call with a longer timeout still marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_connection_failure_on_a_slow_call_marks_cloud_unreachable(): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect to api.statuteseo.com port 443' ) );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $result = $this->new_client()->generate_images(
            array(
                'prompt'       => 'A red fox',
                'style'        => 'photo',
                'aspect_ratio' => '1:1',
                'count'        => 1,
            )
        );

        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
    }

    /**
     * A timeout on a batch submission still marks the cloud unreachable, which holds back a second, charged submission.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_timeout_on_a_batch_marks_cloud_unreachable(): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30001 milliseconds' ) );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $this->assertSame( 'cloud_unreachable', $this->new_client()->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) )->get_error_code() );
    }

    /**
     * A connect timeout on a slow call means the cloud cannot be reached, so it marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_connect_timeout_on_a_slow_call_marks_cloud_unreachable(): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\expect( 'wp_remote_request' )
            ->once()
            ->andReturn( new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out after 60000 milliseconds' ) );
        Functions\expect( 'set_transient' )->once();

        $result = $this->new_client()->generate_images(
            array(
                'prompt'       => 'A red fox',
                'style'        => 'photo',
                'aspect_ratio' => '1:1',
                'count'        => 1,
            )
        );

        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
    }

    /**
     * Proxy timeout statuses without a coded body.
     *
     * @since 1.0.0
     *
     * @return array<string, array{int, string}> Status and body.
     */
    public static function proxy_timeout_provider(): array {
        return array(
            'web server gateway timeout' => array( 504, '<html><head><title>504 Gateway Time-out</title></head></html>' ),
            'Cloudflare timeout'         => array( 524, '<html><body>A timeout occurred</body></html>' ),
        );
    }

    /**
     * A proxy that stops waiting for the image call returns cloud_timeout and does not mark the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @dataProvider proxy_timeout_provider
     *
     * @param int    $status HTTP status to simulate.
     * @param string $body   Response body.
     *
     * @return void
     */
    public function test_proxy_timeout_on_a_slow_call_does_not_mark_cloud_unreachable( int $status, string $body ): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $this->mock_response( $status, $body );
        Functions\expect( 'set_transient' )->never();

        $result = $this->new_client()->generate_images(
            array(
                'prompt'       => 'A red fox',
                'style'        => 'photo',
                'aspect_ratio' => '1:1',
                'count'        => 1,
            )
        );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_timeout', $result->get_error_code() );
        $this->assertSame( 504, $result->get_error_data()['status'] );
    }

    /**
     * A proxy timeout on a batch submission still marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_proxy_timeout_on_a_batch_marks_cloud_unreachable(): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $this->mock_response( 524, '' );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $this->assertSame( 'cloud_unreachable', $this->new_client()->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) )->get_error_code() );
    }

    /**
     * Each call with whether it raises the PHP time limit, and to what.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: callable(ApiClient): mixed, 1: int}> Call and the expected limit after a 30 second start.
     */
    public static function time_limit_call_provider(): array {
        $raised = static function ( int $timeout ): int {
            return $timeout + TimeLimit::MARGIN;
        };

        return array(
            'write tools (5 s)'           => array( static fn ( ApiClient $c ) => $c->write_tools(), 30 ),
            'writing ticket (10 s)'       => array( static fn ( ApiClient $c ) => $c->write( 'ticket', array( 'tool' => 'shorten' ) ), 30 ),
            'og image (5 s)'              => array( static fn ( ApiClient $c ) => $c->og_image_generate( array( 'title' => 'T' ) ), 30 ),
            'image generation (95 s)'     => array( static fn ( ApiClient $c ) => $c->generate_images( array( 'prompt' => 'A red fox' ) ), $raised( 95 ) ),
            'image alt batch (30 s)'      => array( static fn ( ApiClient $c ) => $c->image_alt_batch( array( array( 'attachment_id' => 1 ) ) ), $raised( 30 ) ),
            'batch job submission (30 s)' => array( static fn ( ApiClient $c ) => $c->post_batch_job( 'meta/batch', array( 'posts' => array() ) ), $raised( 30 ) ),
            'search console (30 s)'       => array( static fn ( ApiClient $c ) => $c->gsc_coverage(), $raised( 30 ) ),
        );
    }

    /**
     * Only calls that may wait 30 seconds or more raise a 30 second PHP time limit; shorter calls leave it.
     *
     * @dataProvider time_limit_call_provider
     *
     * @since 1.0.0
     *
     * @param callable $call     Call on the client.
     * @param int      $expected Time limit expected after the call.
     *
     * @return void
     */
    public function test_only_long_waits_raise_the_php_time_limit( callable $call, int $expected ): void {
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_remote_request' )->justReturn( array() );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{}' );
        $limit = ini_get( 'max_execution_time' );

        try {
            set_time_limit( 30 );
            $call( $this->new_client() );
            $this->assertSame( (string) $expected, ini_get( 'max_execution_time' ) );
        } finally {
            set_time_limit( (int) $limit );
        }
    }

    /**
     * A 429 rate_limited answer keeps the seconds of its Retry-After header; a date or a missing header is left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rate_limited_keeps_retry_after_seconds(): void {
        $body = '{"code":"rate_limited","message":"Too many requests."}';
        foreach ( array(
            '45'                            => 45,
            'Fri, 14 Nov 2026 10:00:00 GMT' => null,
            ''                              => null,
        ) as $header => $expected ) {
            $this->mock_response( 429, $body );
            Functions\expect( 'wp_remote_retrieve_header' )->once()->with( Mockery::any(), 'retry-after' )->andReturn( (string) $header );

            $data = $this->new_client()->generate_meta( 12, 'hash' )->get_error_data();

            $this->assertSame( 'rate_limited', $data['code'] );
            $this->assertSame( $expected, $data['retry_after'] ?? null, (string) $header );
        }
    }

    /**
     * An expired token is refreshed through the unreachable-aware helper, and its error is returned without a request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_expired_token_that_cannot_refresh_sends_no_request(): void {
        $account = new Account( 'acc_123', 'test@test.com', 'pro', 'mock-token', 'mock-refresh-token', 'mock-webhook-secret', time() - 60 );
        $store   = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );
        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'refresh_expired_token' )->once()->with( $account )->andReturn( new WP_Error( 'cloud_unreachable', 'Unreachable' ) );
        $oauth->shouldNotReceive( 'refresh_token' );
        Functions\expect( 'wp_remote_request' )->never();

        $result = ( new ApiClient( $store, $oauth ) )->generate_meta( 12, 'hash' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
    }

    /**
     * A 401 still refreshes the token directly, because Statute Cloud just answered.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_401_retry_refreshes_without_unreachable_gate(): void {
        $account   = new Account( 'acc_123', 'test@test.com', 'pro', 'stale-token', 'mock-refresh-token', 'mock-webhook-secret', time() + 3600 );
        $refreshed = new Account( 'acc_123', 'test@test.com', 'pro', 'new-token', 'new-refresh-token', 'mock-webhook-secret', time() + 3600 );
        $store     = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account, $refreshed );
        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'refresh_token' )->once()->with( $account )->andReturn( $refreshed );
        $oauth->shouldNotReceive( 'refresh_expired_token' );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            function ( $response ) {
                return $response['response']['code'];
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            function ( $response ) {
                return $response['body'];
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $calls = 0;
        Functions\expect( 'wp_remote_request' )->twice()->andReturnUsing(
            function () use ( &$calls ) {
                ++$calls;
                return array(
                    'response' => array( 'code' => 1 === $calls ? 401 : 200 ),
                    'body'     => '{"pages":[]}',
                );
            }
        );

        $result = ( new ApiClient( $store, $oauth ) )->gsc_coverage();

        $this->assertSame( array( 'pages' => array() ), $result );
    }

    /**
     * Every job submission is held back while the site address differs from the one Statute Cloud has.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_submissions_are_not_sent_after_a_move(): void {
        $this->site_moved_from( 'https://old.example.test/' );
        Functions\expect( 'wp_remote_request' )->never();
        $client = $this->new_client();

        $results = array(
            $client->generate_meta( 12, 'hash' ),
            $client->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) ),
            $client->image_alt_batch( array() ),
            $client->faq( array( 'post_id' => 12 ) ),
            $client->cloud_audit( array( 'site_url' => 'https://example.test/' ) ),
            $client->write( 'tickets', array( 'action' => 'freeform' ) ),
            $client->write( 'jobs', array( 'action' => 'freeform' ) ),
        );

        foreach ( $results as $result ) {
            $this->assertInstanceOf( WP_Error::class, $result );
            $this->assertSame( 'site_moved', $result->get_error_code() );
        }
    }

    /**
     * A writing request is a JSON POST under /v1/write with the site token and returns the decoded body.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_write_posts_to_the_write_endpoint(): void {
        $this->remembered( array() );
        $sent = array();
        Functions\when( 'wp_remote_request' )->alias(
            static function ( $url, $args ) use ( &$sent ) {
                $sent = array(
                    'url'  => $url,
                    'args' => $args,
                );
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"ticket":"abc"}' );

        $result = $this->new_client()->write( 'tickets', array( 'action' => 'freeform' ) );

        $this->assertSame( array( 'ticket' => 'abc' ), $result );
        $this->assertStringEndsWith( '/v1/write/tickets', $sent['url'] );
        $this->assertSame( 'POST', $sent['args']['method'] );
        $this->assertSame( '{"action":"freeform"}', $sent['args']['body'] );
        $this->assertSame( 'Bearer mock-token', $sent['args']['headers']['Authorization'] );
    }

    /**
     * A validation answer keeps the names of the fields it rejected, so a feature can tell an action Statute Cloud does not offer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_validation_error_keeps_the_rejected_field_names(): void {
        $this->remembered( array() );
        Functions\when( 'wp_remote_request' )->justReturn( array() );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 422 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"message":"The selected action is invalid.","errors":{"action":["The selected action is invalid."],"input.posts":["Required."]}}' );

        $result = $this->new_client()->write( 'tickets', array( 'action' => 'voice.learn' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $data = $result->get_error_data();
        $this->assertSame( 422, $data['status'] );
        $this->assertSame( array( 'action', 'input.posts' ), $data['invalid_fields'] );
        $this->assertSame( 'The selected action is invalid.', $result->get_error_message() );
    }

    /**
     * Cancelling a batch and reading the account still reach Statute Cloud after a move.
     *
     * Cancelling refunds the jobs, and the account read is how the plugin
     * learns the address Statute Cloud has.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_and_account_still_sent_after_a_move(): void {
        $this->site_moved_from( 'https://old.example.test/' );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\expect( 'wp_remote_request' )->times( 3 )->andReturn( array() );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"cancelled":1,"refunded":0,"site_url":"https://old.example.test/"}' );
        $client = $this->new_client();

        $this->assertIsArray( $client->cancel_batch( 'batch_1' ) );
        $this->assertIsArray( $client->report_unapplied_edits( 'job_1' ) );
        $this->assertIsArray( $client->get_account() );
    }

    /**
     * Dropped optimize edits are reported with a bodyless POST to the job's unapplied endpoint.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_report_unapplied_edits_posts_to_the_job_without_a_body(): void {
        $sent = array();
        Functions\expect( 'wp_remote_request' )->once()->andReturnUsing(
            static function ( $url, $args ) use ( &$sent ) {
                $sent = array( $url, $args );
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"job 1","refunded":3}' );

        $result = $this->new_client()->report_unapplied_edits( 'job 1' );

        $this->assertSame(
            array(
                'job_id'   => 'job 1',
                'refunded' => 3,
            ),
            $result
        );
        $this->assertStringEndsWith( '/v1/jobs/job%201/unapplied', $sent[0] );
        $this->assertSame( 'POST', $sent[1]['method'] );
        $this->assertArrayNotHasKey( 'body', $sent[1] );
    }

    /**
     * The same address apart from a trailing slash or letter case is not a move.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_same_address_in_other_case_is_sent(): void {
        $this->site_moved_from( 'HTTPS://Example.TEST' );
        Functions\when( 'set_transient' )->justReturn( true );
        $this->mock_response( 202, '{"job_id":"job_1","status":"queued"}' );

        $this->assertNotInstanceOf( WP_Error::class, $this->new_client()->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) ) );
    }

    /**
     * An http home connected from an https request still submits jobs on a request without TLS.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_http_home_connected_over_https_is_sent(): void {
        $this->remembered( array( CloudSiteUrl::OPTION => 'https://example.test/' ) );
        Functions\when( 'home_url' )->alias(
            static function ( $path = '', $scheme = null ) {
                return 'https' === $scheme ? 'https://example.test/' : 'http://example.test/';
            }
        );
        Functions\when( 'set_transient' )->justReturn( true );
        $this->mock_response( 202, '{"job_id":"job_1","status":"queued"}' );

        $this->assertNotInstanceOf( WP_Error::class, $this->new_client()->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) ) );
    }

    /**
     * A job submission is held back when the callback address changed since connecting, as after switching to Plain permalinks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_job_submission_is_not_sent_after_callback_address_changed(): void {
        $this->remembered( array( CloudSiteUrl::CALLBACK_OPTION => 'https://example.test/wp-json/statute-seo/v1/cloud-callback' ) );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'rest_url' )->justReturn( 'https://example.test/index.php?rest_route=/statute-seo/v1/cloud-callback' );
        Functions\expect( 'wp_remote_request' )->never();

        $result = $this->new_client()->post_batch_job( 'generate-meta/batch', array( 'posts' => array() ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'site_moved', $result->get_error_code() );
    }

    /**
     * The account read remembers the site address Statute Cloud reports, and forgets it when none is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_account_read_remembers_site_address(): void {
        $options = array();
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( &$options ) {
                return $options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            static function ( $name, $value ) use ( &$options ) {
                $options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            static function ( $name ) use ( &$options ) {
                unset( $options[ $name ] );
                return true;
            }
        );

        $this->mock_response( 200, '{"site_url":"https://example.test/"}' );
        $this->new_client()->get_account();
        $this->assertSame( 'https://example.test/', $options[ CloudSiteUrl::OPTION ] );

        $this->mock_response( 200, '{"plan":"free"}' );
        $this->new_client()->get_account();
        $this->assertArrayNotHasKey( CloudSiteUrl::OPTION, $options );
    }

    /**
     * Pretend Statute Cloud has another address for this site than `https://example.test/`.
     *
     * @since 1.0.0
     *
     * @param string $site_url Address Statute Cloud has.
     *
     * @return void
     */
    private function site_moved_from( string $site_url ): void {
        $this->remembered( array( CloudSiteUrl::OPTION => $site_url ) );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
    }

    /**
     * Stub get_option() with the addresses remembered for the connection.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $options Remembered options keyed by name.
     *
     * @return void
     */
    private function remembered( array $options ): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( $options ) {
                return $options[ $name ] ?? $fallback;
            }
        );
    }

    /**
     * Mock one HTTP response from Statute Cloud.
     *
     * @since 1.0.0
     *
     * @param int    $status HTTP status.
     * @param string $body   Response body.
     *
     * @return void
     */
    private function mock_response( int $status, string $body ): void {
        $response = array(
            'body'     => $body,
            'response' => array( 'code' => $status ),
        );

        Functions\expect( 'wp_remote_request' )->once()->andReturn( $response );
        Functions\expect( 'wp_remote_retrieve_response_code' )->once()->andReturn( $status );
        Functions\expect( 'wp_remote_retrieve_body' )->once()->andReturn( $body );
    }

    /**
     * Build a client for a connected account with a valid token.
     *
     * @since 1.0.0
     *
     * @return ApiClient Client under test.
     */
    private function new_client(): ApiClient {
        $account = new Account( 'acc_123', 'test@test.com', 'pro', 'mock-token', 'mock-refresh-token', 'mock-webhook-secret', time() + 3600 );
        $store   = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        return new ApiClient( $store, Mockery::mock( OAuthClient::class ) );
    }
}
