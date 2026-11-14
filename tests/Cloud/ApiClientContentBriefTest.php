<?php
/**
 * Tests for the ApiClient content brief request.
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
 * Covers the content brief request body and the pending job it leaves.
 *
 * @covers \StatuteSeo\Cloud\ApiClient
 */
class ApiClientContentBriefTest extends TestCase {

    use StubsPendingJobs;
    use VoicePreferencesFixture;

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
     * The brief sends keyword, country, language and the default voice preferences, and the pending job keeps the user.
     *
     * @return void
     */
    public function test_content_brief_records_the_user(): void {
        $this->voice_profiles = self::saved_voice_profiles();
        $store                = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn(
            new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 )
        );

        $receipt = ( new ApiClient( $store, Mockery::mock( OAuthClient::class ) ) )->content_brief( 'trail shoes', 'GB', 'en', 6 );

        $this->assertSame( 'job-1', $receipt->job_id );
        $this->assertStringEndsWith( '/v1/jobs/content-brief', $this->url );
        $this->assertSame(
            array(
                'keyword'     => 'trail shoes',
                'country'     => 'GB',
                'language'    => 'en',
                'preferences' => self::sent_voice_preferences(),
            ),
            $this->sent
        );
        $this->assertSame( 'content_brief', $this->pending_jobs['job-1']['type'] );
        $this->assertSame( 0, $this->pending_jobs['job-1']['post_id'] );
        $this->assertSame( 6, $this->pending_jobs['job-1']['user_id'] );
        $this->assertSame( 'job-1', $this->pending_jobs['job-1']['job_id'] );
    }

    /**
     * The site language stays the top-level search results language; the voice preferences leave the writing language to Statute Cloud.
     *
     * @return void
     */
    public function test_voice_language_is_auto_while_the_search_language_is_the_site_language(): void {
        $this->voice_profiles = self::saved_voice_profiles();

        $this->client()->content_brief( 'trail shoes', 'US', 'en', 6 );

        $this->assertSame( 'en', $this->sent['language'] );
        $this->assertSame( 'auto', $this->sent['preferences']['language'] );
        $this->assertSame( 'casual', $this->sent['preferences']['tone'] );
        $this->assertSame( array( 'cheap' ), $this->sent['preferences']['terms_avoid'] );
    }

    /**
     * An API client with a connected account.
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
}
