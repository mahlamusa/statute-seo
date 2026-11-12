<?php
/**
 * Tests for ApiClient keyword research requests.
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
 * Covers the keyword research request bodies and the pending jobs they leave.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientKeywordResearchTest extends TestCase {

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
     * Set up Brain\Monkey and HTTP stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        // No site address remembered: job submissions are not held back.
        Functions\when( 'get_option' )->justReturn( '' );

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        $this->stub_pending_jobs();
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
     * AI keyword research sends the seed, user and saved AI preferences, and the pending job keeps the user.
     *
     * @return void
     */
    public function test_keyword_research_records_the_user(): void {
        $this->settings_option = array( 'content_ai' => self::saved_ai_preferences() );
        $receipt               = $this->client()->keyword_research( 'shoes', 6 );

        $this->assertSame( 'job-1', $receipt->job_id );
        $this->assertStringEndsWith( '/v1/jobs/keyword-research', $this->url );
        $this->assertSame(
            array(
                'seed'        => 'shoes',
                'user_id'     => 6,
                'preferences' => self::sent_ai_preferences(),
            ),
            $this->sent
        );
        $this->assertSame( 'keyword_research', $this->pending_jobs['job-1']['type'] );
        $this->assertSame( 6, $this->pending_jobs['job-1']['user_id'] );
        $this->assertSame( 'job-1', $this->pending_jobs['job-1']['job_id'] );
    }

    /**
     * DataForSEO keyword ideas sends the seed as seed_keyword.
     *
     * @return void
     */
    public function test_dataforseo_keyword_ideas_records_the_user(): void {
        $this->client()->dataforseo_keyword_ideas( 'shoes', 6 );

        $this->assertStringEndsWith( '/v1/jobs/dataforseo-keyword-ideas', $this->url );
        $this->assertSame( array( 'seed_keyword' => 'shoes' ), $this->sent );
        $this->assertSame( 'dataforseo_keyword_ideas', $this->pending_jobs['job-1']['type'] );
        $this->assertSame( 6, $this->pending_jobs['job-1']['user_id'] );
    }
}
