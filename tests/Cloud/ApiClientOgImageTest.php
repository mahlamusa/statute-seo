<?php
/**
 * Tests for ApiClient::og_image_generate().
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
 * The social image calls: the render request and the job status.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 * @since 1.0.0
 */
class ApiClientOgImageTest extends TestCase {

    /**
     * URL and arguments captured from wp_remote_request().
     *
     * @var array<string, mixed>
     */
    private array $sent = array();

    /**
     * Set up Brain\Monkey and capture the outgoing request.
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
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'apply_filters' )->alias(
            static function ( $hook, $value ) {
                return $value;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->sent = array(
                    'url'  => $url,
                    'args' => $args,
                );
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"url":"https://cdn.example/a.png","width":1200,"height":630,"cached":false}' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The client with a connected account.
     *
     * @since 1.0.0
     *
     * @return ApiClient Client.
     */
    private function client(): ApiClient {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn( new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 ) );

        return new ApiClient( $store, Mockery::mock( OAuthClient::class ) );
    }

    /**
     * The body goes to /v1/og-image/generate with the default timeout: Statute Cloud queues the render and answers at once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_posts_body_with_default_timeout(): void {
        $body = array(
            'title'    => 'Hello',
            'template' => 'gradient',
        );

        $result = $this->client()->og_image_generate( $body );

        $this->assertSame( 'https://cdn.example/a.png', $result['url'] );
        $this->assertSame( 'https://api.statuteseo.com/v1/og-image/generate', $this->sent['url'] );
        $this->assertSame( 'POST', $this->sent['args']['method'] );
        $this->assertSame( 5, $this->sent['args']['timeout'] );
        $this->assertSame( $body, json_decode( $this->sent['args']['body'], true ) );
    }

    /**
     * A render job is read from /v1/jobs/{id}.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_render_job(): void {
        $this->client()->og_image_job( 'a1b2' );

        $this->assertSame( 'https://api.statuteseo.com/v1/jobs/a1b2', $this->sent['url'] );
        $this->assertSame( 'GET', $this->sent['args']['method'] );
    }
}
