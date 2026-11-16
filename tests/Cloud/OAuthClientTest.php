<?php
/**
 * Tests for OAuthClient.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use ArrayObject;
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
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
        Functions\when( 'wp_cache_delete' )->justReturn( true );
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
     * A credential store that starts with the test account and keeps what is saved.
     *
     * @since 1.0.0
     *
     * @return CredentialStore The store, expecting one save.
     */
    private function saving_store(): CredentialStore {
        $stored = $this->account();
        $store  = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturnUsing(
            static function () use ( &$stored ) {
                return $stored;
            }
        );
        $store->shouldReceive( 'save_account' )->once()->andReturnUsing(
            static function ( Account $account ) use ( &$stored ) {
                $stored = $account;
            }
        );

        return $store;
    }

    /**
     * Record the names of transients deleted during the test.
     *
     * @since 1.0.0
     *
     * @return ArrayObject Names of the deleted transients, in order.
     */
    private function record_deleted_transients(): ArrayObject {
        $deleted = new ArrayObject();
        Functions\when( 'delete_transient' )->alias(
            function ( $name ) use ( $deleted ) {
                $deleted[] = $name;
                return true;
            }
        );

        return $deleted;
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

        $store   = $this->saving_store();
        $deleted = $this->record_deleted_transients();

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
        $this->assertSame( array( ApiClient::UNREACHABLE_TRANSIENT ), $deleted->getArrayCopy() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * New tokens that could not be saved are never used: the site keeps its old
     * tokens and retries the refresh later, which Statute Cloud accepts while the
     * new access token is unused.
     *
     * @since 1.0.0
     *
     * @dataProvider unsaved_tokens_provider
     *
     * @param bool $read_back_nothing Whether the store reads back no account at all.
     *
     * @return void
     */
    public function test_refresh_whose_tokens_were_not_saved_is_retried( bool $read_back_nothing ): void {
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
        Functions\expect( 'set_transient' )
            ->once()
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, OAuthClient::REFRESH_RETRY_SECONDS );
        $deleted = $this->record_deleted_transients();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account(), $read_back_nothing ? null : $this->account() );
        $store->shouldReceive( 'save_account' )->once();
        $store->shouldReceive( 'disconnect' )->never();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( array(), $deleted->getArrayCopy() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * How the store reads back after a failed save.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: bool}>
     */
    public static function unsaved_tokens_provider(): array {
        return array(
            'old tokens still stored' => array( false ),
            'no account stored'       => array( true ),
        );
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
     * A rate limited, failing or unreachable Connect keeps the account and marks the cloud unreachable for 30 seconds.
     *
     * Statute Cloud accepts the just-rotated refresh token once more for 120
     * seconds when its answer was lost, so the retry must come well inside
     * that time instead of after five minutes.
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
            ->with( ApiClient::UNREACHABLE_TRANSIENT, 1, OAuthClient::REFRESH_RETRY_SECONDS );
        $deleted = $this->record_deleted_transients();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );
        $store->shouldReceive( 'disconnect' )->never();
        $store->shouldReceive( 'save_account' )->never();

        $result = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( 30, OAuthClient::REFRESH_RETRY_SECONDS );
        $this->assertStringContainsString( '30 seconds', $result->get_error_message() );
        $this->assertSame( array(), $deleted->getArrayCopy() );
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

        $store = $this->saving_store();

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

        $store = $this->saving_store();

        ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertSame( array( 'statute_seo_cloud_refresh_lock' => time() . '-other' ), $this->db->rows );
    }

    /**
     * An expired token is not refreshed while Statute Cloud is marked unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_expired_token_is_not_refreshed_while_cloud_unreachable(): void {
        Functions\when( 'get_transient' )->justReturn( 1 );
        Functions\expect( 'wp_remote_post' )->never();
        Functions\expect( 'set_transient' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldNotReceive( 'get_fresh_account' );

        $result = ( new OAuthClient( $store ) )->refresh_expired_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * An expired token is refreshed when Statute Cloud is not marked unreachable.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_expired_token_is_refreshed_when_cloud_reachable(): void {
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

        $store = $this->saving_store();

        $result = ( new OAuthClient( $store ) )->refresh_expired_token( $this->account() );

        $this->assertSame( 'new-access', $result->get_access_token() );
    }

    /**
     * A waiter stops with the unreachable error once the lock holder's refresh marks the cloud unreachable,
     * reading the flag past the request's option cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_waiter_stops_when_holder_marks_cloud_unreachable(): void {
        $this->db->rows['statute_seo_cloud_refresh_lock'] = (string) time();
        $reads = 0;
        Functions\when( 'get_transient' )->alias(
            function () use ( &$reads ) {
                return ++$reads > 1 ? 1 : false;
            }
        );
        $busted = new ArrayObject();
        Functions\when( 'wp_cache_delete' )->alias(
            function ( $key, $group ) use ( $busted ) {
                $busted[] = $group . ':' . $key;
                return true;
            }
        );
        Functions\expect( 'wp_remote_post' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( $this->account() );

        $started = microtime( true );
        $result  = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( 2, $reads );
        $this->assertContains( 'options:_transient_' . ApiClient::UNREACHABLE_TRANSIENT, $busted->getArrayCopy() );
        $this->assertLessThan( 1, microtime( true ) - $started );
    }

    /**
     * A waiter stops with refresh_failed once the lock holder's refresh disconnected the site.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_waiter_stops_when_holder_disconnected(): void {
        $this->db->rows['statute_seo_cloud_refresh_lock'] = (string) time();
        Functions\expect( 'wp_remote_post' )->never();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_fresh_account' )->andReturn( null );

        $started = microtime( true );
        $result  = ( new OAuthClient( $store ) )->refresh_token( $this->account() );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'refresh_failed', $result->get_error_code() );
        $this->assertLessThan( 1, microtime( true ) - $started );
    }

    /**
     * A successful connect clears the unreachable flag so AI tools work straight away.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_handle_callback_clears_unreachable_flag(): void {
        Functions\when( 'get_transient' )->justReturn(
            array(
                'verifier'     => 'verifier',
                'redirect_uri' => 'https://example.test/wp-admin/admin.php',
                'webhook_url'  => 'https://example.test/wp-json/statute-seo/v1/cloud-callback',
            )
        );
        Functions\when( 'delete_option' )->justReturn( true );
        Functions\when( 'update_option' )->justReturn( true );
        $deleted = $this->record_deleted_transients();
        Functions\expect( 'wp_remote_post' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'body'     => wp_json_encode(
                    array(
                        'account_id'    => 'site_1',
                        'access_token'  => 'new-access',
                        'refresh_token' => 'new-refresh',
                        'expires_in'    => 3600,
                    )
                ),
            )
        );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'save_account' )->once();

        $result = ( new OAuthClient( $store ) )->handle_callback( 'code', 'state' );

        $this->assertInstanceOf( Account::class, $result );
        $this->assertContains( ApiClient::UNREACHABLE_TRANSIENT, $deleted->getArrayCopy() );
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
     * A pending connect still answers the ownership challenge 30 minutes later, the callback uses it up, and a replayed callback is refused.
     *
     * Transients expire on a fake clock, so the test shows the flow outlives
     * a slow sign-up on Statute Cloud without waiting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pending_flow_lasts_through_a_slow_signup_and_stays_single_use(): void {
        $now        = 1000000;
        $transients = array();
        Functions\when( 'set_transient' )->alias(
            function ( $name, $value, $ttl ) use ( &$transients, &$now ) {
                $transients[ $name ] = array( $value, $now + $ttl );
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $name ) use ( &$transients, &$now ) {
                return isset( $transients[ $name ] ) && $now < $transients[ $name ][1] ? $transients[ $name ][0] : false;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $name ) use ( &$transients ) {
                unset( $transients[ $name ] );
                return true;
            }
        );
        Functions\when( 'rest_url' )->justReturn( 'https://example.test/wp-json/statute-seo/v1/cloud-callback' );
        $query = array();
        Functions\when( 'add_query_arg' )->alias(
            function ( $args, $url ) use ( &$query ) {
                $query = $args;
                return $url;
            }
        );
        Functions\when( 'delete_option' )->justReturn( true );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\expect( 'wp_remote_post' )->once()->andReturn(
            array(
                'response' => array( 'code' => 200 ),
                'body'     => wp_json_encode(
                    array(
                        'account_id'    => 'site_1',
                        'access_token'  => 'new-access',
                        'refresh_token' => 'new-refresh',
                        'expires_in'    => 3600,
                    )
                ),
            )
        );
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'save_account' )->once();
        $client = new OAuthClient( $store );

        $client->start_authorization_flow( 'https://example.test/wp-admin/admin.php', 'https://example.test/', '' );
        $now += 30 * MINUTE_IN_SECONDS;

        $this->assertSame( $query['code_challenge'], $client->pending_code_challenge( $query['state'] ) );
        $this->assertInstanceOf( Account::class, $client->handle_callback( 'code', $query['state'] ) );
        $this->assertNull( $client->pending_code_challenge( $query['state'] ) );

        $replayed = $client->handle_callback( 'code', $query['state'] );
        $this->assertInstanceOf( WP_Error::class, $replayed );
        $this->assertSame( 'invalid_state', $replayed->get_error_code() );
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

    /**
     * A pending flow yields the S256 code challenge of its verifier, without deleting the flow.
     *
     * Uses the worked example of the site ownership challenge contract.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pending_code_challenge_derives_from_stored_verifier(): void {
        Functions\when( 'get_transient' )->alias(
            static function ( $name ) {
                return 'statute_seo_oauth_verifier_0123456789abcdef0123456789abcdef' === $name
                    ? array( 'verifier' => 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk' )
                    : false;
            }
        );
        Functions\expect( 'delete_transient' )->never();

        $challenge = ( new OAuthClient( Mockery::mock( CredentialStore::class ) ) )->pending_code_challenge( '0123456789abcdef0123456789abcdef' );

        $this->assertSame( 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM', $challenge );
    }

    /**
     * Without a stored verifier there is no pending flow.
     *
     * @since 1.0.0
     *
     * @dataProvider no_pending_flow_provider
     *
     * @param mixed $stored Transient value.
     *
     * @return void
     */
    public function test_pending_code_challenge_is_null_without_verifier( $stored ): void {
        Functions\when( 'get_transient' )->justReturn( $stored );

        $this->assertNull( ( new OAuthClient( Mockery::mock( CredentialStore::class ) ) )->pending_code_challenge( 'abc' ) );
    }

    /**
     * Transient values that hold no pending flow.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: mixed}>
     */
    public static function no_pending_flow_provider(): array {
        return array(
            'missing'        => array( false ),
            'no verifier'    => array( array( 'redirect_uri' => 'https://example.test/' ) ),
            'empty verifier' => array( array( 'verifier' => '' ) ),
            'not a string'   => array( array( 'verifier' => array( 'x' ) ) ),
        );
    }
}
