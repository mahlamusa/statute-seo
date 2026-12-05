<?php
/**
 * Tests for the services behind the research abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\CloudAi\CloudFailure;
use StatuteSeo\Abilities\Research\CloudAuditJobs;
use StatuteSeo\Abilities\Research\JobStart;
use StatuteSeo\Abilities\Research\PostAiService;
use StatuteSeo\Abilities\Research\UserResearchService;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudAuditRun;
use StatuteSeo\Cloud\Faq\FaqRequestBuilder;
use StatuteSeo\Cloud\Faq\FaqService;
use StatuteSeo\Cloud\Faq\FaqStatus;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\OptionLock;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Cloud\SiteCloudAudit;
use StatuteSeo\InternalLinks\InternalLinksService;
use StatuteSeo\Optimize\SitePostsProvider;
use StatuteSeo\Services\ContentBrief\ContentBriefService;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use RuntimeException;
use WP_Error;
use WP_Post;

/**
 * Covers starting each research job through the screens' services with a
 * mocked Statute Cloud client, and reading it back through the job resolver
 * from what the screens store: running, complete with the result, failed,
 * and cancelled once a newer run replaced it. An agent call that overlaps
 * another request for the same post's FAQ sends nothing and is not charged.
 *
 * @covers \StatuteSeo\Abilities\Research\UserResearchService
 * @covers \StatuteSeo\Abilities\Research\PostAiService
 * @covers \StatuteSeo\Abilities\Research\CloudAuditJobs
 * @covers \StatuteSeo\Abilities\CloudAi\CloudFailure
 */
class ResearchJobsTest extends AbilitiesTestCase {

    /**
     * User meta, by user ID then key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $user_meta = array();

    /**
     * Post meta, by post ID then key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $post_meta = array();

    /**
     * Mocked Statute Cloud client.
     *
     * @var ApiClient&\Mockery\MockInterface
     */
    private $api;

    /**
     * Job registry.
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Runs in place of each one-second wait of a start while another request is starting the same run.
     *
     * @since 1.0.0
     *
     * @var callable
     */
    private $pause;

    /**
     * Number of waits, and of drops of this request's cache, so far.
     *
     * @since 1.0.0
     *
     * @var array{pauses: int, flushes: int}
     */
    private array $waits = array(
        'pauses'  => 0,
        'flushes' => 0,
    );

    /**
     * Set up the meta stubs, the lock table and the mocked client.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->user_meta = array();
        $this->post_meta = array();
        $this->api       = Mockery::mock( ApiClient::class );
        $this->jobs      = new JobRegistry();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the post locks.
        $this->pause     = static function (): void {};
        $this->waits     = array(
            'pauses'  => 0,
            'flushes' => 0,
        );
        Functions\when( 'wp_cache_supports' )->justReturn( true );
        Functions\when( 'wp_cache_flush_runtime' )->alias(
            function (): bool {
                ++$this->waits['flushes'];
                return true;
            }
        );

        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'wp_cache_delete' )->justReturn( true );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_user_meta' )->alias(
            function ( $user_id, $key ) {
                return $this->user_meta[ (int) $user_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_user_meta' )->alias(
            function ( $user_id, $key, $value ) {
                $this->user_meta[ (int) $user_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->post_meta[ (int) $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->post_meta[ (int) $post_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post                = new WP_Post();
                $post->ID            = (int) $id;
                $post->post_password = '';
                return $post;
            }
        );
    }

    /**
     * Starter whose waits run {@see self::$pause} instead of sleeping.
     *
     * @since 1.0.0
     *
     * @return JobStart Starter.
     */
    private function starter(): JobStart {
        return new JobStart(
            function (): void {
                ++$this->waits['pauses'];
                ( $this->pause )();
            }
        );
    }

    /**
     * Mapping of cloud errors for the services.
     *
     * @return CloudFailure Mapping.
     */
    private function failure(): CloudFailure {
        return new CloudFailure( new CloudRequirement( $this->cloud( $this->account() ) ) );
    }

    /**
     * Keyword research and content briefs over the mocked client.
     *
     * @return UserResearchService Service.
     */
    private function research(): UserResearchService {
        return new UserResearchService( new KeywordResearchService( $this->api ), new ContentBriefService( $this->api ), $this->failure(), $this->jobs, $this->starter() );
    }

    /**
     * FAQ and link suggestions over the mocked client.
     *
     * @return PostAiService Service.
     */
    private function posts(): PostAiService {
        $builder = Mockery::mock( FaqRequestBuilder::class );
        $builder->shouldReceive( 'build' )->andReturnUsing(
            static function ( WP_Post $post ): array {
                return array(
                    'post_id' => $post->ID,
                    'content' => 'Text',
                );
            }
        );

        return new PostAiService( new FaqService( $this->api, $builder ), new InternalLinksService( $this->api, new SitePostsProvider() ), $this->failure(), $this->jobs, $this->starter() );
    }

    /**
     * The status a job resolves to.
     *
     * @param AbilityOutcome $outcome  Outcome of the start.
     * @param callable       $resolver Resolver.
     *
     * @return array<string, mixed> Status.
     */
    private function resolve( AbilityOutcome $outcome, callable $resolver ): array {
        return $resolver( $this->jobs->find( $outcome->job_id() ) );
    }

    /**
     * A keyword research job runs, then lists at most the limit of keywords, and is cancelled once a newer run replaced it.
     *
     * A second run while the first still waits for its result answers
     * already_running with a job that follows the first, sends nothing, and
     * leaves the first job's result in place.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keyword_research_job(): void {
        $this->api->shouldReceive( 'keyword_research' )->twice()->with( 'divorce', 3 )->andReturnUsing(
            static function (): JobReceipt {
                static $count = 0;
                $job_id       = 'cloud-' . ( ++$count );
                PendingJobs::add( $job_id, array( 'type' => 'keyword_research' ) );
                return new JobReceipt( $job_id, 'queued', null );
            }
        );
        $service = $this->research();

        $outcome = $service->keyword_research(
            array(
                'seed'  => 'divorce',
                'limit' => 2,
            )
        );
        $this->assertSame(
            array(
                'job_id'          => $outcome->job_id(),
                'already_running' => false,
            ),
            $outcome->output()
        );
        $this->assertSame( array( 'status' => 'running' ), $this->resolve( $outcome, array( $service, 'keyword_research_status' ) ) );

        $parallel = $service->keyword_research(
            array(
                'seed'  => 'divorce',
                'limit' => 1,
            )
        );
        $this->assertInstanceOf( AbilityOutcome::class, $parallel );
        $this->assertTrue( $parallel->output()['already_running'] );
        $following = $this->jobs->find( $parallel->job_id() );
        $this->assertSame( '1:cloud-1', $following['ref'] );
        $this->assertSame( 3, $following['user_id'] );

        $record             = KeywordResearchStore::get( 3 );
        $record['status']   = 'completed';
        $record['keywords'] = array( array( 'term' => 'a' ), array( 'term' => 'b' ), array( 'term' => 'c' ) );
        KeywordResearchStore::save( 3, $record );
        $status = $this->resolve( $outcome, array( $service, 'keyword_research_status' ) );
        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( array( array( 'term' => 'a' ), array( 'term' => 'b' ) ), $status['result']['keywords'] );
        $this->assertSame( 'divorce', $status['result']['seed'] );
        $this->assertSame( array( array( 'term' => 'a' ) ), $service->keyword_research_status( $following )['result']['keywords'], 'The refused run follows the first run.' );

        $service->keyword_research( array( 'seed' => 'divorce' ) );
        $this->assertSame( 'cancelled', $this->resolve( $outcome, array( $service, 'keyword_research_status' ) )['status'] );
    }

    /**
     * A content brief while the user's previous brief still waits for its result sends nothing and answers already_running with a job that follows it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_parallel_content_brief_follows_the_pending_one(): void {
        $this->api->shouldReceive( 'content_brief' )->once()->andReturnUsing(
            static function (): JobReceipt {
                PendingJobs::add( 'cloud-1', array( 'type' => 'content_brief' ) );
                return new JobReceipt( 'cloud-1', 'queued', null );
            }
        );
        $service = $this->research();

        $first    = $service->content_brief( array( 'keyword' => 'divorce' ) );
        $parallel = $service->content_brief( array( 'keyword' => 'custody' ) );

        $this->assertTrue( $parallel->output()['already_running'] );
        $following = $this->jobs->find( $parallel->job_id() );
        $this->assertSame( 'cloud-1', $following['ref'] );
        $this->assertSame( array( 'status' => 'running' ), $service->content_brief_status( $following ) );
        $this->assertSame( array( 'status' => 'running' ), $this->resolve( $first, array( $service, 'content_brief_status' ) ), 'The first brief is not replaced.' );
    }

    /**
     * A start while another request holds the user's start lock of the tool through the whole wait sends nothing and answers job_running without a job.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_while_another_request_starts_sends_nothing(): void {
        $this->api->shouldNotReceive( 'keyword_research' );
        $this->api->shouldNotReceive( 'content_brief' );
        $service = $this->research();
        $this->assertNotNull( OptionLock::acquire( UserResearchService::START_LOCK_PREFIX . UserResearchService::KEYWORD_RESEARCH . '_3', 60 ) );
        $this->assertNotNull( OptionLock::acquire( UserResearchService::START_LOCK_PREFIX . UserResearchService::CONTENT_BRIEF . '_3', 60 ) );

        foreach ( array( $service->keyword_research( array( 'seed' => 'divorce' ) ), $service->content_brief( array( 'keyword' => 'divorce' ) ) ) as $refused ) {
            $this->assertInstanceOf( WP_Error::class, $refused );
            $this->assertSame( 'job_running', $refused->get_error_code() );
            $this->assertSame( array( 'status' => 409 ), $refused->get_error_data() );
        }
        $this->assertSame( 20, $this->waits['pauses'], 'Each start waits ten seconds for the other request.' );
        $this->assertSame( 20, $this->waits['flushes'], 'Each new call reads past the cache of this request.' );
        $this->assertCount( 2, $GLOBALS['wpdb']->rows, 'The other requests keep their locks.' );
        $this->assertSame( '', KeywordResearchStore::get( 3 )['job_id'] );
    }

    /**
     * A start while another request is starting a run waits for it, then follows the run it recorded without sending or charging another.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_start_follows_the_run_another_request_was_starting(): void {
        $this->api->shouldNotReceive( 'keyword_research' );
        $name  = UserResearchService::START_LOCK_PREFIX . UserResearchService::KEYWORD_RESEARCH . '_3';
        $token = OptionLock::acquire( $name, 60 );
        $this->assertNotNull( $token );
        $this->pause = static function () use ( $name, $token ): void {
            // The other request records its run and releases the lock during the first wait.
            PendingJobs::add( 'cloud-other', array( 'type' => 'keyword_research' ) );
            $record           = KeywordResearchStore::get( 3 );
            $record['status'] = 'pending';
            $record['job_id'] = 'cloud-other';
            KeywordResearchStore::save( 3, $record );
            OptionLock::release( $name, $token );
        };

        $outcome = $this->research()->keyword_research( array( 'seed' => 'divorce' ) );

        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertTrue( $outcome->output()['already_running'] );
        $this->assertSame( '50:cloud-other', $this->jobs->find( $outcome->job_id() )['ref'] );
        $this->assertSame( 1, $this->waits['pauses'] );
        $this->assertSame( 1, $this->waits['flushes'] );
        $this->assertCount( 0, $GLOBALS['wpdb']->rows, 'No lock is left behind.' );
    }

    /**
     * The start lock is released whether Statute Cloud took the run, refused it or the request threw, and the other tool's lock is separate.
     *
     * Each start drops the user's cached meta once it holds the lock, so it reads a run another request recorded meanwhile.
     *
     * @return void
     */
    public function test_start_lock_is_released(): void {
        $this->api->shouldReceive( 'keyword_research' )->once()->andReturn( new JobReceipt( 'cloud-1', 'queued', null ) );
        $this->api->shouldReceive( 'content_brief' )->twice()->andReturn(
            new WP_Error( 'cloud_error', 'Refused.', array( 'status' => 500 ) ),
            new JobReceipt( 'cloud-2', 'queued', null )
        );
        $dropped = array();
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $key, $group ) use ( &$dropped ): bool {
                $dropped[] = array( $key, $group );
                return true;
            }
        );
        $service = $this->research();

        $this->assertInstanceOf( AbilityOutcome::class, $service->keyword_research( array( 'seed' => 'divorce' ) ) );
        $this->assertCount( 0, $GLOBALS['wpdb']->rows );
        $this->assertInstanceOf( WP_Error::class, $service->content_brief( array( 'keyword' => 'divorce' ) ) );
        $this->assertCount( 0, $GLOBALS['wpdb']->rows );
        $this->assertInstanceOf( AbilityOutcome::class, $service->content_brief( array( 'keyword' => 'divorce' ) ), 'A pending keyword run does not block a brief.' );
        $this->assertCount( 0, $GLOBALS['wpdb']->rows );

        KeywordResearchStore::save( 3, array( 'status' => 'failed' ) );
        $throwing = Mockery::mock( ApiClient::class );
        $throwing->shouldReceive( 'keyword_research' )->once()->andThrow( new RuntimeException( 'Network down.' ) );
        $service = new UserResearchService( new KeywordResearchService( $throwing ), new ContentBriefService( $throwing ), $this->failure(), $this->jobs, $this->starter() );
        try {
            $service->keyword_research( array( 'seed' => 'divorce' ) );
            $this->fail( 'The request should throw.' );
        } catch ( RuntimeException $e ) {
            $this->assertCount( 0, $GLOBALS['wpdb']->rows );
        }
        $this->assertSame( array_fill( 0, 4, array( 3, 'user_meta' ) ), $dropped );
    }

    /**
     * A content brief job reports a failed brief as failed with its message; a cloud refusal is the ability error.
     *
     * @return void
     */
    public function test_content_brief_job(): void {
        $this->api->shouldReceive( 'content_brief' )->once()->with( 'divorce', 'GB', 'en', 3 )->andReturnUsing(
            static function (): JobReceipt {
                PendingJobs::add( 'cloud-1', array( 'type' => 'content_brief' ) );
                return new JobReceipt( 'cloud-1', 'queued', null );
            }
        );
        $service = $this->research();

        $outcome           = $service->content_brief(
            array(
                'keyword' => 'divorce',
                'country' => 'gb',
            )
        );
        $record            = ContentBriefStore::get( 3 );
        $record['status']  = 'failed';
        $record['message'] = 'No search results.';
        ContentBriefStore::save( 3, $record );

        $this->assertSame(
            array(
                'status' => 'failed',
                'result' => array( 'message' => 'No search results.' ),
            ),
            $this->resolve( $outcome, array( $service, 'content_brief_status' ) )
        );

        $refusing = Mockery::mock( ApiClient::class );
        $refusing->shouldReceive( 'content_brief' )->andReturn(
            new WP_Error(
                'api_error',
                'Upgrade.',
                array(
                    'status'        => 426,
                    'code'          => 'plan_upgrade_required',
                    'required_plan' => 'starter',
                )
            )
        );
        $error = ( new UserResearchService( new KeywordResearchService( $refusing ), new ContentBriefService( $refusing ), $this->failure(), $this->jobs, $this->starter() ) )->content_brief( array( 'keyword' => 'divorce' ) );
        $this->assertSame( 'plan_required', $error->get_error_code() );
        $this->assertSame( 'starter', $error->get_error_data()['plan'] );
    }

    /**
     * A FAQ job is logged against the post, runs, then completes with the pairs, which stay out of the post.
     *
     * @return void
     */
    public function test_faq_job(): void {
        $this->api->shouldReceive( 'faq' )->once()->andReturnUsing( array( $this, 'queue_faq' ) );
        $service = $this->posts();

        $outcome = $service->faq( array( 'post_id' => 5 ) );
        $this->assertSame( array( 5 ), $outcome->object_ids() );
        $this->assertSame( array( 'status' => 'running' ), $this->resolve( $outcome, array( $service, 'faq_status' ) ) );

        $pairs = array(
            array(
                'question' => 'Q?',
                'answer'   => 'A.',
            ),
        );
        FaqStatus::set( 5, FaqStatus::COMPLETED, $pairs );
        $status = $this->resolve( $outcome, array( $service, 'faq_status' ) );
        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( $pairs, $status['result']['faqs'] );
    }

    /**
     * An agent call while another request for the same post's FAQ is being sent waits, then follows the job it sent and is not charged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_overlapping_faq_request_is_not_charged(): void {
        $this->api->shouldNotReceive( 'faq' );
        $other = new PostJobClaims( FaqJobHandler::TYPE );
        $other->hold( 5 );
        $this->pause = function () use ( $other ): void {
            // The drawer's request sends its job and releases the post during the first wait.
            $this->queue_faq(
                array(
                    'post_id' => 5,
                    'content' => 'Text',
                )
            );
            $other->release();
        };

        $outcome = $this->posts()->faq( array( 'post_id' => 5 ) );

        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertTrue( $outcome->output()['already_running'] );
        $this->assertSame( '5:cloud-faq', $this->jobs->find( $outcome->job_id() )['ref'] );
        $this->assertSame( 1, $this->waits['pauses'] );
    }

    /**
     * A FAQ call that waited for another request reports already_running from the post's meta read under the lock, not from what this request cached before.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_faq_followed_after_the_wait_reads_already_running_under_the_lock(): void {
        $this->api->shouldNotReceive( 'faq' );
        $cached = array();
        Functions\when( 'wp_cache_supports' )->justReturn( false );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) use ( &$cached ) {
                if ( ! array_key_exists( (int) $post_id, $cached ) ) {
                    // This request keeps the post's meta it read first, as the object cache would.
                    $cached[ (int) $post_id ] = $this->post_meta[ (int) $post_id ] ?? array();
                }
                return $cached[ (int) $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $key, $group = '' ) use ( &$cached ): bool {
                if ( 'post_meta' === $group ) {
                    unset( $cached[ (int) $key ] );
                }
                return true;
            }
        );
        // Read the post's meta before the other request sends, as a call made earlier in this request would.
        $this->assertNull( LatestPostJob::in_flight( 5, FaqJobHandler::TYPE ) );
        $other = new PostJobClaims( FaqJobHandler::TYPE );
        $other->hold( 5 );
        $this->pause = function () use ( $other ): void {
            $this->queue_faq(
                array(
                    'post_id' => 5,
                    'content' => 'Text',
                )
            );
            $other->release();
        };

        $outcome = $this->posts()->faq( array( 'post_id' => 5 ) );

        $this->assertTrue( $outcome->output()['already_running'] );
        $this->assertSame( '5:cloud-faq', $this->jobs->find( $outcome->job_id() )['ref'] );
        $this->assertSame( 0, $this->waits['flushes'] );
    }

    /**
     * An agent call while another request holds the post's FAQ lock through the whole wait sends nothing and answers job_running.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_faq_request_still_being_sent_after_the_wait_answers_job_running(): void {
        $this->api->shouldNotReceive( 'faq' );
        $other = new PostJobClaims( FaqJobHandler::TYPE );
        $other->hold( 5 );

        $error = $this->posts()->faq( array( 'post_id' => 5 ) );

        $this->assertInstanceOf( WP_Error::class, $error );
        $this->assertSame( JobStart::STARTING, $error->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $error->get_error_data() );
        $this->assertSame( 10, $this->waits['pauses'] );
    }

    /**
     * An agent call for the same FAQ request as a running drawer run follows that job and is not charged again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_faq_request_running_from_the_drawer_is_reused(): void {
        $this->api->shouldReceive( 'faq' )->once()->andReturnUsing( array( $this, 'queue_faq' ) );
        $service = $this->posts();

        $drawer = $service->faq( array( 'post_id' => 5 ) );
        $agent  = $service->faq( array( 'post_id' => 5 ) );

        $this->assertFalse( $drawer->output()['already_running'] );
        $this->assertTrue( $agent->output()['already_running'] );
        $this->assertSame( $this->jobs->find( $drawer->job_id() )['ref'], $this->jobs->find( $agent->job_id() )['ref'] );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows, 'No lock is left behind.' );
    }

    /**
     * A FAQ job whose post got a newer FAQ job reads cancelled.
     *
     * @return void
     */
    public function test_replaced_faq_job_is_cancelled(): void {
        $this->api->shouldReceive( 'faq' )->once()->andReturnUsing( array( $this, 'queue_faq' ) );
        $service = $this->posts();
        $outcome = $service->faq( array( 'post_id' => 5 ) );

        LatestPostJob::remember( 5, FaqJobHandler::TYPE, 'cloud-other', 'other' );

        $this->assertSame( 'cancelled', $this->resolve( $outcome, array( $service, 'faq_status' ) )['status'] );
    }

    /**
     * The result or failure of a FAQ job replaced after the post changed never reads as the newer job's.
     *
     * @return void
     */
    public function test_replaced_faq_job_result_is_not_the_newer_jobs(): void {
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_specialchars_decode' )->returnArg();
        $sent = 0;
        $this->api->shouldReceive( 'faq' )->twice()->andReturnUsing(
            static function ( array $body ) use ( &$sent ): JobReceipt {
                $job_id = 'cloud-' . ( ++$sent );
                PendingJobs::add(
                    $job_id,
                    array(
                        'post_id' => $body['post_id'],
                        'type'    => FaqJobHandler::TYPE,
                    )
                );
                LatestPostJob::remember( (int) $body['post_id'], FaqJobHandler::TYPE, $job_id, FaqRequestBuilder::hash( $body ) );
                return new JobReceipt( $job_id, 'queued', null );
            }
        );
        $content = 'Old text';
        $builder = Mockery::mock( FaqRequestBuilder::class );
        $builder->shouldReceive( 'build' )->andReturnUsing(
            static function ( WP_Post $post ) use ( &$content ): array {
                return array(
                    'post_id' => $post->ID,
                    'content' => $content,
                );
            }
        );
        $service = new PostAiService( new FaqService( $this->api, $builder ), new InternalLinksService( $this->api, new SitePostsProvider() ), $this->failure(), $this->jobs, $this->starter() );

        $first   = $service->faq( array( 'post_id' => 5 ) );
        $content = 'Edited text';
        $second  = $service->faq( array( 'post_id' => 5 ) );
        $pair    = static function ( string $question ): array {
            return array(
                'faqs' => array(
                    array(
                        'question' => $question,
                        'answer'   => 'A.',
                    ),
                ),
            );
        };

        $deliver_old = function () use ( $pair ): void {
            $this->assertTrue( FaqJobHandler::handle( 'cloud-1', 5, $pair( 'Old?' ) ), 'A replaced job still counts as handled.' );
            FaqJobHandler::failed(
                'cloud-1',
                PendingJobs::get( 'cloud-1' ),
                array( 'error' => array( 'message' => 'Old job failed' ) )
            );
        };

        $deliver_old();
        $this->assertSame( array( 'status' => 'running' ), $this->resolve( $second, array( $service, 'faq_status' ) ) );
        $this->assertSame( FaqStatus::QUEUED, FaqStatus::get( 5 )['status'], 'The drawer keeps waiting for the newer job.' );
        $this->assertSame( 'cancelled', $this->resolve( $first, array( $service, 'faq_status' ) )['status'] );

        $this->assertTrue( FaqJobHandler::handle( 'cloud-2', 5, $pair( 'New?' ) ) );
        $status = $this->resolve( $second, array( $service, 'faq_status' ) );
        $this->assertSame( 'complete', $status['status'] );
        $this->assertSame( 'New?', $status['result']['faqs'][0]['question'] );

        // The replaced job answering after the newer one does not take its pairs back.
        $deliver_old();
        $this->assertSame( $status, $this->resolve( $second, array( $service, 'faq_status' ) ) );
    }

    /**
     * Mocked FAQ submission: remembers the job as the API client does.
     *
     * @param array<string, mixed> $body Request body.
     *
     * @return JobReceipt Receipt.
     */
    public function queue_faq( array $body ): JobReceipt {
        PendingJobs::add(
            'cloud-faq',
            array(
                'post_id' => $body['post_id'],
                'type'    => FaqJobHandler::TYPE,
            )
        );
        LatestPostJob::remember( (int) $body['post_id'], FaqJobHandler::TYPE, 'cloud-faq', FaqRequestBuilder::hash( $body ) );

        return new JobReceipt( 'cloud-faq', 'queued', null );
    }

    /**
     * An internal links job runs while its request is pending and fails once the job is gone with no result.
     *
     * @return void
     */
    public function test_internal_links_status(): void {
        $service = $this->posts();
        $job     = array( 'ref' => '5:abc' );
        PendingJobs::add(
            'cloud-links',
            array(
                'post_id' => 5,
                'type'    => InternalLinksHandler::TYPE,
            )
        );
        LatestPostJob::remember( 5, InternalLinksHandler::TYPE, 'cloud-links', 'abc' );

        $this->assertSame( array( 'status' => 'running' ), $service->internal_links_status( $job ) );

        PendingJobs::delete( 'cloud-links' );
        $status = $service->internal_links_status( $job );
        $this->assertSame( 'failed', $status['status'] );
        $this->assertNotSame( '', $status['result']['message'] );
    }

    /**
     * An internal links job without a result whose post got a newer request reads cancelled, not failed.
     *
     * @return void
     */
    public function test_replaced_internal_links_job_is_cancelled(): void {
        $service = $this->posts();
        LatestPostJob::remember( 5, InternalLinksHandler::TYPE, 'cloud-newer', 'newer' );

        $status = $service->internal_links_status( array( 'ref' => '5:abc' ) );

        $this->assertSame( 'cancelled', $status['status'] );
        $this->assertNotSame( '', $status['result']['message'] );
    }

    /**
     * Link suggestions follow a request for the same content still running, also once another request sending it is done, and a new request does not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_internal_links_follow_a_running_request(): void {
        $post               = new WP_Post();
        $post->ID           = 5;
        $post->post_title   = 'Family law';
        $post->post_content = '<p>We offer divorce mediation.</p>';
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) {
                return isset( $args['meta_key'] ) ? array() : array(
                    (object) array(
                        'ID'         => 7,
                        'post_title' => 'Divorce mediation guide',
                    ),
                );
            }
        );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/?p=7' );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'delete_post_meta' )->justReturn( true );
        $this->api->shouldReceive( 'suggest_internal_links' )->once()->andReturnUsing(
            static function (): JobReceipt {
                PendingJobs::add(
                    'cloud-links',
                    array(
                        'post_id' => 5,
                        'type'    => InternalLinksHandler::TYPE,
                    )
                );
                return new JobReceipt( 'cloud-links', 'queued', null );
            }
        );
        $service = $this->posts();

        $first = $service->internal_links( array( 'post_id' => 5 ) );
        $this->assertFalse( $first->output()['already_running'], 'Nothing was running for the post.' );

        $again = $service->internal_links( array( 'post_id' => 5 ) );
        $this->assertTrue( $again->output()['already_running'] );
        $this->assertSame( $this->jobs->find( $first->job_id() )['ref'], $this->jobs->find( $again->job_id() )['ref'] );

        $other = new PostJobClaims( InternalLinksHandler::TYPE );
        $other->hold( 5 );
        $this->pause = static function () use ( $other ): void {
            $other->release();
        };
        $waited      = $service->internal_links( array( 'post_id' => 5 ) );
        $this->assertTrue( $waited->output()['already_running'] );
        $this->assertSame( 1, $this->waits['pauses'], 'The call waited for the request another one was sending.' );
    }

    /**
     * The cloud audit follows a running audit, starts one otherwise, and answers any other refusal as the ability error.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_audit_start(): void {
        $audit = Mockery::mock( SiteCloudAudit::class );
        $run   = Mockery::mock( CloudAuditRun::class );
        $run->shouldReceive( 'get' )->andReturn( array( 'job_id' => 'cloud-1' ) );
        $audit->shouldReceive( 'start' )->times( 4 )->andReturn(
            new WP_Error( SiteCloudAudit::RUNNING, 'Running.', array( 'status' => 409 ) ),
            new WP_Error( SiteCloudAudit::RUNNING, 'Running.', array( 'status' => 409 ) ),
            new WP_Error( SiteCloudAudit::RUNNING, 'Running.', array( 'status' => 409 ) ),
            array( 'status' => 'pending' )
        );
        $audit->shouldReceive( 'state' )->times( 3 )->andReturn( array( 'status' => 'pending' ), array( 'status' => 'completed' ), array( 'status' => 'pending' ) );
        $service = new CloudAuditJobs( $audit, $run, $this->failure(), $this->jobs, $this->starter() );

        $following = $service->start();
        $this->assertTrue( $following->output()['already_running'] );
        $this->assertSame( 'cloud-1', $this->jobs->find( $following->job_id() )['ref'] );
        $this->assertSame( 0, $this->waits['pauses'] );

        $sending = $service->start();
        $this->assertTrue( $sending->output()['already_running'], 'Another request was still sending one, so the call waited, then followed it.' );
        $this->assertSame( 1, $this->waits['pauses'] );

        $started = $service->start();
        $this->assertFalse( $started->output()['already_running'] );
        $refusing = Mockery::mock( SiteCloudAudit::class );
        $refusing->shouldReceive( 'start' )->andReturn( new WP_Error( 'authority_data_unavailable', 'Not now.', array( 'status' => 503 ) ) );
        $error = ( new CloudAuditJobs( $refusing, $run, $this->failure(), $this->jobs, $this->starter() ) )->start();
        $this->assertSame( 'authority_data_unavailable', $error->get_error_code() );
    }

    /**
     * A cloud audit start that waited for another request reads the run that request recorded, not the run this request cached, so the audit is sent once.
     *
     * The object cache here cannot drop its in-memory copy between two calls,
     * so only the start lock clearing the run option keeps the second call
     * from sending and charging a second audit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_audit_waiting_for_another_request_is_sent_once(): void {
        $cached = array();
        Functions\when( 'wp_cache_supports' )->justReturn( false );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'current_time' )->justReturn( '2026-12-05 10:00:00' );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) use ( &$cached ) {
                if ( CloudAuditRun::OPTION_KEY !== $name ) {
                    return $this->options[ $name ] ?? $fallback;
                }
                if ( ! array_key_exists( $name, $cached ) ) {
                    // This request keeps the first value it read, as the object cache would.
                    $cached[ $name ] = $this->options[ $name ] ?? null;
                }
                return $cached[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $key, $group = '' ) use ( &$cached ): bool {
                if ( 'options' === $group && ( CloudAuditRun::OPTION_KEY === $key || 'notoptions' === $key ) ) {
                    unset( $cached[ CloudAuditRun::OPTION_KEY ] );
                }
                return true;
            }
        );
        $this->api->shouldReceive( 'cloud_audit' )->once()->andReturnUsing(
            static function (): JobReceipt {
                PendingJobs::add( 'cloud-other', array( 'type' => 'cloud_audit' ) );
                return new JobReceipt( 'cloud-other', 'queued', null );
            }
        );
        $token = OptionLock::acquire( SiteCloudAudit::START_LOCK, 60 );
        $this->assertNotNull( $token );
        $this->pause = function () use ( $token ): void {
            // The other request sends its audit: it holds the lock, records the run and releases it.
            OptionLock::release( SiteCloudAudit::START_LOCK, $token );
            $this->assertIsArray( ( new SiteCloudAudit( $this->api, new CloudAuditRun() ) )->start() );
        };
        $audit       = new SiteCloudAudit( $this->api, new CloudAuditRun() );

        $outcome = ( new CloudAuditJobs( $audit, new CloudAuditRun(), $this->failure(), $this->jobs, $this->starter() ) )->start();

        $this->assertInstanceOf( AbilityOutcome::class, $outcome );
        $this->assertTrue( $outcome->output()['already_running'] );
        $this->assertSame( 'cloud-other', $this->jobs->find( $outcome->job_id() )['ref'] );
        $this->assertSame( 0, $this->waits['flushes'], 'The object cache could not drop its in-memory copy.' );
    }

    /**
     * A cloud audit job completes with the audit, and is cancelled once a newer run replaced it.
     *
     * @return void
     */
    public function test_cloud_audit_status(): void {
        $audit = Mockery::mock( SiteCloudAudit::class );
        $run   = Mockery::mock( CloudAuditRun::class );
        $run->shouldReceive( 'get' )->andReturn( array( 'job_id' => 'cloud-1' ), array( 'job_id' => 'cloud-2' ) );
        $audit->shouldReceive( 'state' )->andReturn(
            array(
                'status'  => 'completed',
                'message' => '',
                'audit'   => array( 'summary' => array( 'authority' => 40 ) ),
            )
        );
        $service = new CloudAuditJobs( $audit, $run, $this->failure(), $this->jobs, $this->starter() );

        $this->assertSame(
            array(
                'status' => 'complete',
                'result' => array( 'audit' => array( 'summary' => array( 'authority' => 40 ) ) ),
            ),
            $service->status( array( 'ref' => 'cloud-1' ) )
        );
        $this->assertSame( 'cancelled', $service->status( array( 'ref' => 'cloud-1' ) )['status'] );
    }
}
