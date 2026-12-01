<?php
/**
 * Tests for the Statute Cloud connector REST callbacks.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use StatuteSeo\Cloud\CloudSiteUrl;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\Connector;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Utils\Encryption;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers connecting to and disconnecting from Statute Cloud.
 *
 * @covers \StatuteSeo\Cloud\Connector
 */
class ConnectorTest extends TestCase {

    /**
     * Option holding the cloud account.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ACCOUNT_OPTION = 'statute_seo_cloud_account';

    /**
     * Options keyed by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Cloud requests sent, in order, as `METHOD url` with the decoded body.
     *
     * @since 1.0.0
     *
     * @var array<int, array{request: string, body: mixed}>
     */
    private array $requests = array();

    /**
     * Transients keyed by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Post IDs the current user can edit.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $editable = array( 5 );

    /**
     * Set up Brain\Monkey, in-memory options and a connected account.
     *
     * The connected state is cached for the request, so it is cleared before
     * each test; otherwise a test after a disconnect would see the account
     * as disconnected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->requests = array();

        $cache = new ReflectionProperty( CredentialStore::class, 'is_connected_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, null );

        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_salt' )->justReturn( 'deterministic-test-salt' );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'current_time' )->justReturn( '2026-01-01 00:00:00' );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'wp_generate_uuid4' )->alias(
            static function () {
                return uniqid( 'stamp-', true );
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            static function ( $response ) {
                return $response['response']['code'] ?? 0;
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            static function ( $response ) {
                return $response['body'] ?? '';
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $name ) {
                unset( $this->options[ $name ] );
                return true;
            }
        );
        Functions\when( 'wp_remote_post' )->alias(
            function ( $url, $args ) {
                $this->requests[] = array(
                    'request' => 'POST ' . $url,
                    'body'    => json_decode( $args['body'], true ),
                );
                return array( 'response' => array( 'code' => 200 ) );
            }
        );

        $this->options = array(
            self::ACCOUNT_OPTION => array(
                'connected'      => true,
                'access_token'   => Encryption::encrypt( 'access-token-value' ),
                'refresh_token'  => Encryption::encrypt( 'refresh-token-value' ),
                'webhook_secret' => '',
            ),
        );
    }

    /**
     * Tear down Brain\Monkey.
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
     * Store tracked keywords.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords Keywords.
     *
     * @return void
     */
    private function track( array $keywords ): void {
        foreach ( $keywords as $keyword ) {
            $this->options[ RankTrackingStore::OPTION ][ $keyword ] = array(
                'post_id'  => 0,
                'added_at' => 1,
            );
        }
    }

    /**
     * Record the untrack request and answer it.
     *
     * @since 1.0.0
     *
     * @param array|WP_Error $response Answer to the untrack request.
     *
     * @return void
     */
    private function answer_untrack( $response ): void {
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) use ( $response ) {
                $this->requests[] = array(
                    'request' => $args['method'] . ' ' . $url,
                    'body'    => json_decode( $args['body'] ?? '', true ),
                );
                return $response;
            }
        );
    }

    /**
     * Disconnect through the REST callback.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response The response.
     */
    private function disconnect(): WP_REST_Response {
        return ( new Connector() )->rest_disconnect( new WP_REST_Request() );
    }

    /**
     * Disconnecting untracks every keyword for the site before revoking the
     * token, then clears the local tracking options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_disconnect_untracks_keywords_before_revoke(): void {
        $this->track( array( 'blue widgets', '404' ) );
        $this->answer_untrack(
            array(
                'response' => array( 'code' => 200 ),
                'body'     => '{"untracked":2}',
            )
        );

        $response = $this->disconnect();

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 2, $this->requests );
        $this->assertStringStartsWith( 'DELETE ', $this->requests[0]['request'] );
        $this->assertStringEndsWith( '/v1/rankings/track', $this->requests[0]['request'] );
        $this->assertSame(
            array(
                'site_url'      => 'https://example.test/',
                'keywords'      => array( 'blue widgets', '404' ),
                'location_code' => 2840,
                'language_code' => 'en',
            ),
            $this->requests[0]['body']
        );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[1]['request'] );
        $this->assertSame( array( 'token' => 'access-token-value' ), $this->requests[1]['body'] );
        $this->assertArrayNotHasKey( RankTrackingStore::OPTION, $this->options );
        $this->assertArrayNotHasKey( self::ACCOUNT_OPTION, $this->options );
    }

    /**
     * A failed untrack request still revokes, disconnects and answers 200,
     * and keeps the local list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_error_still_disconnects(): void {
        $this->track( array( 'blue widgets' ) );
        $this->answer_untrack( new WP_Error( 'http_request_failed', 'timeout' ) );

        $response = $this->disconnect();

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'disconnected' => true ), $response->get_data() );
        $this->assertCount( 2, $this->requests );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[1]['request'] );
        $this->assertArrayNotHasKey( self::ACCOUNT_OPTION, $this->options );
        $this->assertArrayHasKey( 'blue widgets', $this->options[ RankTrackingStore::OPTION ] );
        $this->assertSame( 'error', $this->options['statute_seo_logs'][0]['status'] ?? null );
    }

    /**
     * With no tracked keywords, only the revoke request is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_disconnect_without_tracked_keywords_sends_no_untrack(): void {
        Functions\expect( 'wp_remote_request' )->never();

        $response = $this->disconnect();

        $this->assertSame( 200, $response->get_status() );
        $this->assertCount( 1, $this->requests );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[0]['request'] );
        $this->assertArrayNotHasKey( self::ACCOUNT_OPTION, $this->options );
    }

    /**
     * A site whose address changed can still disconnect, and the remembered addresses go with the connection.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_disconnect_after_a_move_forgets_the_site_address(): void {
        $this->options[ CloudSiteUrl::OPTION ]          = 'https://old.example.test/';
        $this->options[ CloudSiteUrl::CALLBACK_OPTION ] = 'https://example.test/?rest_route=/statute-seo/v1/cloud-callback';

        $response = $this->disconnect();

        $this->assertSame( 200, $response->get_status() );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[0]['request'] );
        $this->assertArrayNotHasKey( self::ACCOUNT_OPTION, $this->options );
        $this->assertArrayNotHasKey( CloudSiteUrl::OPTION, $this->options );
        $this->assertArrayNotHasKey( CloudSiteUrl::CALLBACK_OPTION, $this->options );
    }

    /**
     * Each disconnect writes a new connection stamp, so AI work queued before it stops counting as running.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_disconnect_writes_a_new_connection_stamp(): void {
        $this->disconnect();
        $first = $this->options[ ConnectionStamp::OPTION ] ?? '';

        $this->disconnect();

        $this->assertNotSame( '', $first );
        $this->assertNotSame( $first, $this->options[ ConnectionStamp::OPTION ] );
    }

    /**
     * Reconnecting forgets the addresses remembered for the old connection and remembers the callback address it sent, so the move no longer blocks AI.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reconnect_after_a_move_forgets_the_site_address(): void {
        $this->stub_connect_flow();
        $this->options[ CloudSiteUrl::OPTION ]          = 'https://old.example.test/';
        $this->options[ CloudSiteUrl::CALLBACK_OPTION ] = 'https://example.test/?rest_route=/statute-seo/v1/cloud-callback';
        $this->assertTrue( CloudSiteUrl::has_moved() );

        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/admin.php?page=statute-seo-ai' );
        $this->run_callback( $this->token_ok() );

        $this->assertArrayNotHasKey( CloudSiteUrl::OPTION, $this->options );
        $this->assertSame( 'https://example.test/wp-json/statute-seo/v1/cloud-callback', $this->options[ CloudSiteUrl::CALLBACK_OPTION ] );
        $this->assertFalse( CloudSiteUrl::has_moved() );
    }

    /**
     * Stub the helpers the connect flow and its OAuth callback use.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_connect_flow(): void {
        ConnectReturnUrlStubs::register();
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'current_user_can' )->alias(
            function ( $capability, $post_id = 0 ) {
                return 'manage_options' === $capability || ( 'edit_post' === $capability && in_array( $post_id, $this->editable, true ) );
            }
        );
        Functions\when( 'add_query_arg' )->alias(
            static function ( ...$args ) {
                $url    = array_pop( $args );
                $params = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
                return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $params );
            }
        );
        Functions\when( 'rest_url' )->alias(
            static function ( $path ) {
                return 'https://example.test/wp-json/' . $path;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $name, $value ) {
                $this->transients[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $name ) {
                return $this->transients[ $name ] ?? false;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $name ) {
                unset( $this->transients[ $name ] );
                return true;
            }
        );
        Functions\when( 'wp_safe_redirect' )->alias(
            static function ( $url ) {
                throw new RuntimeException( $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test double carrying the redirect URL, never output.
            }
        );
        Functions\when( 'wp_create_nonce' )->justReturn( 'good-nonce' );
        Functions\when( 'wp_verify_nonce' )->alias(
            static function ( $nonce, $action ) {
                return 'good-nonce' === $nonce && Connector::NONCE_ACTION === $action ? 1 : false;
            }
        );
    }

    /**
     * Start connecting through the REST callback.
     *
     * @since 1.0.0
     *
     * @param string $return_page Statute SEO page the callback lands on.
     * @param string $return_url  Screen the user connected from.
     *
     * @return array<string, mixed> The stored OAuth state transient.
     */
    private function connect( string $return_page, string $return_url ): array {
        $request = new WP_REST_Request();
        $request->set_param( 'return_page', $return_page );
        $request->set_param( 'return_url', $return_url );

        $response = ( new Connector() )->rest_connect( $request );

        $this->assertSame( 200, $response->get_status() );
        $this->assertStringNotContainsString( 'return_url', $response->get_data()['authorize_url'] );
        $this->assertCount( 1, $this->transients );

        return (array) reset( $this->transients );
    }

    /**
     * Run the OAuth callback for the stored flow and return where it redirects.
     *
     * @since 1.0.0
     *
     * @param array $token_response Answer to the token request.
     * @param array $override       Query arguments to replace in the callback request; null removes one.
     *
     * @return string The redirect URL.
     */
    private function run_callback( array $token_response, array $override = array() ): string {
        Functions\when( 'wp_remote_post' )->justReturn( $token_response );
        $state = substr( (string) key( $this->transients ), strlen( 'statute_seo_oauth_verifier_' ) );
        parse_str( (string) wp_parse_url( reset( $this->transients )['redirect_uri'], PHP_URL_QUERY ), $query );
        $_GET = array_filter(
            array_merge(
                $query,
                array(
                    'code'  => 'auth-code',
                    'state' => $state,
                ),
                $override
            ),
            static function ( $value ) {
                return null !== $value;
            }
        );

        try {
            ( new Connector() )->maybe_handle_oauth_callback();
        } catch ( RuntimeException $redirect ) {
            return $redirect->getMessage();
        } finally {
            $_GET = array();
        }

        $this->fail( 'The callback did not redirect.' );
    }

    /**
     * A successful token response.
     *
     * @since 1.0.0
     *
     * @return array The response.
     */
    private function token_ok(): array {
        return array(
            'response' => array( 'code' => 200 ),
            'body'     => '{"account_id":"a1","email":"a@example.test","plan":"free","access_token":"t","refresh_token":"r","expires_in":3600}',
        );
    }

    /**
     * Connecting from the post editor stores that screen in the OAuth state,
     * keeps the AI page as the callback, and returns to the editor.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_connect_from_post_editor_returns_to_it(): void {
        $this->stub_connect_flow();

        $stored = $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/post.php?post=5&action=edit' );

        $this->assertSame( 'https://example.test/wp-admin/post.php?post=5&action=edit', $stored['return_url'] );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&statute_cloud_oauth=1&statute_cloud_nonce=good-nonce', $stored['redirect_uri'] );
        $this->assertSame( 'https://example.test/wp-admin/post.php?post=5&action=edit&cloud_connected=1', $this->run_callback( $this->token_ok() ) );
    }

    /**
     * A callback without the nonce is refused before the code is exchanged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_callback_without_nonce_is_refused_before_the_exchange(): void {
        $this->stub_connect_flow();
        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/upload.php' );

        $redirect = $this->run_callback( $this->token_ok(), array( Connector::NONCE_ARG => null ) );

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&cloud_error=return_not_verified', $redirect );
        $this->assertCount( 1, $this->transients, 'The code was not exchanged, so the pending flow is left alone.' );
    }

    /**
     * A callback with a nonce that does not verify is refused before the code is exchanged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_callback_with_bad_nonce_is_refused_before_the_exchange(): void {
        $this->stub_connect_flow();
        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/upload.php' );

        $redirect = $this->run_callback( $this->token_ok(), array( Connector::NONCE_ARG => 'bad-nonce' ) );

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&cloud_error=return_not_verified', $redirect );
        $this->assertCount( 1, $this->transients, 'The code was not exchanged, so the pending flow is left alone.' );
    }

    /**
     * Connecting from the Media Library returns there.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_connect_from_media_library_returns_to_it(): void {
        $this->stub_connect_flow();

        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/upload.php' );

        $this->assertSame( 'https://example.test/wp-admin/upload.php?cloud_connected=1', $this->run_callback( $this->token_ok() ) );
    }

    /**
     * A return URL outside admin is not stored and the callback lands on the AI page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_url_outside_admin_falls_back_to_ai_page(): void {
        $this->stub_connect_flow();

        $stored = $this->connect( 'statute-seo-ai', 'https://evil.test/wp-admin/post.php?post=5&action=edit' );

        $this->assertSame( '', $stored['return_url'] );
        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&cloud_connected=1', $this->run_callback( $this->token_ok() ) );
    }

    /**
     * A post the user can no longer edit when the callback runs falls back to the AI page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_not_editable_at_callback_falls_back_to_ai_page(): void {
        $this->stub_connect_flow();
        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/post.php?post=5&action=edit' );
        $this->editable = array();

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&cloud_connected=1', $this->run_callback( $this->token_ok() ) );
    }

    /**
     * A failed token exchange lands on the AI page with the error code, which the page explains.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_connect_lands_on_ai_page_with_error(): void {
        $this->stub_connect_flow();
        $this->connect( 'statute-seo-ai', 'https://example.test/wp-admin/upload.php' );

        $redirect = $this->run_callback( array( 'response' => array( 'code' => 500 ) ) );

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-ai&cloud_error=token_exchange_failed', $redirect );
    }

    /**
     * Connecting from a Statute SEO page returns to that page as before.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_connect_from_statute_page_returns_to_it(): void {
        $this->stub_connect_flow();

        $this->connect( 'statute-seo-search-console', 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console' );

        $this->assertSame( 'https://example.test/wp-admin/admin.php?page=statute-seo-search-console&cloud_connected=1', $this->run_callback( $this->token_ok() ) );
    }

    /**
     * The Sync button sends nothing and says why while the Hub sync setting is off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sync_is_refused_while_hub_sync_is_off(): void {
        $this->options['statute_seo_settings'] = array( 'hub' => array( 'send_daily_stats' => false ) );

        $response = ( new Connector() )->rest_sync( new WP_REST_Request() );

        $this->assertSame( 409, $response->get_status() );
        $this->assertFalse( $response->get_data()['synced'] );
        $this->assertStringContainsString( 'Send daily site stats to the Hub', $response->get_data()['message'] );
        $this->assertSame( array(), $this->requests );
    }
}
