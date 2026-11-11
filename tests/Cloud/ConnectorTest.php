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
use StatuteSeo\Cloud\Connector;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Utils\Encryption;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers disconnecting from Statute Cloud.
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
     * Set up Brain\Monkey, in-memory options and a connected account.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->requests = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_salt' )->justReturn( 'deterministic-test-salt' );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'current_time' )->justReturn( '2026-01-01 00:00:00' );
        Functions\when( 'set_transient' )->justReturn( true );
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
            self::ACCOUNT_OPTION            => array(
                'connected'      => true,
                'access_token'   => Encryption::encrypt( 'access-token-value' ),
                'refresh_token'  => Encryption::encrypt( 'refresh-token-value' ),
                'webhook_secret' => '',
            ),
            RankTrackingStore::LIMIT_OPTION => array(
                'limit' => 50,
                'plan'  => 'starter',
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
                'site_url' => 'https://example.test/',
                'keywords' => array( 'blue widgets', '404' ),
            ),
            $this->requests[0]['body']
        );
        $this->assertStringEndsWith( '/oauth/revoke', $this->requests[1]['request'] );
        $this->assertSame( array( 'token' => 'access-token-value' ), $this->requests[1]['body'] );
        $this->assertArrayNotHasKey( RankTrackingStore::OPTION, $this->options );
        $this->assertArrayNotHasKey( RankTrackingStore::LIMIT_OPTION, $this->options );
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
}
