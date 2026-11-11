<?php
/**
 * Tests for OAuthClient.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OAuthClient;
use WP_Error;

/**
 * OAuthClient test suite.
 *
 * @covers \StatuteSeo\Cloud\OAuthClient
 */
class OAuthClientTest extends TestCase {

    /**
     * Options table stand-in holding the refresh lock.
     *
     * @var FakeClaimDb
     */
    private FakeClaimDb $db;

    /**
     * Set up Brain\Monkey and the WordPress helpers OAuthClient uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof \WP_Error;
            }
        );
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
        Filters\expectApplied( 'statute_seo_oauth_base_url' )->andReturn( 'https://connect.example.test' );
        $this->db        = new FakeClaimDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Build an account whose refresh token can be exchanged.
     *
     * @since 1.0.0
     *
     * @return Account The test account.
     */
    private function account(): Account {
        return new Account( 'site_1', 'owner@example.test', 'free', 'old-access', 'old-refresh', 'old-secret', time() - 10 );
    }

    /**
     * The refresh request must include the public client_id; the cloud
     * rejects refresh_token grants without it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_token_sends_client_id(): void {
        $sent = null;
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) use ( &$sent ) {
                $this->assertArrayHasKey( 'statute_seo_cloud_refresh_lock', $this->db->rows );
                $sent = array(
                    'url'  => $url,
                    'body' => json_decode( $args['body'], true ),
                );
                return array(
                    'response' => array( 'code' => 200 ),
                    'body'     => wp_json_encode(
                        array(
                            'access_token'  => 'new-access',
                            'refresh_token' => 'new-refresh',
                            'expires_in'    => 3600,
                        )
                    ),
                );
            }
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'save_account' )->once();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( Account::class, $result );
        $this->assertSame( 'new-access', $result->get_access_token() );
        $this->assertSame( 'https://connect.example.test/oauth/token', $sent['url'] );
        $this->assertSame(
            array(
                'grant_type'    => 'refresh_token',
                'client_id'     => 'statute-seo',
                'refresh_token' => 'old-refresh',
            ),
            $sent['body']
        );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A refresh token or client that Connect rejects disconnects, so the admin is asked to reconnect.
     *
     * @since 1.0.0
     *
     * @dataProvider rejected_refresh_provider
     *
     * @param int    $status HTTP status Connect answers with.
     * @param string $body   Response body.
     *
     * @return void
     */
    public function test_rejected_refresh_disconnects( int $status, string $body ): void {
        Functions\expect( 'wp_remote_post' )->once()->andReturn(
            array(
                'response' => array( 'code' => $status ),
                'body'     => $body,
            )
        );
        Functions\expect( 'set_transient' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'disconnect' )->once();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'refresh_failed', $result->get_error_code() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Rejections Connect answers for a dead, reused or foreign refresh token or an unknown client.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: int, 1: string}>
     */
    public static function rejected_refresh_provider(): array {
        return array(
            'invalid grant'              => array( 400, '{"error":"invalid_grant"}' ),
            'missing refresh token'      => array( 400, '{"error":"invalid_request"}' ),
            'expired or revoked refresh' => array( 401, '{"error":"invalid_request","hint":"Token has been revoked"}' ),
            'unknown client'             => array( 401, '{"error":"invalid_client"}' ),
        );
    }

    /**
     * A rate limited, failing or unreachable Connect keeps the account and marks the cloud unreachable.
     *
     * @since 1.0.0
     *
     * @dataProvider retryable_refresh_provider
     *
     * @param array|WP_Error $response The wp_remote_post() result.
     *
     * @return void
     */
    public function test_retryable_refresh_failure_keeps_account( $response ): void {
        Functions\expect( 'wp_remote_post' )->once()->andReturn( $response );
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'disconnect' )->never();
        $store->shouldReceive( 'save_account' )->never();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Refresh answers that say nothing about the refresh token itself.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: array|WP_Error}>
     */
    public static function retryable_refresh_provider(): array {
        return array(
            'rate limited'     => array(
                array(
                    'response' => array( 'code' => 429 ),
                    'body'     => '{"error":"rate_limited"}',
                ),
            ),
            'server error'     => array(
                array(
                    'response' => array( 'code' => 500 ),
                    'body'     => '{"message":"Server Error"}',
                ),
            ),
            'maintenance page' => array(
                array(
                    'response' => array( 'code' => 503 ),
                    'body'     => '<html>Down for maintenance</html>',
                ),
            ),
            'non JSON success' => array(
                array(
                    'response' => array( 'code' => 200 ),
                    'body'     => '<html>Proxy page</html>',
                ),
            ),
            'transport error'  => array( new WP_Error( 'http_request_failed', 'cURL error 28' ) ),
        );
    }

    /**
     * When another request already rotated the token, reuse it instead of
     * presenting the old refresh token again (which would revoke everything).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_reuses_token_rotated_by_another_request(): void {
        $rotated = new Account( 'site_1', 'owner@example.test', 'free', 'other-access', 'other-refresh', 'old-secret', time() + 3600 );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $rotated );
        $store->shouldNotReceive( 'save_account' );

        Functions\expect( 'wp_remote_post' )->never();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( $rotated, $result );
    }

    /**
     * While another request holds the lock, wait for its result rather than
     * sending a second refresh.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_waits_for_lock_holder(): void {
        $rotated = new Account( 'site_1', 'owner@example.test', 'free', 'other-access', 'other-refresh', 'old-secret', time() + 3600 );

        $held = (string) time();
        $this->db->rows['statute_seo_cloud_refresh_lock'] = $held;
        Functions\expect( 'wp_remote_post' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $rotated );

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( $rotated, $result );
        $this->assertSame( array( 'statute_seo_cloud_refresh_lock' => $held ), $this->db->rows );
    }

    /**
     * When another request takes the lock just before this one, only that request
     * refreshes; this one waits for its result instead of sending the refresh token too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_overlapping_refresh_does_not_send_refresh_token_twice(): void {
        $rotated = new Account( 'site_1', 'owner@example.test', 'free', 'other-access', 'other-refresh', 'old-secret', time() + 3600 );

        $this->db->before_insert = function (): void {
            $this->db->before_insert                          = null;
            $this->db->rows['statute_seo_cloud_refresh_lock'] = (string) time();
        };
        Functions\expect( 'wp_remote_post' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $rotated );

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( $rotated, $result );
        $this->assertArrayHasKey( 'statute_seo_cloud_refresh_lock', $this->db->rows );
    }

    /**
     * A lock left by a request that died is taken over, so the refresh still runs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stale_refresh_lock_is_taken_over(): void {
        $this->db->rows['statute_seo_cloud_refresh_lock'] = (string) ( time() - 31 );
        Functions\expect( 'wp_remote_post' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'body'     => wp_json_encode(
                    array(
                        'access_token'  => 'new-access',
                        'refresh_token' => 'new-refresh',
                        'expires_in'    => 3600,
                    )
                ),
            )
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'save_account' )->once();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( 'new-access', $result->get_access_token() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A refresh that outlived the lock age, so another request took the lock over,
     * leaves that request's lock in place when it finishes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_refresh_that_lost_the_lock_keeps_the_new_holders_lock(): void {
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function () {
                $this->db->rows['statute_seo_cloud_refresh_lock'] = time() . '-other';
                return array(
                    'response' => array( 'code' => 200 ),
                    'body'     => wp_json_encode(
                        array(
                            'access_token'  => 'new-access',
                            'refresh_token' => 'new-refresh',
                            'expires_in'    => 3600,
                        )
                    ),
                );
            }
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'save_account' )->once();

        ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( array( 'statute_seo_cloud_refresh_lock' => time() . '-other' ), $this->db->rows );
    }

    /**
     * The authorize URL carries the site callback address from rest_url(),
     * encoded so its query string survives on sites with plain permalinks,
     * and the flow keeps the address as sent so the callback can remember it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_authorization_flow_sends_webhook_url(): void {
        $sent   = null;
        $stored = null;
        Functions\when( 'set_transient' )->alias(
            function ( $name, $value ) use ( &$stored ) {
                $stored = $value;
                return true;
            }
        );
        Functions\expect( 'rest_url' )->once()->with( 'statute-seo/v1/cloud-callback' )->andReturn( 'https://example.test/?rest_route=/statute-seo/v1/cloud-callback' );
        Functions\when( 'add_query_arg' )->alias(
            function ( $query, $url ) use ( &$sent ) {
                $sent = $query;
                return $url;
            }
        );

        ( new OAuthClient( Mockery::mock( CredentialStore::class ) ) )->start_authorization_flow( 'https://example.test/wp-admin/admin.php', 'https://example.test/', '' );

        $this->assertSame( 'https%3A%2F%2Fexample.test%2F%3Frest_route%3D%2Fstatute-seo%2Fv1%2Fcloud-callback', $sent['webhook_url'] );
        $this->assertSame( 'https://example.test/?rest_route=/statute-seo/v1/cloud-callback', $stored['webhook_url'] );
    }

    /**
     * Revoking posts the access token to the cloud revoke endpoint with a
     * short timeout.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_revoke_token_posts_token_to_revoke_endpoint(): void {
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) {
                $this->assertSame( 'https://connect.example.test/oauth/revoke', $url );
                $this->assertSame( 5, $args['timeout'] );
                $this->assertSame( array( 'token' => 'old-access' ), json_decode( $args['body'], true ) );
                return array(
                    'response' => array( 'code' => 200 ),
                    'body'     => '{}',
                );
            }
        );

        ( new OAuthClient( Mockery::mock( CredentialStore::class ) ) )->revoke_token( 'old-access' );
    }

    /**
     * A transport failure while revoking is ignored rather than surfaced.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_revoke_token_ignores_transport_error(): void {
        Functions\expect( 'wp_remote_post' )->once()->andReturn( new WP_Error( 'http_request_failed', 'timeout' ) );

        ( new OAuthClient( Mockery::mock( CredentialStore::class ) ) )->revoke_token( 'old-access' );

        $this->addToAssertionCount( 1 );
    }
}
