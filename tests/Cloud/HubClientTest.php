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
use StatuteSeo\Cloud\Hub\HubStore;

/**
 * HubClient test suite.
 *
 * Proves the free-plugin side of the SEO Hub contract:
 *   - register() persists the returned secret on a 201.
 *   - register() fails closed when no cloud account is connected.
 *   - heartbeat() signs the EXACT body bytes with "sha256=" + HMAC over
 *     "{timestamp}.{nonce}.{body}" — byte-for-byte what Connect's
 *     VerifySiteHmac verifier recomputes.
 *
 * @covers \StatuteSeo\Cloud\Hub\HubClient
 */
class HubClientTest extends TestCase {

    /**
     * Set up Brain\Monkey, WP-function stubs, and the version constant.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
            return $thing instanceof \WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias(
            static function ( $data ) {
            return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stubbing wp_json_encode itself.
            }
        );
        Functions\when( 'get_bloginfo' )->alias(
            static function ( $key = '' ) {
            return 'version' === $key ? '6.7' : 'Test Site';
            }
        );
        Functions\when( 'wp_generate_uuid4' )->justReturn( '11111111-2222-3333-4444-555555555555' );
        // apply_filters returns the value being filtered (2nd argument).
        Functions\when( 'apply_filters' )->returnArg( 2 );
        // ModuleRegistry::get_all() reads enabled slugs via get_option.
        Functions\when( 'get_option' )->justReturn( array() );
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
     * Build a connected Account double.
     *
     * @return Account
     */
    private function connectedAccount(): Account {
        return new Account(
            'acc_123',
            'test@test.com',
            'free',
            'mock-access-token',
            'mock-refresh-token',
            'mock-webhook-secret',
            time() + 3600
        );
    }

    /**
     * Register persists the returned secret and reports success on 201.
     *
     * @return void
     */
    public function test_register_persists_secret_on_201(): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->connectedAccount() );

        $hub = Mockery::mock( HubStore::class );
        $hub->shouldReceive( 'save_registration' )
            ->once()
            ->with( 'site-abc', 'raw-secret-xyz' );

        $response = array(
            'body'     => '{"site_id":"site-abc","shared_secret":"raw-secret-xyz","registered_at":"2026-05-26T00:00:00+00:00"}',
            'response' => array( 'code' => 201 ),
        );
        Functions\expect( 'wp_remote_post' )->once()->andReturn( $response );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 201 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( $response['body'] );

        $client = new HubClient( $store, $hub );
        $result = $client->register();

        $this->assertIsArray( $result );
        $this->assertSame( 'site-abc', $result['site_id'] );
    }

    /**
     * Register fails closed when no cloud account is connected.
     *
     * @return void
     */
    public function test_register_returns_error_when_not_connected(): void {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( null );

        $hub = Mockery::mock( HubStore::class );

        $client = new HubClient( $store, $hub );
        $result = $client->register();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_hub_not_connected', $result->get_error_code() );
    }

    /**
     * Heartbeat signs the exact body it sends with the Hub HMAC scheme.
     *
     * @return void
     */
    public function test_heartbeat_signs_canonical_body_with_sha256_prefix(): void {
        $secret = 'raw-secret-xyz';

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( $this->connectedAccount() );

        $hub = Mockery::mock( HubStore::class );
        $hub->shouldReceive( 'is_registered' )->andReturn( true );
        $hub->shouldReceive( 'get_site_id' )->andReturn( 'site-abc' );
        $hub->shouldReceive( 'get_shared_secret' )->andReturn( $secret );
        $hub->shouldReceive( 'touch_heartbeat' )->once();

        $captured = array();
        Functions\expect( 'wp_remote_post' )
            ->once()
            ->andReturnUsing(
                static function ( $url, $args ) use ( &$captured ) {
                $captured['url']  = $url;
                $captured['args'] = $args;
                return array(
                    'body'     => '{"recorded_at":"2026-05-26T00:00:00+00:00","health_score":90}',
                    'response' => array( 'code' => 202 ),
                );
                }
            );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 202 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn(
            '{"recorded_at":"2026-05-26T00:00:00+00:00","health_score":90}'
        );

        $client = new HubClient( $store, $hub );
        $result = $client->heartbeat();

        $this->assertIsArray( $result );
        $this->assertSame( 90, $result['health_score'] );

        // URL targets the bearer-resolved site's heartbeat endpoint.
        $this->assertStringEndsWith( '/hub/v1/sites/site-abc/heartbeat', $captured['url'] );

        // The signature is recomputable from the exact body + headers sent.
        $headers  = $captured['args']['headers'];
        $body     = $captured['args']['body'];
        $expected = 'sha256=' . hash_hmac(
            'sha256',
            $headers['X-Statute-Hub-Timestamp'] . '.' . $headers['X-Statute-Hub-Nonce'] . '.' . $body,
            $secret
        );

        $this->assertSame( $expected, $headers['X-Statute-Hub-Sig'] );
        $this->assertSame( 'Bearer mock-access-token', $headers['Authorization'] );

        // The body carries the required telemetry shape.
        $decoded = json_decode( $body, true );
        $this->assertArrayHasKey( 'data', $decoded );
        $this->assertArrayHasKey( 'modules_total', $decoded['data'] );
    }

    /**
     * Heartbeat refuses to fire before registration.
     *
     * @return void
     */
    public function test_heartbeat_returns_error_when_not_registered(): void {
        $store = Mockery::mock( CredentialStore::class );
        $hub   = Mockery::mock( HubStore::class );
        $hub->shouldReceive( 'is_registered' )->andReturn( false );

        $client = new HubClient( $store, $hub );
        $result = $client->heartbeat();

        $this->assertInstanceOf( \WP_Error::class, $result );
        $this->assertSame( 'statute_seo_hub_not_registered', $result->get_error_code() );
    }
}
