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
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\PendingJobs;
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
     * Timeout captured from wp_remote_request().
     *
     * @var int
     */
    private int $timeout = 0;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    use StubsPendingJobs;
    use AiPreferencesFixture;

    /**
     * Set up Brain\Monkey and HTTP/option stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        // No site address remembered: job submissions are not held back.
        Functions\when( 'get_option' )->justReturn( '' );

        $this->sent    = array();
        $this->url     = '';
        $this->timeout = 0;
        $this->meta    = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $this->stub_pending_jobs();
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ (int) $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->url     = $url;
                $this->sent    = json_decode( $args['body'], true );
                $this->timeout = $args['timeout'];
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
     * Single optimize sends the request payload and the saved AI preferences as the body and records the post and content hash.
     *
     * @return void
     */
    public function test_optimize_post_sends_payload_as_body(): void {
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"job-1","status":"queued"}' );
        $this->settings_option = array( 'content_ai' => self::saved_ai_preferences() );

        $payload = array(
            'post_id' => 42,
            'metrics' => array( 'title_power_word' ),
            'blocks'  => array(),
        );
        $receipt = $this->client()->optimize_post(
            $payload,
            array(
                'content_hash'  => 'hash-1',
                'site_post_ids' => array( 7 ),
                'user_id'       => 3,
            )
        );

        $this->assertSame( 'job-1', $receipt->job_id );
        $this->assertStringEndsWith( '/v1/jobs/optimize', $this->url );
        $this->assertSame( $payload + array( 'preferences' => self::sent_ai_preferences() ), $this->sent );
        $this->assertSame( 42, $this->pending_jobs['job-1']['post_id'] );
        $this->assertSame( 'optimize', $this->pending_jobs['job-1']['type'] );
        $this->assertSame( 'hash-1', $this->pending_jobs['job-1']['content_hash'] );
        $this->assertSame( array( 7 ), $this->pending_jobs['job-1']['site_post_ids'] );
        $this->assertSame( 3, $this->pending_jobs['job-1']['user_id'] );
        $this->assertSame( 5, $this->timeout );
        $this->assertSame(
            array(
                'job_id' => 'job-1',
                'hash'   => 'hash-1',
            ),
            LatestPostJob::in_flight( 42, 'optimize' ),
            'The job is the post running optimize, so a second request reuses it.'
        );

        PendingJobs::delete( 'job-1' );
        $this->assertNull( LatestPostJob::in_flight( 42, 'optimize' ), 'Once the webhook arrives a new optimize can be sent.' );
    }

    /**
     * Bulk optimize sends a posts array with the saved AI preferences once at the top level, and stores one pending optimize job per post.
     *
     * @return void
     */
    public function test_bulk_optimize_stores_a_pending_job_per_post(): void {
        Functions\when( 'wp_remote_retrieve_body' )->justReturn(
            '{"batch_id":"b-1","status":"queued","jobs":[{"post_id":1,"job_id":"j-1"},{"post_id":2,"job_id":"j-2"},{"post_id":0,"job_id":"bad"}]}'
        );
        $this->settings_option = array( 'content_ai' => self::saved_ai_preferences() );

        $posts   = array(
            array(
                'post_id' => 1,
                'metrics' => array( 'single_h1' ),
            ),
            array(
                'post_id' => 2,
                'metrics' => array( 'passive_voice' ),
            ),
        );
        $receipt = $this->client()->bulk_optimize(
            $posts,
            array(
                1 => array( 'content_hash' => 'h1' ),
                2 => array(
                    'content_hash'  => 'h2',
                    'site_post_ids' => array( 9 ),
                ),
            ),
            5
        );

        $this->assertStringEndsWith( '/v1/jobs/bulk-optimize', $this->url );
        $this->assertSame(
            array(
                'posts'       => $posts,
                'preferences' => self::sent_ai_preferences(),
            ),
            $this->sent
        );
        $this->assertSame( 30, $this->timeout );
        $this->assertSame( 'b-1', $receipt->batch_id );
        $this->assertSame(
            array(
                1 => 'j-1',
                2 => 'j-2',
            ),
            $receipt->jobs
        );
        $this->assertSame( array( 'j-1', 'j-2' ), array_keys( $this->pending_jobs ) );
        $this->assertSame( 'optimize', $this->pending_jobs['j-2']['type'] );
        $this->assertSame( 2, $this->pending_jobs['j-2']['post_id'] );
        $this->assertSame( 'h2', $this->pending_jobs['j-2']['content_hash'] );
        $this->assertSame( 'b-1', $this->pending_jobs['j-2']['batch_id'] );
        $this->assertSame( 5, $this->pending_jobs['j-2']['user_id'] );
        $this->assertSame( array( 9 ), $this->pending_jobs['j-2']['site_post_ids'] );
        $this->assertSame( 'j-1', LatestPostJob::in_flight( 1, 'optimize' )['job_id'] ?? null );
        $this->assertSame(
            array(
                'job_id' => 'j-2',
                'hash'   => 'h2',
            ),
            LatestPostJob::in_flight( 2, 'optimize' )
        );
    }

    /**
     * A batch job submission goes to its jobs endpoint with the longer batch timeout.
     *
     * @return void
     */
    public function test_post_batch_job_uses_batch_timeout(): void {
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"batch_id":"b-1","jobs":[]}' );

        $body = array( 'posts' => array( array( 'post_id' => 1 ) ) );
        $this->client()->post_batch_job( 'generate-meta/batch', $body );

        $this->assertStringEndsWith( '/v1/jobs/generate-meta/batch', $this->url );
        $this->assertSame( $body, $this->sent );
        $this->assertSame( 30, $this->timeout );
    }
}
