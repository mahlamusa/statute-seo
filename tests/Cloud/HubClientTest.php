<?php
/**
 * Tests for HubClient.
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
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Hub\HubCredentials;
use StatuteSeo\Cloud\Hub\HubSigner;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Services\ScoreHistoryService;
use WP_Error;

/**
 * HubClient test suite.
 *
 * @covers \StatuteSeo\Cloud\Hub\HubClient
 */
class HubClientTest extends TestCase {

    /**
     * Fixed access token used across all tests.
     *
     * @var string
     */
    private const BEARER = 'test-access-token';

    /**
     * Set up Brain\Monkey and common function stubs.
     *
     * @since 1.0.0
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
        Functions\when( 'get_bloginfo' )->alias(
            function ( $show ) {
                return 'version' === $show ? '6.5' : 'Test Site';
            }
        );
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $fallback ) {
                return $fallback;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );

        if ( ! defined( 'STATUTE_SEO_API_BASE_URL' ) ) {
            define( 'STATUTE_SEO_API_BASE_URL', 'https://api.statuteseo.com' );
        }
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        if ( ! defined( 'STATUTE_SEO_HUB_BASE_URL' ) ) {
            define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.statuteseo.com' );
        }
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        parent::tearDown();
    }

    /**
     * Build a connected Account stub.
     *
     * @since 1.0.0
     *
     * @return Account
     */
    private function make_account(): Account {
        return new Account(
            'acc_123',
            'test@example.com',
            'pro',
            self::BEARER,
            'refresh-token',
            'webhook-secret',
            time() + 3600
        );
    }

    /**
     * Set up a mock $wpdb global for broken-links query tests.
     *
     * @since 1.0.0
     *
     * @param string $table      Expected table name.
     * @param bool   $table_exists Whether the table should appear to exist.
     * @param int    $count      Count value to return from the COUNT query.
     *
     * @return void
     */
    private function set_wpdb_mock( string $table, bool $table_exists, int $count = 0 ): void {
        $wpdb         = Mockery::mock( 'stdClass' );
        $wpdb->prefix = 'wp_';

        $wpdb->shouldReceive( 'prepare' )
            ->with( Mockery::pattern( '/SHOW TABLES LIKE/' ), $table )
            ->andReturn( "SHOW TABLES LIKE '{$table}'" );

        $wpdb->shouldReceive( 'get_var' )
            ->with( Mockery::pattern( '/SHOW TABLES LIKE/' ) )
            ->andReturn( $table_exists ? $table : null );

        if ( $table_exists ) {
            $wpdb->shouldReceive( 'prepare' )
                ->with( Mockery::pattern( '/COUNT\(\*\) FROM %i /' ), $table, 0 )
                ->andReturn( "SELECT COUNT(*) FROM `{$table}` WHERE is_resolved = 0" );

            $wpdb->shouldReceive( 'get_var' )
                ->with( Mockery::pattern( '/COUNT\(\*\)/' ) )
                ->andReturn( (string) $count );
        }

        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    // =========================================================================
    // build_telemetry() tests
    // =========================================================================

    /**
     * Build_telemetry() returns all five fields populated when a snapshot and broken-links table exist.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_build_telemetry_populated_when_snapshot_and_table_exist(): void {
        $snapshot = array(
            'date'          => '2024-01-15',
            'avg_score'     => 72,
            'posts_audited' => 50,
            'missing_meta'  => 8,
            'low_score'     => 3,
        );

        Functions\expect( 'get_option' )
            ->with( ScoreHistoryService::OPTION_KEY, Mockery::any() )
            ->andReturn( array( $snapshot ) );

        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', true, 12 );

        $store       = Mockery::mock( CredentialStore::class );
        $credentials = Mockery::mock( HubCredentials::class );
        $signer      = new HubSigner();
        $client      = new HubClient( $store, $credentials, $signer, Mockery::mock( OAuthClient::class ) );

        $telemetry = $client->build_telemetry();

        $this->assertSame( 72, $telemetry['seo_score'] );
        $this->assertSame( 8, $telemetry['missing_meta_count'] );
        $this->assertSame( 3, $telemetry['low_score_count'] );
        $this->assertSame( 50, $telemetry['posts_with_audits'] );
        $this->assertSame( 12, $telemetry['broken_links_count'] );
    }

    /**
     * Build_telemetry() returns null for snapshot-derived fields when no snapshot exists.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_build_telemetry_null_snapshot_fields_when_no_snapshot(): void {
        Functions\expect( 'get_option' )
            ->with( ScoreHistoryService::OPTION_KEY, Mockery::any() )
            ->andReturn( array() );

        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', true, 5 );

        $store       = Mockery::mock( CredentialStore::class );
        $credentials = Mockery::mock( HubCredentials::class );
        $signer      = new HubSigner();
        $client      = new HubClient( $store, $credentials, $signer, Mockery::mock( OAuthClient::class ) );

        $telemetry = $client->build_telemetry();

        $this->assertNull( $telemetry['seo_score'] );
        $this->assertNull( $telemetry['missing_meta_count'] );
        $this->assertNull( $telemetry['low_score_count'] );
        $this->assertNull( $telemetry['posts_with_audits'] );
        $this->assertSame( 5, $telemetry['broken_links_count'] );
    }

    /**
     * Build_telemetry() returns null for broken_links_count when the table is missing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_build_telemetry_null_broken_links_when_table_missing(): void {
        $snapshot = array(
            'date'          => '2024-01-15',
            'avg_score'     => 60,
            'posts_audited' => 20,
            'missing_meta'  => 5,
            'low_score'     => 2,
        );

        Functions\expect( 'get_option' )
            ->with( ScoreHistoryService::OPTION_KEY, Mockery::any() )
            ->andReturn( array( $snapshot ) );

        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', false );

        $store       = Mockery::mock( CredentialStore::class );
        $credentials = Mockery::mock( HubCredentials::class );
        $signer      = new HubSigner();
        $client      = new HubClient( $store, $credentials, $signer, Mockery::mock( OAuthClient::class ) );

        $telemetry = $client->build_telemetry();

        $this->assertNull( $telemetry['broken_links_count'] );
        $this->assertSame( 60, $telemetry['seo_score'] );
        $this->assertSame( 5, $telemetry['missing_meta_count'] );
        $this->assertSame( 2, $telemetry['low_score_count'] );
        $this->assertSame( 20, $telemetry['posts_with_audits'] );
    }

    // =========================================================================
    // send_heartbeat() tests
    // =========================================================================

    /**
     * Send_heartbeat() posts the correct body and HMAC headers when connected and enrolled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_posts_correct_body_and_headers(): void {
        $account = $this->make_account();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'is_connected' )->andReturn( true );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $credentials = Mockery::mock( HubCredentials::class );
        $credentials->shouldReceive( 'is_enrolled' )->andReturn( true );
        $credentials->shouldReceive( 'get_site_id' )->andReturn( 'site-abc' );
        $credentials->shouldReceive( 'get_shared_secret' )->andReturn( 'super-secret' );

        $signer = new HubSigner( 1700000000, 'deadbeef12345678' );

        Functions\expect( 'get_option' )
            ->with( ScoreHistoryService::OPTION_KEY, Mockery::any() )
            ->andReturn( array() );

        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', false );

        $captured_args = null;
        $captured_url  = null;

        Functions\expect( 'wp_remote_post' )
            ->once()
            ->andReturnUsing(
                function ( $url, $args ) use ( &$captured_args, &$captured_url ) {
                    $captured_args = $args;
                    $captured_url  = $url;
                    return array(
                        'response' => array( 'code' => 200 ),
                        'body'     => '{}',
                    );
                }
            );

        Functions\expect( 'wp_remote_retrieve_response_code' )
            ->once()
            ->andReturn( 200 );

        $client = new HubClient( $store, $credentials, $signer, Mockery::mock( OAuthClient::class ) );
        $result = $client->send_heartbeat();

        $this->assertTrue( $result );
        $this->assertNotNull( $captured_args );

        // The hub API lives on its own subdomain at /v1 — not under the
        // plugin API host's /hub/v1.
        $this->assertSame(
            'https://hub.statuteseo.com/v1/sites/site-abc/heartbeat',
            $captured_url
        );

        $body_decoded = json_decode( $captured_args['body'], true );
        $this->assertArrayHasKey( 'data', $body_decoded );
        $this->assertArrayHasKey( 'seo_score', $body_decoded['data'] );
        $this->assertArrayHasKey( 'missing_meta_count', $body_decoded['data'] );
        $this->assertArrayHasKey( 'low_score_count', $body_decoded['data'] );
        $this->assertArrayHasKey( 'posts_with_audits', $body_decoded['data'] );
        $this->assertArrayHasKey( 'broken_links_count', $body_decoded['data'] );

        $headers = $captured_args['headers'];
        $this->assertSame( 'Bearer ' . self::BEARER, $headers['Authorization'] );
        $this->assertSame( '1', $headers['Statute-API-Version'] );
        $this->assertStringStartsWith( 'sha256=', $headers['X-Statute-Hub-Sig'] );
        $this->assertNotEmpty( $headers['X-Statute-Hub-Timestamp'] );
        $this->assertNotEmpty( $headers['X-Statute-Hub-Nonce'] );

        $expected_sig = 'sha256=' . hash_hmac(
            'sha256',
            '1700000000.deadbeef12345678.' . $captured_args['body'],
            'super-secret'
        );
        $this->assertSame( $expected_sig, $headers['X-Statute-Hub-Sig'] );
    }

    /**
     * Send_heartbeat() returns early (true) when cloud is not connected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_noop_when_not_connected(): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'is_connected' )->andReturn( false );

        $credentials = Mockery::mock( HubCredentials::class );
        $signer      = new HubSigner();

        $client = new HubClient( $store, $credentials, $signer, Mockery::mock( OAuthClient::class ) );
        $result = $client->send_heartbeat();

        $this->assertTrue( $result );
    }

    /**
     * Build enrolled-site mocks for heartbeat tests.
     *
     * @since 1.0.0
     *
     * @param Account $account Account the store returns.
     *
     * @return array{0: CredentialStore, 1: HubCredentials} Store and credentials mocks.
     */
    private function enrolled_site( Account $account ): array {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'is_connected' )->andReturn( true );
        $store->shouldReceive( 'get_account' )->andReturn( $account );

        $credentials = Mockery::mock( HubCredentials::class );
        $credentials->shouldReceive( 'is_enrolled' )->andReturn( true );
        $credentials->shouldReceive( 'get_site_id' )->andReturn( 'site-abc' );
        $credentials->shouldReceive( 'get_shared_secret' )->andReturn( 'super-secret' );

        Functions\when( 'get_option' )->justReturn( array() );
        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', false );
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

        return array( $store, $credentials );
    }

    /**
     * An expired access token is refreshed before the heartbeat is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_refreshes_expired_token(): void {
        $expired   = new Account( 'site_1', 'a@example.test', 'free', 'old-token', 'refresh', 'secret', time() - 60 );
        $refreshed = new Account( 'site_1', 'a@example.test', 'free', 'new-token', 'refresh-2', 'secret', time() + 3600 );

        list( $store, $credentials ) = $this->enrolled_site( $expired );

        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'refresh_expired_token' )->once()->with( $expired )->andReturn( $refreshed );
        $oauth->shouldNotReceive( 'refresh_token' );

        $sent_auth = null;
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) use ( &$sent_auth ) {
                $sent_auth = $args['headers']['Authorization'];
                return array(
                    'response' => array( 'code' => 200 ),
                    'body'     => '{}',
                );
            }
        );

        $client = new HubClient( $store, $credentials, new HubSigner(), $oauth );

        $this->assertTrue( $client->send_heartbeat() );
        $this->assertSame( 'Bearer new-token', $sent_auth );
    }

    /**
     * An expired token that cannot be refreshed while Statute Cloud is unreachable skips the heartbeat.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_skipped_when_expired_token_cannot_refresh(): void {
        $expired = new Account( 'site_1', 'a@example.test', 'free', 'old-token', 'refresh', 'secret', time() - 60 );

        list( $store, $credentials ) = $this->enrolled_site( $expired );

        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'refresh_expired_token' )->once()->with( $expired )->andReturn( new WP_Error( 'cloud_unreachable', 'Unreachable' ) );
        Functions\expect( 'wp_remote_post' )->never();

        $client = new HubClient( $store, $credentials, new HubSigner(), $oauth );
        $result = $client->send_heartbeat();

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
    }

    /**
     * A 401 from the hub refreshes the token once and retries the heartbeat.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_retries_once_after_401(): void {
        $current   = new Account( 'site_1', 'a@example.test', 'free', 'stale-token', 'refresh', 'secret', time() + 3600 );
        $refreshed = new Account( 'site_1', 'a@example.test', 'free', 'new-token', 'refresh-2', 'secret', time() + 3600 );

        list( $store, $credentials ) = $this->enrolled_site( $current );

        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldReceive( 'refresh_token' )->once()->andReturn( $refreshed );
        $oauth->shouldNotReceive( 'refresh_expired_token' );

        $auth_headers = array();
        Functions\expect( 'wp_remote_post' )->twice()->andReturnUsing(
            function ( $url, $args ) use ( &$auth_headers ) {
                $auth_headers[] = $args['headers']['Authorization'];
                return array(
                    'response' => array( 'code' => 1 === count( $auth_headers ) ? 401 : 200 ),
                    'body'     => '{}',
                );
            }
        );

        $client = new HubClient( $store, $credentials, new HubSigner(), $oauth );

        $this->assertTrue( $client->send_heartbeat() );
        $this->assertSame( array( 'Bearer stale-token', 'Bearer new-token' ), $auth_headers );
    }

    /**
     * A 401 for a bad request signature is returned as an error without
     * refreshing the token, since a new token cannot fix the signature.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_send_heartbeat_does_not_refresh_on_signature_rejection(): void {
        $current = new Account( 'site_1', 'a@example.test', 'free', 'token', 'refresh', 'secret', time() + 3600 );

        list( $store, $credentials ) = $this->enrolled_site( $current );

        $oauth = Mockery::mock( OAuthClient::class );
        $oauth->shouldNotReceive( 'refresh_token' );

        Functions\expect( 'wp_remote_post' )->once()->andReturn(
            array(
                'response' => array( 'code' => 401 ),
                'body'     => '{"error":"hub_hmac_invalid"}',
            )
        );

        $client = new HubClient( $store, $credentials, new HubSigner(), $oauth );
        $result = $client->send_heartbeat();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'hub_heartbeat_failed', $result->get_error_code() );
    }

    /**
     * The hub web URL defaults to the hub constant, without the API version path.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_hub_web_url_defaults_to_hub_constant(): void {
        $this->assertSame( 'https://hub.statuteseo.com', HubClient::get_hub_web_url() );
    }

    /**
     * The hub web URL is filterable and loses any trailing slash.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_hub_web_url_applies_filter(): void {
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) {
                return 'statute_seo_hub_web_url' === $hook ? 'https://hub.example.test/' : $value;
            }
        );

        $this->assertSame( 'https://hub.example.test', HubClient::get_hub_web_url() );
    }

    // =========================================================================
    // Extension point tests
    // =========================================================================

    /**
     * Route apply_filters() so one hook returns a fixed value and every other
     * hook returns its default.
     *
     * @since 1.0.0
     *
     * @param string $hook  Hook to override.
     * @param mixed  $value Value the hook returns.
     *
     * @return void
     */
    private function filter_returns( string $hook, $value ): void {
        Functions\when( 'apply_filters' )->alias(
            function ( $name, $fallback ) use ( $hook, $value ) {
                return $hook === $name ? $value : $fallback;
            }
        );
    }

    /**
     * Build a HubClient whose telemetry sources report a known snapshot.
     *
     * @since 1.0.0
     *
     * @return HubClient
     */
    private function telemetry_client(): HubClient {
        Functions\when( 'get_option' )->justReturn(
            array(
                array(
                    'date'          => '2024-01-15',
                    'avg_score'     => 72,
                    'posts_audited' => 50,
                    'missing_meta'  => 8,
                    'low_score'     => 3,
                ),
            )
        );
        $this->set_wpdb_mock( 'wp_statute_seo_broken_links', true, 12 );

        return new HubClient(
            Mockery::mock( CredentialStore::class ),
            Mockery::mock( HubCredentials::class ),
            new HubSigner(),
            Mockery::mock( OAuthClient::class )
        );
    }

    /**
     * The telemetry filter can add new fields alongside the base fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_telemetry_filter_adds_fields(): void {
        Functions\when( 'apply_filters' )->alias(
            function ( $hook, $value ) {
                if ( 'statute_seo_hub_telemetry' === $hook ) {
                    $value['pro_keywords_tracked'] = 40;
                }
                return $value;
            }
        );

        $telemetry = $this->telemetry_client()->build_telemetry();

        $this->assertSame( 40, $telemetry['pro_keywords_tracked'] );
        $this->assertSame( 72, $telemetry['seo_score'] );
        $this->assertSame( 12, $telemetry['broken_links_count'] );
    }

    /**
     * The telemetry filter cannot overwrite or remove the base fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_telemetry_filter_cannot_clobber_base_fields(): void {
        $this->filter_returns(
            'statute_seo_hub_telemetry',
            array(
                'seo_score'       => 999,
                'low_score_count' => 'tampered',
                'extra'           => 'kept',
            )
        );

        $telemetry = $this->telemetry_client()->build_telemetry();

        $this->assertSame(
            array(
                'seo_score'          => 72,
                'missing_meta_count' => 8,
                'low_score_count'    => 3,
                'posts_with_audits'  => 50,
                'broken_links_count' => 12,
                'extra'              => 'kept',
            ),
            $telemetry
        );
    }

    /**
     * A non-array telemetry filter result is ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_telemetry_filter_non_array_is_ignored(): void {
        $this->filter_returns( 'statute_seo_hub_telemetry', 'not-an-array' );

        $telemetry = $this->telemetry_client()->build_telemetry();

        $this->assertSame(
            array( 'seo_score', 'missing_meta_count', 'low_score_count', 'posts_with_audits', 'broken_links_count' ),
            array_keys( $telemetry )
        );
    }

    /**
     * Send a heartbeat for an enrolled site and return the decoded request body.
     *
     * @since 1.0.0
     *
     * @return array Decoded heartbeat body.
     */
    private function capture_heartbeat_body(): array {
        list( $store, $credentials ) = $this->enrolled_site( $this->make_account() );

        $body = null;
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) use ( &$body ) {
                $body = $args['body'];
                return array(
                    'response' => array( 'code' => 200 ),
                    'body'     => '{}',
                );
            }
        );

        $client = new HubClient( $store, $credentials, new HubSigner(), Mockery::mock( OAuthClient::class ) );
        $this->assertTrue( $client->send_heartbeat() );

        return json_decode( $body, true );
    }

    /**
     * The heartbeat reports the free edition by default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_heartbeat_edition_defaults_to_free(): void {
        $this->assertSame( 'free', $this->capture_heartbeat_body()['plugin_edition'] );
    }

    /**
     * The edition filter can report the pro edition with the heartbeat.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_heartbeat_edition_is_filterable(): void {
        $this->filter_returns( 'statute_seo_plugin_edition', 'pro' );

        $this->assertSame( 'pro', $this->capture_heartbeat_body()['plugin_edition'] );
    }

    /**
     * An edition outside the recognised editions is reported as free.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_heartbeat_edition_rejects_unknown_values(): void {
        foreach ( array( 'enterprise', 'PRO', '', null, array( 'pro' ) ) as $value ) {
            $this->filter_returns( 'statute_seo_plugin_edition', $value );
            $this->assertSame( 'free', $this->capture_heartbeat_body()['plugin_edition'] );
        }
    }

    /**
     * Enrolment sends the filtered edition alongside the site details.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_enroll_sends_plugin_edition(): void {
        $this->filter_returns( 'statute_seo_plugin_edition', 'pro' );

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->make_account() );

        $credentials = Mockery::mock( HubCredentials::class );
        $credentials->shouldReceive( 'is_enrolled' )->andReturn( false );
        $credentials->shouldReceive( 'save' )->once()->with( 'site-abc', 'super-secret' );

        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 201 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"site_id":"site-abc","shared_secret":"super-secret"}' );

        $body = null;
        Functions\expect( 'wp_remote_post' )->once()->andReturnUsing(
            function ( $url, $args ) use ( &$body ) {
                $body = json_decode( $args['body'], true );
                return array();
            }
        );

        $client = new HubClient( $store, $credentials, new HubSigner(), Mockery::mock( OAuthClient::class ) );

        $this->assertTrue( $client->enroll() );
        $this->assertSame( 'pro', $body['plugin_edition'] );
        $this->assertSame( '1.0.0', $body['plugin_version'] );
        $this->assertSame( '6.5', $body['wp_version'] );
    }
}
