<?php
/**
 * Tests for the AI preferences in ApiClient job requests.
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
 * Covers the `preferences` object of the post AI jobs and the image alt text batch.
 *
 * The optimize, FAQ, keyword research and content brief bodies are covered
 * with the rest of their request in their own tests.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientAiPreferencesTest extends TestCase {

    use StubsPendingJobs;
    use AiPreferencesFixture;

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
     * Set up Brain\Monkey, HTTP stubs and the saved preferences.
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
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $this->stub_pending_jobs();
        $this->settings_option = array( 'content_ai' => self::saved_ai_preferences() );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->url  = $url;
                $this->sent = json_decode( $args['body'], true );
                return array( 'response' => array( 'code' => 202 ) );
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 202 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"job-1","status":"queued"}' );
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
     * Post AI jobs and their endpoints.
     *
     * @return array<string, array{0: string, 1: string}> Client method and endpoint.
     */
    public static function post_jobs(): array {
        return array(
            'generate meta'       => array( 'generate_meta', 'generate-meta' ),
            'keyword suggestions' => array( 'suggest_keywords', 'suggest-keywords' ),
            'readability'         => array( 'analyze_readability', 'analyze-readability' ),
            'internal links'      => array( 'suggest_internal_links', 'internal-links' ),
        );
    }

    /**
     * Each post AI job sends the saved preferences at the top level, next to its context.
     *
     * @dataProvider post_jobs
     *
     * @param string $method   Client method.
     * @param string $endpoint Endpoint under /v1/jobs.
     *
     * @return void
     */
    public function test_post_job_sends_the_preferences( string $method, string $endpoint ): void {
        $context = array(
            'title'   => 'T',
            'content' => 'Text',
            'tone'    => 'casual',
        );

        $this->client()->{$method}( 7, 'hash-1', $context );

        $this->assertStringEndsWith( '/v1/jobs/' . $endpoint, $this->url );
        $this->assertSame(
            array(
                'post_id'      => 7,
                'content_hash' => 'hash-1',
                'context'      => $context,
                'preferences'  => self::sent_ai_preferences(),
            ),
            $this->sent
        );
    }

    /**
     * The image alt text batch sends the saved preferences once for the batch, not per image.
     *
     * @return void
     */
    public function test_image_alt_batch_sends_the_preferences_once(): void {
        $images = array(
            array(
                'attachment_id' => 3,
                'image_url'     => 'https://example.com/a.jpg',
                'language'      => 'en',
            ),
            array(
                'attachment_id' => 4,
                'image_url'     => 'https://example.com/b.jpg',
            ),
        );

        $this->client()->image_alt_batch( $images );

        $this->assertStringEndsWith( '/v1/jobs/image-alt/batch', $this->url );
        $this->assertSame(
            array(
                'images'      => $images,
                'preferences' => self::sent_ai_preferences(),
            ),
            $this->sent
        );
    }
}
