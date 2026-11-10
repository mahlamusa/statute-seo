<?php
/**
 * Tests for ApiClient optimize requests.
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
use WP_Error;

/**
 * Covers the optimize request bodies and the pending-job records they leave.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientOptimizeTest extends TestCase {

    /**
     * Request body captured from wp_remote_request().
     *
     * @var array<string, mixed>
     */
    private array $sent = array();

    /**
     * URL captured from wp_remote_request().
     *
     * @var string
     */
    private string $url = '';

    /**
     * Pending-jobs option as last written.
     *
     * @var array<string, mixed>
     */
    private array $pending = array();

    /**
     * Set up Brain\Monkey and HTTP/option stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->sent    = array();
        $this->url     = '';
        $this->pending = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'get_transient' )->justReturn( 1 );
        Functions\when( 'get_option' )->alias(
            function () {
                return $this->pending;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                $this->pending = $value;
                return true;
            }
        );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->url  = $url;
                $this->sent = json_decode( $args['body'], true );
                return array( 'response' => array( 'code' => 202 ) );
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 202 );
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
     * A client with a connected, unexpired account.
     *
     * @return ApiClient Client.
     */
    private function client(): ApiClient {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn(
            new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 )
        );
        return new ApiClient( $store, Mockery::mock( OAuthClient::class ) );
    }

    /**
     * Single optimize sends the request payload as the body and records the post and content hash.
     *
     * @return void
     */
    public function test_optimize_post_sends_payload_as_body(): void {
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"job-1","status":"queued"}' );

        $payload = array(
            'post_id' => 42,
            'metrics' => array( 'title_power_word' ),
            'blocks'  => array(),
        );
        $receipt = $this->client()->optimize_post( $payload, 'hash-1' );

        $this->assertSame( 'job-1', $receipt->job_id );
        $this->assertStringEndsWith( '/v1/jobs/optimize', $this->url );
        $this->assertSame( $payload, $this->sent );
        $this->assertSame( 42, $this->pending['job-1']['post_id'] );
        $this->assertSame( 'optimize', $this->pending['job-1']['type'] );
        $this->assertSame( 'hash-1', $this->pending['job-1']['content_hash'] );
    }

    /**
     * Bulk optimize wraps the per-post requests in a posts array.
     *
     * @return void
     */
    public function test_bulk_optimize_sends_posts_array(): void {
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"bulk-1","status":"queued"}' );

        $posts = array(
            array(
                'post_id' => 1,
                'metrics' => array( 'single_h1' ),
            ),
        );
        $this->client()->bulk_optimize( $posts );

        $this->assertStringEndsWith( '/v1/jobs/bulk-optimize', $this->url );
        $this->assertSame( array( 'posts' => $posts ), $this->sent );
    }
}
