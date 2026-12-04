<?php
/**
 * Tests for the FAQ generator service, request body and job handler.
 *
 * @package StatuteSeo\Tests\Cloud\Faq
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\Faq;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Faq\FaqRequestBuilder;
use StatuteSeo\Cloud\Faq\FaqService;
use StatuteSeo\Cloud\Faq\FaqStatus;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Tests\Cloud\VoicePreferencesFixture;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use StatuteSeo\Tests\Support\MetaSlashing;
use WP_Error;
use WP_Post;

/**
 * Covers starting a FAQ job and recording its result.
 *
 * @covers \StatuteSeo\Cloud\Faq\FaqService
 * @covers \StatuteSeo\Cloud\Faq\FaqRequestBuilder
 * @covers \StatuteSeo\Cloud\Faq\FaqStatus
 * @covers \StatuteSeo\Cloud\Jobs\FaqJobHandler
 * @covers \StatuteSeo\Cloud\ApiClient::faq
 * @covers \StatuteSeo\Cloud\PendingJobs::outlived
 * @covers \StatuteSeo\Cloud\LatestPostJob
 * @since 1.0.0
 */
class FaqServiceTest extends TestCase {

    use MetaSlashing;
    use StubsPendingJobs;
    use VoicePreferencesFixture;

    /**
     * Post meta written during the test, keyed by post ID then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and the meta stubs.
     *
     * The update stub unslashes like WordPress, so a writer that forgets
     * wp_slash() loses its backslashes here too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the post locks.
        Functions\when( 'wp_cache_delete' )->justReturn( true );
        // No site address remembered: job submissions are not held back.
        Functions\when( 'get_option' )->justReturn( '' );

        $this->meta = array();
        $this->stub_wp_slash();
        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $post_id ][ $key ] = self::meta_unslash( $value );
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $text ) {
                return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress is not loaded in unit tests.
            }
        );
        Functions\when( 'sanitize_textarea_field' )->alias(
            static function ( $text ) {
                return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress is not loaded in unit tests.
            }
        );
        Functions\when( 'wp_specialchars_decode' )->alias(
            static function ( $text, $quote_style ) {
                return htmlspecialchars_decode( (string) $text, $quote_style );
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A post double.
     *
     * @param int $id Post ID.
     *
     * @return WP_Post Post.
     */
    private function post( int $id ): WP_Post {
        $post     = Mockery::mock( WP_Post::class );
        $post->ID = $id;
        return $post;
    }

    /**
     * A service whose builder returns the given body.
     *
     * @param ApiClient            $api  Cloud client.
     * @param array<string, mixed> $body Body the builder returns.
     *
     * @return FaqService Service.
     */
    private function service( ApiClient $api, array $body ): FaqService {
        $builder = Mockery::mock( FaqRequestBuilder::class );
        $builder->shouldReceive( 'build' )->andReturn( $body );
        Functions\when( 'get_post' )->alias( fn ( $id ) => $this->post( (int) $id ) );
        return new FaqService( $api, $builder );
    }

    /**
     * The body carries the trimmed text and title, and leaves out an empty focus keyword.
     *
     * @return void
     */
    public function test_body_shapes_the_request(): void {
        $this->assertSame(
            array(
                'post_id' => 4,
                'content' => 'Some text',
                'title'   => 'Title',
            ),
            FaqRequestBuilder::body( 4, '  Some text ', ' Title ', ' ' )
        );

        $body = FaqRequestBuilder::body( 4, 'Text', 'Title', str_repeat( 'k', 250 ) );
        $this->assertSame( 200, mb_strlen( $body['focus_keyword'] ) );
    }

    /**
     * A post without text is refused before calling the cloud.
     *
     * @return void
     */
    public function test_start_refuses_empty_content(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'faq' );

        $result = $this->service(
            $api,
            array(
                'post_id' => 5,
                'content' => '',
                'title'   => 'T',
            )
        )->start( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_content', $result->get_error_code() );
        $this->assertSame( array( 'status' => 422 ), $result->get_error_data() );
    }

    /**
     * A password protected post is refused before its text is read or sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_refuses_a_password_protected_post(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'faq' );
        $builder = Mockery::mock( FaqRequestBuilder::class );
        $builder->shouldNotReceive( 'build' );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                $post                = $this->post( (int) $id );
                $post->post_password = 'secret';
                return $post;
            }
        );

        $result = ( new FaqService( $api, $builder ) )->start( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'password_protected', $result->get_error_code() );
        $this->assertSame( array( 'status' => 422 ), $result->get_error_data() );
    }

    /**
     * A queued job marks the post's FAQ status as queued.
     *
     * @return void
     */
    public function test_start_marks_the_post_queued(): void {
        $body = array(
            'post_id' => 5,
            'content' => 'Text',
            'title'   => 'T',
        );
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->once()->with( $body )->andReturn( new JobReceipt( 'job-1', 'queued', null ) );

        $receipt = $this->service( $api, $body )->start( 5 );

        $this->assertInstanceOf( JobReceipt::class, $receipt );
        $this->assertSame( FaqStatus::QUEUED, FaqStatus::get( 5 )['status'] );
    }

    /**
     * A second start for the same request while the first job runs reuses that job.
     *
     * @return void
     */
    public function test_start_reuses_the_running_job_for_the_same_request(): void {
        $this->stub_pending_jobs();
        $body = array(
            'post_id' => 5,
            'content' => 'Text',
            'title'   => 'T',
        );
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->once()->with( $body )->andReturnUsing(
            static function ( array $sent ) {
                PendingJobs::add(
                    'job-1',
                    array(
                        'post_id' => 5,
                        'type'    => FaqJobHandler::TYPE,
                    )
                );
                LatestPostJob::remember( 5, FaqJobHandler::TYPE, 'job-1', FaqRequestBuilder::hash( $sent ) );
                return new JobReceipt( 'job-1', 'queued', null );
            }
        );
        $service = $this->service( $api, $body );

        $this->assertSame( 'job-1', $service->start( 5 )->job_id );
        $this->assertSame( 'job-1', $service->start( 5 )->job_id, 'The running job is returned instead of paying for a second one.' );
    }

    /**
     * A new job is sent once the running one ended, or when the request changed.
     *
     * @return void
     */
    public function test_start_sends_a_new_job_after_the_running_one_ended_or_the_request_changed(): void {
        $this->stub_pending_jobs();
        $body = array(
            'post_id' => 5,
            'content' => 'Text',
            'title'   => 'T',
        );
        PendingJobs::add(
            'job-1',
            array(
                'post_id' => 5,
                'type'    => FaqJobHandler::TYPE,
            )
        );
        LatestPostJob::remember( 5, FaqJobHandler::TYPE, 'job-1', FaqRequestBuilder::hash( array( 'content' => 'Old text' ) + $body ) );

        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->twice()->andReturn( new JobReceipt( 'job-2', 'queued', null ), new JobReceipt( 'job-3', 'queued', null ) );
        $service = $this->service( $api, $body );

        $this->assertSame( 'job-2', $service->start( 5 )->job_id, 'Changed post text sends a new job.' );

        LatestPostJob::remember( 5, FaqJobHandler::TYPE, 'job-1', FaqRequestBuilder::hash( $body ) );
        PendingJobs::delete( 'job-1' );
        $this->assertSame( 'job-3', $service->start( 5 )->job_id, 'Once the webhook, a failure or the pending lifetime ends the job, a new one is sent.' );
    }

    /**
     * A 404 from the cloud means the endpoint is not deployed yet.
     *
     * @return void
     */
    public function test_start_reports_a_missing_endpoint_as_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->andReturn( new WP_Error( 'api_error', 'Not Found', array( 'status' => 404 ) ) );

        $result = $this->service(
            $api,
            array(
                'post_id' => 5,
                'content' => 'Text',
                'title'   => 'T',
            )
        )->start( 5 );

        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertNull( FaqStatus::get( 5 ) );
    }

    /**
     * Other cloud errors pass through for CloudErrorMapper.
     *
     * @return void
     */
    public function test_start_passes_cloud_errors_through(): void {
        $error = new WP_Error(
            'api_error',
            'Out of credits',
            array(
                'status' => 429,
                'code'   => 'credits_exhausted',
            )
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->andReturn( $error );

        $result = $this->service(
            $api,
            array(
                'post_id' => 5,
                'content' => 'Text',
                'title'   => 'T',
            )
        )->start( 5 );

        $this->assertSame( $error, $result );
    }

    /**
     * ApiClient posts the body with the voice preferences to the FAQ endpoint and records a pending faq job.
     *
     * @return void
     */
    public function test_api_client_submits_the_faq_job(): void {
        $sent = array();
        $url  = '';
        Functions\when( 'wp_remote_request' )->alias(
            function ( $request_url, $args ) use ( &$sent, &$url ) {
                $url  = $request_url;
                $sent = json_decode( $args['body'], true );
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 202 );
        Functions\when( 'wp_remote_retrieve_body' )->justReturn( '{"job_id":"job-9","status":"queued","cached":false}' );
        $this->stub_pending_jobs();
        $this->voice_profiles = self::saved_voice_profiles();

        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn(
            new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 )
        );
        $body    = array(
            'post_id'       => 8,
            'content'       => 'Text',
            'title'         => 'T',
            'focus_keyword' => 'kw',
        );
        $receipt = ( new ApiClient( $store, Mockery::mock( OAuthClient::class ) ) )->faq( $body );

        $this->assertSame( 'job-9', $receipt->job_id );
        $this->assertStringEndsWith( '/v1/jobs/faq', $url );
        $this->assertSame( $body + array( 'preferences' => self::sent_voice_preferences() ), $sent );
        $this->assertSame( 8, $this->pending_jobs['job-9']['post_id'] );
        $this->assertSame( FaqJobHandler::TYPE, $this->pending_jobs['job-9']['type'] );
        $this->assertSame(
            array(
                'job_id' => 'job-9',
                'hash'   => FaqRequestBuilder::hash( $body ),
            ),
            LatestPostJob::in_flight( 8, FaqJobHandler::TYPE ),
            'The job is the post running FAQ job, so the same request reuses it.'
        );
    }

    /**
     * The webhook result is cleaned, capped and stored as completed.
     *
     * @return void
     */
    public function test_handler_stores_clean_pairs(): void {
        $faqs   = array(
            array(
                'question' => '<b>What is it?</b>',
                'answer'   => 'A <script>x</script>thing.',
            ),
            array(
                'question' => 'No answer?',
                'answer'   => '',
            ),
            'junk',
        );
        $faqs[] = array(
            'question' => str_repeat( 'q', 300 ),
            'answer'   => str_repeat( 'a', 1200 ),
        );

        LatestPostJob::remember( 3, FaqJobHandler::TYPE, 'j1', 'hash' );

        $this->assertTrue( FaqJobHandler::handle( 'j1', 3, array( 'faqs' => $faqs ) ) );

        $status = FaqStatus::get( 3 );
        $this->assertSame( FaqStatus::COMPLETED, $status['status'] );
        $this->assertCount( 2, $status['faqs'] );
        $this->assertSame( 'What is it?', $status['faqs'][0]['question'] );
        $this->assertSame( 'A xthing.', $status['faqs'][0]['answer'] );
        $this->assertSame( 200, mb_strlen( $status['faqs'][1]['question'] ) );
        $this->assertSame( 1000, mb_strlen( $status['faqs'][1]['answer'] ) );
    }

    /**
     * A stray less-than sign the sanitizers encode is decoded back to plain text.
     *
     * @return void
     */
    public function test_clean_pairs_keeps_less_than_as_plain_text(): void {
        // WordPress sanitizers encode a "<" that does not open a tag as "&lt;".
        $encode = static function ( $text ) {
            return str_replace( '<', '&lt;', (string) $text );
        };
        Functions\when( 'sanitize_text_field' )->alias( $encode );
        Functions\when( 'sanitize_textarea_field' )->alias( $encode );

        $this->assertSame(
            array(
                array(
                    'question' => 'Is x < y?',
                    'answer'   => 'Yes, x < y & y > x.',
                ),
            ),
            FaqJobHandler::clean_pairs(
                array(
                    array(
                        'question' => 'Is x < y?',
                        'answer'   => 'Yes, x < y & y > x.',
                    ),
                )
            )
        );
    }

    /**
     * At most ten pairs are kept.
     *
     * @return void
     */
    public function test_clean_pairs_keeps_ten(): void {
        $raw = array_fill(
            0,
            12,
            array(
                'question' => 'Q',
                'answer'   => 'A',
            )
        );
        $this->assertCount( 10, FaqJobHandler::clean_pairs( $raw ) );
    }

    /**
     * A result without usable pairs is recorded as failed.
     *
     * @return void
     */
    public function test_handler_fails_on_empty_result(): void {
        LatestPostJob::remember( 3, FaqJobHandler::TYPE, 'j1', 'hash' );

        $this->assertFalse( FaqJobHandler::handle( 'j1', 3, array( 'faqs' => array() ) ) );
        $this->assertSame( FaqStatus::FAILED, FaqStatus::get( 3 )['status'] );
    }

    /**
     * A failure webhook marks only FAQ jobs as failed.
     *
     * @return void
     */
    public function test_failed_listener_only_handles_faq_jobs(): void {
        LatestPostJob::remember( 3, FaqJobHandler::TYPE, 'j2', 'hash' );
        FaqJobHandler::failed(
            'j2',
            array(
                'type'    => 'optimize',
                'post_id' => 3,
            ),
            array()
        );
        $this->assertNull( FaqStatus::get( 3 ) );

        FaqJobHandler::failed(
            'j2',
            array(
                'type'    => 'faq',
                'post_id' => 3,
            ),
            array(
                'error' => array(
                    'code'    => 'job_failed',
                    'message' => 'Model error',
                ),
            )
        );
        $status = FaqStatus::get( 3 );
        $this->assertSame( FaqStatus::FAILED, $status['status'] );
        $this->assertSame( 'Model error', $status['message'] );
    }

    /**
     * A queued run older than the pending-job lifetime is reported as failed; a recent one stays queued.
     *
     * @return void
     */
    public function test_queued_status_older_than_pending_job_lifetime_is_failed(): void {
        FaqStatus::set( 3, FaqStatus::QUEUED );
        $this->assertSame( FaqStatus::QUEUED, FaqStatus::get( 3 )['status'] );

        $this->meta[3]['_statute_seo_faq_status']['at'] = time() - PendingJobs::ttl() - 1;
        $status = FaqStatus::get( 3 );
        $this->assertSame( FaqStatus::FAILED, $status['status'] );
        $this->assertSame( 'No result arrived from Statute Cloud. Run it again.', $status['message'] );
        $this->assertSame( array(), $status['faqs'] );
    }

    /**
     * A queued run from before the site disconnected is reported as failed, so the editor can run it again.
     *
     * @return void
     */
    public function test_queued_status_from_before_a_disconnect_is_failed(): void {
        FaqStatus::set( 3, FaqStatus::QUEUED );

        // A disconnect wrote a new connection stamp.
        Functions\when( 'get_option' )->justReturn( 'new-stamp' );
        $status = FaqStatus::get( 3 );

        $this->assertSame( FaqStatus::FAILED, $status['status'] );
        $this->assertSame( 'The site was disconnected from Statute Cloud before the result arrived. Run it again.', $status['message'] );
    }

    /**
     * An old completed run keeps its pairs.
     *
     * @return void
     */
    public function test_old_completed_status_is_unchanged(): void {
        $faqs = array(
            array(
                'question' => 'Q?',
                'answer'   => 'A.',
            ),
        );
        FaqStatus::set( 3, FaqStatus::COMPLETED, $faqs );
        $this->meta[3]['_statute_seo_faq_status']['at'] = time() - PendingJobs::ttl() - 1;

        $status = FaqStatus::get( 3 );
        $this->assertSame( FaqStatus::COMPLETED, $status['status'] );
        $this->assertSame( $faqs, $status['faqs'] );
    }

    /**
     * Generated questions, answers and the message keep their backslashes, quotes and accents.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_status_text_round_trips_with_backslashes(): void {
        $faqs = array(
            array(
                'question' => 'Where is C:\\path\\to?',
                'answer'   => 'Say \\"quoted\\" and "café".',
            ),
        );

        FaqStatus::set( 3, FaqStatus::COMPLETED, $faqs, 'Done \\o/ café' );

        $status = FaqStatus::get( 3 );
        $this->assertSame( $faqs, $status['faqs'] );
        $this->assertSame( 'Done \\o/ café', $status['message'] );
    }

    /**
     * A start while another request holds the post's FAQ lock sends nothing and is refused as in progress.
     *
     * @return void
     */
    public function test_start_while_another_request_sends_a_faq_is_refused_without_a_cloud_call(): void {
        $this->stub_pending_jobs();
        $other = new PostJobClaims( FaqJobHandler::TYPE );
        $this->assertTrue( $other->hold( 5 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'faq' );

        $result = $this->service(
            $api,
            array(
                'post_id' => 5,
                'content' => 'Text',
            )
        )->start( 5 );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( FaqService::IN_PROGRESS, $result->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $result->get_error_data() );
        $this->assertSame( array( PostJobClaims::PREFIX . 'faq_5' ), array_keys( $GLOBALS['wpdb']->rows ), 'Only the other request still holds the lock.' );
    }

    /**
     * The lock is released whether Statute Cloud took the job, refused it or the request threw.
     *
     * @return void
     */
    public function test_start_releases_the_lock_on_every_outcome(): void {
        $this->stub_pending_jobs();
        $body = array(
            'post_id' => 5,
            'content' => 'Text',
        );
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'faq' )->andReturn( new JobReceipt( 'job-1', 'queued', null ), new WP_Error( 'http_request_failed', 'Timed out.' ) );
        $service = $this->service( $api, $body );

        $this->assertInstanceOf( JobReceipt::class, $service->start( 5 ) );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released after the job was queued.' );

        $this->assertInstanceOf( WP_Error::class, $service->start( 6 ) );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released after a cloud error.' );

        $throwing = Mockery::mock( ApiClient::class );
        $throwing->shouldReceive( 'faq' )->andThrow( new RuntimeException( 'Boom.' ) );
        try {
            $this->service( $throwing, $body )->start( 7 );
            $this->fail( 'The exception must reach the caller.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released when the request threw.' );
        }
    }
}
