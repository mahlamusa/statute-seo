<?php
/**
 * Tests for InternalLinksService.
 *
 * @package StatuteSeo\Tests\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\InternalLinks;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\InternalLinks\InternalLinksService;
use StatuteSeo\Optimize\SitePostsProvider;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;
use WP_Post;

/**
 * Covers what is sent to Statute Cloud and how suggestions are read back.
 *
 * @covers \StatuteSeo\InternalLinks\InternalLinksService
 */
class InternalLinksServiceTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta, keyed by meta key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Published candidate posts returned by get_posts.
     *
     * @var array<int, object>
     */
    private array $site_posts = array();

    /**
     * Set up Brain\Monkey and WordPress stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $GLOBALS['wpdb']  = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the post locks.
        $this->meta       = array();
        $this->site_posts = array(
            (object) array(
                'ID'         => 7,
                'post_title' => 'Divorce mediation guide',
            ),
        );

        $post               = new WP_Post();
        $post->ID           = 5;
        $post->post_title   = 'Family law';
        $post->post_content = '<p>We offer divorce mediation.</p>';

        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_posts' )->alias(
            function ( $args ) {
                // No pillar content: the pillar query finds nothing.
                return isset( $args['meta_key'] ) ? array() : $this->site_posts;
            }
        );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post ) {
                return 'https://example.test/?p=' . ( is_object( $post ) ? $post->ID : $post );
            }
        );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'get_post_status' )->alias(
            static function ( $id ) {
                return 8 === $id ? 'draft' : 'publish';
            }
        );
        Functions\when( 'get_the_title' )->alias(
            static function ( $id ) {
                return 'Post &amp; ' . $id;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $post_id, $key ) {
                unset( $this->meta[ $key ] );
                return true;
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( '__' )->returnArg();
        Functions\expect( 'wp_update_post' )->never();
        $this->stub_pending_jobs();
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
     * Service with a cloud client double.
     *
     * @param ApiClient $api Cloud client.
     *
     * @return InternalLinksService Service.
     */
    private function service( ApiClient $api ): InternalLinksService {
        return new InternalLinksService( $api, new SitePostsProvider() );
    }

    /**
     * A request sends the site's own published posts as the only targets and returns the hash to poll.
     *
     * @return void
     */
    public function test_request_sends_site_posts_and_queues_job(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->once()
            ->with(
                5,
                Mockery::type( 'string' ),
                Mockery::on(
                    static function ( $context ) {
                        return 'We offer divorce mediation.' === $context['content']
                            && array(
                                array(
                                    'id'    => 7,
                                    'title' => 'Divorce mediation guide',
                                    'url'   => 'https://example.test/?p=7',
                                ),
                            ) === $context['site_posts'];
                    }
                )
            )
            ->andReturn( new JobReceipt( 'job-1', 'queued', null ) );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( InternalLinksService::PENDING, $result['status'] );
        $this->assertSame( 64, strlen( $result['hash'] ) );
        $this->assertSame( $result['hash'], $this->meta[ InternalLinksHandler::REQUESTED_META_KEY ] );
    }

    /**
     * Cached suggestions are returned without a cloud call, with local titles and URLs, minus unpublished targets.
     *
     * @return void
     */
    public function test_request_returns_cached_suggestions_without_cloud_call(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->once()
            ->andReturn( new JobReceipt( 'job-1', 'queued', null ) );
        $hash = $this->service( $api )->request( 5, false )['hash'];

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $hash,
            'data' => array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'divorce mediation',
                    ),
                    array(
                        'target_post_id' => 8,
                        'anchor_text'    => 'draft target',
                    ),
                ),
            ),
        );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( InternalLinksService::COMPLETED, $result['status'] );
        $this->assertCount( 1, $result['suggestions'] );
        $this->assertSame( 'https://example.test/?p=7', $result['suggestions'][0]['target_url'] );
        $this->assertSame( 'Post & 7', $result['suggestions'][0]['target_title'] );
    }

    /**
     * Only the text of paragraphs and lists is sent; a suggestion whose anchor is only in a heading is dropped,
     * and the context shown is the sentence of the post that holds the anchor.
     *
     * @return void
     */
    public function test_suggestions_use_only_text_that_can_take_a_link(): void {
        $post               = new WP_Post();
        $post->ID           = 5;
        $post->post_title   = 'Family law';
        $post->post_content = '<h2>Child custody basics</h2><p>Courts look at many things. We offer divorce mediation for couples.</p>';
        Functions\when( 'get_post' )->justReturn( $post );
        $this->site_posts[] = (object) array(
            'ID'         => 9,
            'post_title' => 'Custody guide',
        );

        $sent = '';
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->once()
            ->andReturnUsing(
                static function ( $post_id, $hash, $context ) use ( &$sent ) {
                    $sent = $context['content'];
                    return new JobReceipt( 'job-1', 'queued', null );
                }
            );
        $hash = $this->service( $api )->request( 5, false )['hash'];
        $this->assertSame( 'Courts look at many things. We offer divorce mediation for couples.', $sent );

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $hash,
            'data' => array(
                'suggestions' => array(
                    array(
                        'target_post_id'  => 9,
                        'anchor_text'     => 'child custody',
                        'context_excerpt' => 'Child custody basics',
                    ),
                    array(
                        'target_post_id'  => 7,
                        'anchor_text'     => 'Divorce Mediation',
                        'context_excerpt' => 'A sentence the AI made up.',
                    ),
                ),
            ),
        );

        $result = $this->service( $api )->status( 5, $hash );

        $this->assertCount( 1, $result['suggestions'] );
        $this->assertSame( 7, $result['suggestions'][0]['target_post_id'] );
        $this->assertSame( 'We offer divorce mediation for couples.', $result['suggestions'][0]['context_excerpt'] );
    }

    /**
     * A post without paragraphs or lists has nothing to link from, so the cloud is not called.
     *
     * @return void
     */
    public function test_post_without_linkable_text_skips_cloud_call(): void {
        $post               = new WP_Post();
        $post->ID           = 5;
        $post->post_title   = 'Family law';
        $post->post_content = '<h2>Only a heading</h2>';
        Functions\when( 'get_post' )->justReturn( $post );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'suggest_internal_links' );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( 'empty_content', $result->get_error_code() );
    }

    /**
     * A password protected post is refused before its text is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_password_protected_post_skips_cloud_call(): void {
        $post                = new WP_Post();
        $post->ID            = 5;
        $post->post_title    = 'Family law';
        $post->post_content  = '<p>Secret divorce mediation notes.</p>';
        $post->post_password = 'secret';
        Functions\when( 'get_post' )->justReturn( $post );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'suggest_internal_links' );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( 'password_protected', $result->get_error_code() );
    }

    /**
     * Changing the default voice profile asks Statute Cloud again instead of showing the earlier suggestions.
     *
     * @return void
     */
    public function test_changed_preferences_ask_again(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->twice()
            ->andReturn( new JobReceipt( 'job-1', 'queued', null ), new JobReceipt( 'job-2', 'queued', null ) );
        $hash = $this->service( $api )->request( 5, false )['hash'];

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $hash,
            'data' => array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'divorce mediation',
                    ),
                ),
            ),
        );
        $this->voice_profiles                         = array(
            array(
                'id'          => 'voice-1',
                'is_default'  => true,
                'style_notes' => 'Warm and plain.',
            ),
        );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( InternalLinksService::PENDING, $result['status'] );
        $this->assertNotSame( $hash, $result['hash'] );
    }

    /**
     * Asking again on purpose, or after every cached suggestion was used, polls a new hash instead of the old result.
     *
     * @return void
     */
    public function test_asking_again_uses_a_new_hash(): void {
        $service = $this->service( $this->queuing_api( 3 ) );
        $first   = $service->request( 5, false )['hash'];

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $first,
            'data' => array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'divorce mediation',
                    ),
                ),
            ),
        );

        $forced = $service->request( 5, true );
        $this->assertSame( InternalLinksService::PENDING, $forced['status'] );
        $this->assertNotSame( $first, $forced['hash'] );
        $this->assertSame( InternalLinksService::PENDING, $service->status( 5, $forced['hash'] )['status'] );
        $this->assertSame( $forced['hash'], $service->status( 5, '' )['hash'] );

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $forced['hash'],
            'data' => array( 'suggestions' => array() ),
        );
        $again                                        = $service->request( 5, false );
        $this->assertSame( InternalLinksService::PENDING, $again['status'] );
        $this->assertNotSame( $forced['hash'], $again['hash'] );
    }

    /**
     * A cloud without the endpoint reports the tool as not available yet.
     *
     * @return void
     */
    public function test_missing_endpoint_is_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->andReturn( new WP_Error( 'api_error', 'Not Found', array( 'status' => 404 ) ) );

        $result = $this->service( $api )->request( 5, false );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'not_available', $result->get_error_code() );
    }

    /**
     * Without other published posts there is nothing to link to, so the cloud is not called.
     *
     * @return void
     */
    public function test_no_candidates_skips_cloud_call(): void {
        $this->site_posts = array();
        $api              = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'suggest_internal_links' );

        $result = $this->service( $api )->request( 5, false );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_link_targets', $result->get_error_code() );
    }

    /**
     * Polling reports pending while the job runs, then failed when the job failed.
     *
     * @return void
     */
    public function test_status_reports_pending_then_failed(): void {
        $service = $this->service( $this->queuing_api( 1 ) );
        $hash    = $service->request( 5, false )['hash'];

        $this->assertSame( InternalLinksService::PENDING, $service->status( 5, $hash )['status'] );

        $this->meta[ InternalLinksHandler::FAILED_META_KEY ] = array(
            'hash'    => $hash,
            'message' => 'Provider failed.',
        );
        $status = $service->status( 5, $hash );

        $this->assertSame( InternalLinksService::FAILED, $status['status'] );
        $this->assertSame( 'Provider failed.', $status['message'] );
    }

    /**
     * A job that is no longer in flight and left no result, for example after a
     * reconnect or an expired pending record, reads as failed instead of pending forever.
     *
     * @return void
     */
    public function test_status_reports_a_vanished_job_as_failed(): void {
        $service = $this->service( $this->queuing_api( 1 ) );
        $hash    = $service->request( 5, false )['hash'];

        $this->pending_jobs = array();
        $status             = $service->status( 5, $hash );

        $this->assertSame( InternalLinksService::FAILED, $status['status'] );
        $this->assertSame( $hash, $status['hash'] );
        $this->assertSame( 'Statute Cloud did not return a result. Try again.', $status['message'] );
    }

    /**
     * Each focus keyword is cut to the 120 characters Statute Cloud accepts, and empty ones are dropped.
     *
     * @return void
     */
    public function test_request_caps_focus_keyword_length(): void {
        $this->meta['_statute_seo_focus_keywords'] = array( str_repeat( 'a', 130 ), '', 'mediation' );

        $sent = array();
        $api  = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->once()
            ->andReturnUsing(
                static function ( $post_id, $hash, $context ) use ( &$sent ) {
                    $sent = $context['focus_keywords'];
                    return new JobReceipt( 'job-1', 'queued', null );
                }
            );

        $this->service( $api )->request( 5, false );

        $this->assertSame( array( str_repeat( 'a', 120 ), 'mediation' ), $sent );
    }

    /**
     * Cloud double that queues one job per call, recorded as pending like ApiClient does.
     *
     * @param int $times Calls expected.
     *
     * @return ApiClient Double.
     */
    private function queuing_api( int $times ): ApiClient {
        $count = 0;
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )
            ->times( $times )
            ->andReturnUsing(
                static function ( $post_id, $hash ) use ( &$count ) {
                    $job_id = 'job-' . ( ++$count );
                    PendingJobs::add(
                        $job_id,
                        array(
                            'post_id'      => $post_id,
                            'type'         => InternalLinksHandler::TYPE,
                            'content_hash' => $hash,
                        )
                    );
                    return new JobReceipt( $job_id, 'queued', null );
                }
            );
        return $api;
    }

    /**
     * Asking again while the same request runs polls that job instead of paying for a second one.
     *
     * @return void
     */
    public function test_identical_request_while_pending_reuses_the_running_job(): void {
        $service = $this->service( $this->queuing_api( 1 ) );

        $first  = $service->request( 5, false );
        $second = $service->request( 5, false );

        $this->assertSame( InternalLinksService::PENDING, $second['status'] );
        $this->assertSame( $first['hash'], $second['hash'] );
    }

    /**
     * Asking again on purpose is a new paid request, so it is sent while an older job runs.
     *
     * @return void
     */
    public function test_forced_request_while_pending_submits_a_new_job(): void {
        $service = $this->service( $this->queuing_api( 2 ) );

        $first  = $service->request( 5, false );
        $forced = $service->request( 5, true );

        $this->assertNotSame( $first['hash'], $forced['hash'] );
    }

    /**
     * Without a hash, the status reports the running job so the panel can resume
     * polling; once its pending record is gone it reports the stored suggestions,
     * and the same request is sent again.
     *
     * @return void
     */
    public function test_status_without_hash_reports_the_running_job(): void {
        $service = $this->service( $this->queuing_api( 2 ) );
        $queued  = $service->request( 5, false );

        $this->assertSame(
            array(
                'status'      => InternalLinksService::PENDING,
                'hash'        => $queued['hash'],
                'suggestions' => array(),
            ),
            $service->status( 5, '' )
        );

        // The webhook never arrived and the pending record expired.
        $this->pending_jobs = array();
        $this->assertSame( InternalLinksService::IDLE, $service->status( 5, '' )['status'] );
        $this->assertSame( $queued['hash'], $service->request( 5, false )['hash'] );
    }

    /**
     * A request while another request holds the post's lock sends nothing and is refused as in progress.
     *
     * @return void
     */
    public function test_request_while_another_request_sends_is_refused_without_a_cloud_call(): void {
        $other = new PostJobClaims( InternalLinksHandler::TYPE );
        $this->assertTrue( $other->hold( 5 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldNotReceive( 'suggest_internal_links' );

        $result = $this->service( $api )->request( 5, false );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( InternalLinksService::IN_PROGRESS, $result->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $result->get_error_data() );
        $this->assertArrayNotHasKey( InternalLinksService::GENERATION_META_KEY, $this->meta, 'Nothing is bumped while locked out.' );
    }

    /**
     * Suggestions cached for the content are answered while another request holds the post's lock, without taking it.
     *
     * @return void
     */
    public function test_cached_suggestions_are_answered_while_another_request_sends(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'suggest_internal_links' )->once()->andReturn( new JobReceipt( 'job-1', 'queued', null ) );
        $hash = $this->service( $api )->request( 5, false )['hash'];

        $this->meta[ InternalLinksHandler::META_KEY ] = array(
            'hash' => $hash,
            'data' => array(
                'suggestions' => array(
                    array(
                        'target_post_id' => 7,
                        'anchor_text'    => 'divorce mediation',
                    ),
                ),
            ),
        );
        $other                                        = new PostJobClaims( InternalLinksHandler::TYPE );
        $this->assertTrue( $other->hold( 5 ) );

        $result = $this->service( $api )->request( 5, false );

        $this->assertSame( InternalLinksService::COMPLETED, $result['status'] );
        $this->assertCount( 1, $result['suggestions'] );
        $this->assertCount( 1, $GLOBALS['wpdb']->rows, 'Only the other request holds the lock.' );
    }

    /**
     * The lock is released whether Statute Cloud took the job, refused it or the request threw.
     *
     * @return void
     */
    public function test_request_releases_the_lock_on_every_outcome(): void {
        $this->service( $this->queuing_api( 1 ) )->request( 5, false );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released after the job was queued.' );

        $refusing = Mockery::mock( ApiClient::class );
        $refusing->shouldReceive( 'suggest_internal_links' )->andReturn( new WP_Error( 'http_request_failed', 'Timed out.' ) );
        $this->assertInstanceOf( WP_Error::class, $this->service( $refusing )->request( 5, true ) );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released after a cloud error.' );

        $throwing = Mockery::mock( ApiClient::class );
        $throwing->shouldReceive( 'suggest_internal_links' )->andThrow( new RuntimeException( 'Boom.' ) );
        try {
            $this->service( $throwing )->request( 5, true );
            $this->fail( 'The exception must reach the caller.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'Released when the request threw.' );
        }
    }
}
