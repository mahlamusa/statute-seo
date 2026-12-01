<?php
/**
 * Tests for MetaBatchClient and BulkMetaSelector.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use ArrayObject;
use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\BulkMeta\BulkMetaRequestBuilder;
use StatuteSeo\BulkMeta\BulkMetaSelector;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\MetaBatchClient;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Tests\Cloud\VoicePreferencesFixture;
use StatuteSeo\Writing\VoiceProfiles;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use stdClass;
use WP_Error;
use WP_Post;

/**
 * Covers submitting a generate-meta batch and selecting the posts and fields it covers.
 *
 * @covers \StatuteSeo\Cloud\MetaBatchClient
 * @covers \StatuteSeo\BulkMeta\BulkMetaSelector
 * @covers \StatuteSeo\BulkMeta\BulkMetaService
 * @covers \StatuteSeo\BulkMeta\BulkMetaRequestBuilder
 */
class MetaBatchClientTest extends TestCase {

    use StubsPendingJobs;
    use VoicePreferencesFixture;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Options table stand-in holding the queue locks.
     *
     * @var FakeClaimDb
     */
    private FakeClaimDb $db;

    /**
     * Set up Brain Monkey and stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        $this->stub_pending_jobs();
        $this->meta      = array();
        $this->db        = new FakeClaimDb();
        $GLOBALS['wpdb'] = $this->db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the queue lock.

        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return new WP_Post(
                    (object) array(
                        'ID'        => $id,
                        'post_type' => 5 === $id ? 'attachment' : 'post',
                    )
                );
            }
        );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) {
                $labels = array(
                    'post'             => array( 'Post', 'Posts' ),
                    'licensio_article' => array( 'Article', 'Articles' ),
                );

                return isset( $labels[ $type ] )
                    ? (object) array(
                        'labels' => (object) array(
                            'singular_name' => $labels[ $type ][0],
                            'name'          => $labels[ $type ][1],
                        ),
                    )
                    : null;
            }
        );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id ) {
                return 99 !== $id;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $id ][ $key ] );
                return true;
            }
        );
    }

    /**
     * Tear down Brain Monkey and Mockery.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Posts the cloud failed to queue are left out; the rest become pending jobs.
     *
     * @return void
     */
    public function test_records_a_pending_job_per_queued_post(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'post_batch_job' )
            ->once()
            ->with( 'generate-meta/batch', Mockery::type( 'array' ) )
            ->andReturn(
                array(
                    'batch_id' => 'b-1',
                    'status'   => 'queued',
                    'jobs'     => array(
                        array(
                            'post_id' => 3,
                            'job_id'  => 'j-3',
                            'cached'  => true,
                            'failed'  => false,
                        ),
                        array(
                            'post_id' => 4,
                            'job_id'  => 'j-4',
                            'cached'  => false,
                            'failed'  => true,
                        ),
                    ),
                )
            );

        $receipt = ( new MetaBatchClient( $api ) )->submit(
            array(
                array(
                    'post_id'      => 3,
                    'content_hash' => 'h-3',
                ),
                array(
                    'post_id'      => 4,
                    'content_hash' => 'h-4',
                ),
            ),
            array(
                3 => array( 'title' ),
                4 => array( 'description' ),
            ),
            7
        );

        $this->assertInstanceOf( BatchReceipt::class, $receipt );
        $this->assertSame( array( 3 => 'j-3' ), $receipt->jobs );
        $this->assertSame( array( 'j-3' ), array_keys( $this->pending_jobs ) );
        $this->assertSame( 'bulk_meta', $this->pending_jobs['j-3']['type'] );
        $this->assertSame( 'b-1', $this->pending_jobs['j-3']['batch_id'] );
        $this->assertSame( 7, $this->pending_jobs['j-3']['user_id'] );
        $this->assertSame( array( 'title' ), $this->pending_jobs['j-3']['fields'] );
        $this->assertSame(
            array(
                'job_id' => 'j-3',
                'hash'   => 'h-3',
            ),
            LatestPostJob::in_flight( 3, 'bulk_meta' )
        );
        $this->assertNull( LatestPostJob::get( 4, 'bulk_meta' ), 'A post the cloud failed to queue is not remembered.' );
    }

    /**
     * The voice preferences go once at the top level of the batch, not inside each post.
     *
     * @return void
     */
    public function test_sends_the_preferences_once_for_the_batch(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return VoiceProfiles::OPTION === $name ? self::saved_voice_profiles() : $fallback;
            }
        );
        $posts = array(
            array(
                'post_id'      => 3,
                'content_hash' => 'h-3',
                'context'      => array( 'content' => 'Text' ),
            ),
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'post_batch_job' )
            ->once()
            ->with(
                'generate-meta/batch',
                array(
                    'posts'       => $posts,
                    'preferences' => self::sent_voice_preferences(),
                )
            )
            ->andReturn( $this->batch_response( 'b-1', array( 3 ) ) );

        $receipt = ( new MetaBatchClient( $api ) )->submit( $posts, array( 3 => array( 'title' ) ), 7 );

        $this->assertSame( array( 3 => 'j-3' ), $receipt->jobs );
    }

    /**
     * A Statute Cloud without the endpoint reads as not available yet.
     *
     * @return void
     */
    public function test_missing_endpoint_is_reported_as_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'post_batch_job' )->andReturn( new WP_Error( 'api_error', 'Not found', array( 'status' => 404 ) ) );

        $result = ( new MetaBatchClient( $api ) )->submit(
            array(
                array(
                    'post_id'      => 3,
                    'content_hash' => 'h-3',
                ),
            ),
            array(),
            7
        );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( array(), $this->pending_jobs );
    }

    /**
     * Empty fields are always picked; set ones only when failing mode finds a
     * failing check. Posts the user may not edit and post types without SEO are skipped.
     *
     * @return void
     */
    public function test_selects_empty_and_failing_fields(): void {
        $audit      = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture outside WordPress.
            array(
                'criteria' => array(
                    'basic_seo' => array(
                        array(
                            'id'     => 'seo_title_length',
                            'status' => 'pass',
                        ),
                        array(
                            'id'     => 'meta_description_length',
                            'status' => 'fail',
                        ),
                    ),
                ),
            )
        );
        $this->meta = array(
            1  => array(
                '_statute_seo_title'      => 'Set title',
                '_statute_seo_audit_data' => $audit,
            ),
            2  => array(
                '_statute_seo_title'            => 'Set title',
                '_statute_seo_meta_description' => 'Too short.',
                '_statute_seo_audit_data'       => $audit,
            ),
            5  => array(),
            99 => array(),
        );

        $selector = new BulkMetaSelector();

        $this->assertSame(
            array( 1 => array( 'description' ) ),
            $selector->select( array( 1, 2, 5, 99 ), array( 'title', 'description' ), 'empty' )
        );
        $this->assertSame(
            array(
                1 => array( 'description' ),
                2 => array( 'description' ),
            ),
            $selector->select( array( 1, 2, 5, 99 ), array( 'title', 'description' ), 'failing' )
        );
    }

    /**
     * In failing mode 200 posts with filled-in fields and no stored audit are
     * not audited inline: no HTTP request, no database query, none selected,
     * all reported as not audited and a background audit queued for each.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failing_mode_never_audits_inline(): void {
        $post_ids = range( 1000, 1199 );
        foreach ( $post_ids as $post_id ) {
            $this->meta[ $post_id ] = array(
                '_statute_seo_title'            => 'Set title',
                '_statute_seo_meta_description' => 'Set description.',
            );
        }
        $queued = $this->capture_audit_jobs();
        foreach ( array( 'wp_remote_get', 'wp_remote_head', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_head' ) as $http ) {
            Functions\expect( $http )->never();
        }
        $GLOBALS['wpdb'] = Mockery::mock( 'wpdb' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Any database query fails the test.
        $selector        = new BulkMetaSelector();

        $this->assertSame( array(), $selector->select( $post_ids, array( 'title', 'description' ), 'failing' ) );
        $this->assertSame( $post_ids, $selector->not_audited() );
        $this->assertCount( 200, $queued->jobs );
        $this->assertSame( array( 'statute_seo_run_audit_post', array( 1000 ) ), $queued->jobs[0] );
    }

    /**
     * A post with no stored audit still gets its empty fields, and is reported
     * as not audited only once, for its filled-in field.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unaudited_post_still_gets_its_empty_fields(): void {
        $this->meta[1] = array( '_statute_seo_title' => 'Set title' );
        $queued        = $this->capture_audit_jobs();
        $selector      = new BulkMetaSelector();

        $this->assertSame(
            array( 1 => array( 'description' ) ),
            $selector->select( array( 1 ), array( 'title', 'description' ), 'failing' )
        );
        $this->assertSame( array( 1 ), $selector->not_audited() );
        $this->assertCount( 1, $queued->jobs );

        $this->assertSame( array( 1 => array( 'description' ) ), $selector->select( array( 1 ), array( 'title', 'description' ), 'empty' ) );
        $this->assertSame( array(), $selector->not_audited(), 'Empty mode never needs the audit.' );
    }

    /**
     * While Statute Cloud is marked unreachable nothing is sent, and the message names no wait time.
     *
     * The flag can last only seconds after a failed token refresh, so the
     * message must not promise a duration.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unreachable_cloud_sends_nothing_and_names_no_wait_time(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( true );
        $api->shouldNotReceive( 'post_batch_job' );

        $result = ( new BulkMetaService( $api ) )->queue( array( 1 ), 7, array( 'title' ), 'empty' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( ApiClient::unreachable_error()->get_error_message(), $result->get_error_message() );
        $this->assertStringNotContainsString( 'min', $result->get_error_message() );
    }

    /**
     * Queueing only posts without a stored audit sends nothing and says an audit is on its way.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queue_of_unaudited_posts_explains_the_wait(): void {
        $this->stub_queueable_posts();
        $this->meta[1] = array(
            '_statute_seo_title'            => 'Set title',
            '_statute_seo_meta_description' => 'Set description.',
        );
        $this->capture_audit_jobs();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'post_batch_job' );

        $service = new BulkMetaService( $api );
        $run     = $service->queue_with_outcomes( array( 1 ), 7, array( 'title', 'description' ), 'failing' );
        $result  = $run['result'];

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_valid_posts', $result->get_error_code() );
        $this->assertStringContainsString( 'the selected Post has no SEO audit yet', $result->get_error_message() );
        $this->assertSame( array( 1 => 'not_audited' ), $run['outcomes'], 'A run with nothing to send still names each post.' );
    }

    /**
     * A queued run reports the posts without a stored audit apart from the skipped ones.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queue_counts_unaudited_posts(): void {
        $this->stub_queueable_posts();
        $this->meta[2] = array(
            '_statute_seo_title'            => 'Set title',
            '_statute_seo_meta_description' => 'Set description.',
        );
        $this->capture_audit_jobs();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )->once()->andReturn( $this->batch_response( 'b-1', array( 1 ) ) );

        $service = new BulkMetaService( $api );
        $run     = $service->queue_with_outcomes( array( 1, 2, 99 ), 7, array( 'title', 'description' ), 'failing' );
        $result  = $run['result'];

        $this->assertSame( 1, $result['queued'] );
        $this->assertSame( 1, $result['not_audited'] );
        $this->assertSame( 1, $result['skipped'], 'Only the post the user may not edit is skipped.' );
        $this->assertSame( array( 'receipt', 'queued', 'skipped', 'in_progress', 'not_audited' ), array_keys( $result ), 'The Posts list and REST answer keep their counts only.' );
        $this->assertSame(
            array(
                1  => 'queued',
                2  => 'not_audited',
                99 => 'not_editable',
            ),
            $run['outcomes']
        );
    }

    /**
     * The outcomes name each post once: running, nothing to fill, queued or not editable.
     *
     * @return void
     */
    public function test_queue_outcomes_name_each_post(): void {
        $this->stub_queueable_posts();
        PendingJobs::add(
            'j-1',
            array(
                'post_id' => 1,
                'type'    => 'bulk_meta',
            )
        );
        LatestPostJob::remember( 1, 'bulk_meta', 'j-1', 'h-1' );
        $this->meta[2] = array(
            '_statute_seo_title'            => 'Set title',
            '_statute_seo_meta_description' => 'Set description.',
        );
        $api           = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )->once()->andReturn( $this->batch_response( 'b-1', array( 3 ) ) );

        $service = new BulkMetaService( $api );
        $run     = $service->queue_with_outcomes( array( 1, 2, 3, 99 ), 7, array( 'title', 'description' ), 'empty' );
        $result  = $run['result'];

        $this->assertSame( 1, $result['in_progress'] );
        $this->assertSame( 2, $result['skipped'] );
        $this->assertSame(
            array(
                1  => 'in_progress',
                2  => 'nothing_to_fix',
                3  => 'queued',
                99 => 'not_editable',
            ),
            $run['outcomes']
        );
    }

    /**
     * A post whose bulk meta job still runs is skipped; once its pending job
     * is gone, as after a webhook or a bulk cancel, it is selected again.
     *
     * @return void
     */
    public function test_skips_posts_with_a_running_job(): void {
        PendingJobs::add(
            'j-1',
            array(
                'post_id' => 1,
                'type'    => 'bulk_meta',
            )
        );
        LatestPostJob::remember( 1, 'bulk_meta', 'j-1', 'h-1' );
        $selector = new BulkMetaSelector();

        $this->assertSame(
            array( 2 => array( 'title', 'description' ) ),
            $selector->select( array( 1, 2 ), array( 'title', 'description' ), 'empty' )
        );

        PendingJobs::delete( 'j-1' );

        $this->assertSame(
            array(
                1 => array( 'title', 'description' ),
                2 => array( 'title', 'description' ),
            ),
            $selector->select( array( 1, 2 ), array( 'title', 'description' ), 'empty' )
        );
    }

    /**
     * A field whose suggestions wait for review is not selected, in either
     * mode; the post's other fields still are.
     *
     * @return void
     */
    public function test_skips_fields_awaiting_review(): void {
        $this->meta[1]['_statute_seo_meta_suggestion'] = $this->suggestion( array( 'title' ) );
        $selector                                      = new BulkMetaSelector();

        $this->assertSame(
            array( 1 => array( 'description' ) ),
            $selector->select( array( 1 ), array( 'title', 'description' ), 'empty' )
        );
        $this->assertSame(
            array( 1 => array( 'description' ) ),
            $selector->select( array( 1 ), array( 'title', 'description' ), 'failing' )
        );
        $this->assertSame( array(), $selector->select( array( 1 ), array( 'title' ), 'empty' ) );
    }

    /**
     * With the first 50 of 60 posts awaiting review, the next run selects the other 10.
     *
     * @return void
     */
    public function test_next_run_reaches_posts_beyond_those_awaiting_review(): void {
        $post_ids = range( 100, 159 );
        foreach ( array_slice( $post_ids, 0, 50 ) as $post_id ) {
            $this->meta[ $post_id ]['_statute_seo_meta_suggestion'] = $this->suggestion( array( 'title', 'description' ) );
        }

        $selected = ( new BulkMetaSelector() )->select( $post_ids, array( 'title', 'description' ), 'empty' );

        $this->assertSame( range( 150, 159 ), array_keys( $selected ) );
    }

    /**
     * The AI page batches page through a post type: each batch starts after the last post the one before examined.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_select_page_continues_after_the_last_examined_post(): void {
        $queries  = $this->stub_post_type_posts( range( 1000, 1259 ) );
        $selector = new BulkMetaSelector();

        $first = $selector->select_page( 'post', 0, array( 'title' ), 'empty' );
        $this->assertSame( range( 1000, 1049 ), array_keys( $first['selected'] ) );
        $this->assertSame( 50, $first['next_offset'] );
        $this->assertSame( 0, $queries[0]['offset'] );
        $this->assertSame( BulkMetaSelector::SCAN_LIMIT + 1, $queries[0]['posts_per_page'] );

        $second = $selector->select_page( 'post', $first['next_offset'], array( 'title' ), 'empty' );
        $this->assertSame( range( 1050, 1099 ), array_keys( $second['selected'] ) );
        $this->assertSame( 100, $second['next_offset'] );
    }

    /**
     * A batch with nothing to send still leads on to older posts, and the last batch has no next one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_select_page_reaches_older_posts_and_ends(): void {
        $post_ids = range( 1000, 1259 );
        foreach ( array_slice( $post_ids, 0, 210 ) as $post_id ) {
            $this->meta[ $post_id ]['_statute_seo_meta_suggestion'] = $this->suggestion( array( 'title' ) );
        }
        $this->stub_post_type_posts( $post_ids );
        $selector = new BulkMetaSelector();

        $first = $selector->select_page( 'post', 0, array( 'title' ), 'empty' );
        $this->assertSame( array(), $first['selected'] );
        $this->assertSame( BulkMetaSelector::SCAN_LIMIT, $first['next_offset'] );

        $last = $selector->select_page( 'post', $first['next_offset'], array( 'title' ), 'empty' );
        $this->assertSame( range( 1210, 1259 ), array_keys( $last['selected'] ) );
        $this->assertNull( $last['next_offset'] );
    }

    /**
     * Queueing the same posts again before any webhook sends nothing, charges nothing and says why.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_second_queue_of_the_same_posts_submits_nothing(): void {
        $this->stub_queueable_posts();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )
            ->once()
            ->andReturn( $this->batch_response( 'b-1', array( 1, 2 ) ) );
        $service = new BulkMetaService( $api );

        $first  = $service->queue( array( 1, 2 ), 7, array( 'title', 'description' ), 'empty' );
        $second = $service->queue( array( 1, 2 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 2, $first['queued'] );
        $this->assertSame( 0, $first['in_progress'] );
        $this->assertSame( array( 'receipt', 'queued', 'skipped', 'in_progress', 'not_audited' ), array_keys( $first ), 'The REST answer keeps its counts only.' );
        $this->assertInstanceOf( WP_Error::class, $second );
        $this->assertSame( 'no_valid_posts', $second->get_error_code() );
        $this->assertStringContainsString( 'the selected Posts already have titles and descriptions being written', $second->get_error_message() );
    }

    /**
     * The messages name the selected posts by their post type label, and Posts when the selection mixes post types.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_messages_name_the_selected_post_type(): void {
        $this->stub_queueable_posts();
        $types = array(
            1 => 'licensio_article',
            2 => 'licensio_article',
            3 => 'page',
        );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) use ( $types ) {
                return new WP_Post(
                    (object) array(
                        'ID'           => $id,
                        'post_type'    => $types[ $id ],
                        'post_title'   => 'Post ' . $id,
                        'post_content' => 'Some text for post ' . $id . '.',
                    )
                );
            }
        );
        $fields     = array(
            '_statute_seo_title'            => 'Set title',
            '_statute_seo_meta_description' => 'Set description.',
        );
        $this->meta = array(
            1 => $fields,
            2 => $fields,
            3 => $fields,
        );
        $api        = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'post_batch_job' );
        $service = new BulkMetaService( $api );

        $articles = $service->queue( array( 1, 2 ), 7, array( 'title', 'description' ), 'empty' );
        $mixed    = $service->queue( array( 1, 3 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 'Nothing to generate: the selected Articles already have the chosen fields, have no text to work from, or are password protected.', $articles->get_error_message() );
        $this->assertStringContainsString( 'the selected Posts already have the chosen fields', $mixed->get_error_message() );
    }

    /**
     * An article the user cannot edit gets the same message as a missing ID, so the message tells neither its type nor that it exists.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_messages_do_not_name_the_type_of_an_uneditable_post(): void {
        $this->stub_queueable_posts();
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return 99 === $id ? new WP_Post(
                    (object) array(
                        'ID'           => 99,
                        'post_type'    => 'licensio_article',
                        'post_title'   => 'Private article',
                        'post_content' => 'Some text.',
                    )
                ) : null;
            }
        );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'post_batch_job' );
        $service = new BulkMetaService( $api );

        $uneditable = $service->queue( array( 99 ), 7, array( 'title', 'description' ), 'empty' );
        $missing    = $service->queue( array( 98 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 'no_valid_posts', $uneditable->get_error_code() );
        $this->assertSame( $missing->get_error_message(), $uneditable->get_error_message() );
        $this->assertStringContainsString( 'the selected Post already has the chosen fields', $uneditable->get_error_message() );
    }

    /**
     * A post the user cannot edit is not counted as in progress while its job runs, so it reads as a missing ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_running_post_the_user_cannot_edit_is_not_in_progress(): void {
        $this->stub_queueable_posts();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )->once()->andReturn( $this->batch_response( 'b-1', array( 1 ) ) );
        $service = new BulkMetaService( $api );
        $service->queue( array( 1 ), 7, array( 'title', 'description' ), 'empty' );
        Functions\when( 'current_user_can' )->justReturn( false );

        $running = $service->queue( array( 1 ), 8, array( 'title', 'description' ), 'empty' );
        $missing = $service->queue( array( 98 ), 8, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 'no_valid_posts', $running->get_error_code() );
        $this->assertSame( $missing->get_error_message(), $running->get_error_message() );
    }

    /**
     * A post whose titles and descriptions job still runs is counted as in progress, not as skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_running_post_counts_as_in_progress(): void {
        $this->stub_queueable_posts();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )
            ->twice()
            ->andReturn( $this->batch_response( 'b-1', array( 1 ) ), $this->batch_response( 'b-2', array( 2 ) ) );
        $service = new BulkMetaService( $api );

        $service->queue( array( 1 ), 7, array( 'title', 'description' ), 'empty' );
        $second = $service->queue( array( 1, 2, 99 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 1, $second['queued'] );
        $this->assertSame( 1, $second['in_progress'] );
        $this->assertSame( 1, $second['skipped'], 'Only the post the user may not edit is skipped.' );
    }

    /**
     * A double click: a second queue of the same selection arriving while the
     * first still waits on Statute Cloud is refused, so one batch is charged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_concurrent_queue_of_the_same_selection_is_refused(): void {
        $this->stub_queueable_posts();
        $api     = Mockery::mock( ApiClient::class );
        $service = new BulkMetaService( $api );
        $second  = null;
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $calls = 0;
        $api->shouldReceive( 'post_batch_job' )
            ->andReturnUsing(
                function () use ( $service, &$second, &$calls ) {
                    ++$calls;
                    if ( 1 === $calls ) {
                        // The second click lands while the first request waits on Statute Cloud.
                        $second = $service->queue( array( 2, 1, 1 ), 7, array( 'description', 'title' ), 'empty' );
                    }
                    return $this->batch_response( 'b-' . $calls, array( 1, 2 ) );
                }
            );

        $first = $service->queue( array( 1, 2 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 2, $first['queued'] );
        $this->assertSame( 1, $calls, 'Only one batch is submitted and charged.' );
        $this->assertInstanceOf( WP_Error::class, $second );
        $this->assertSame( 'bulk_meta_busy', $second->get_error_code() );
        $this->assertSame( 'These Posts are already being queued. Wait a moment, then check the progress or the review list.', $second->get_error_message() );
        $this->assertSame( 409, $second->get_error_data()['status'] );
        $this->assertSame( array(), $this->db->rows, 'The lock is released once the batch is recorded.' );
    }

    /**
     * Another user, or another selection, is not held up by a queue in progress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lock_is_per_user_and_selection(): void {
        $this->stub_queueable_posts();
        $api     = Mockery::mock( ApiClient::class );
        $service = new BulkMetaService( $api );
        $others  = array();
        $calls   = 0;
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )
            ->times( 3 )
            ->andReturnUsing(
                function () use ( $service, &$others, &$calls ) {
                    ++$calls;
                    if ( 1 === $calls ) {
                        $others[] = $service->queue( array( 3 ), 7, array( 'title' ), 'empty' );
                        $others[] = $service->queue( array( 4 ), 8, array( 'title' ), 'empty' );
                        return $this->batch_response( 'b-1', array( 1 ) );
                    }
                    return $this->batch_response( 'b-' . $calls, array( 2 === $calls ? 3 : 4 ) );
                }
            );

        $service->queue( array( 1 ), 7, array( 'title' ), 'empty' );

        $this->assertSame( 1, $others[0]['queued'] );
        $this->assertSame( 1, $others[1]['queued'] );
    }

    /**
     * Two runs whose selections overlap, or by two users, never send the same post twice.
     *
     * The second run, started while the first waits on Statute Cloud, reports
     * the shared post as in progress and sends only the post the first did not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_overlapping_selections_send_a_shared_post_once(): void {
        $this->stub_queueable_posts();
        $api     = Mockery::mock( ApiClient::class );
        $service = new BulkMetaService( $api );
        $sent    = array();
        $second  = null;
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )
            ->twice()
            ->andReturnUsing(
                function ( $endpoint, $body ) use ( $service, &$sent, &$second ) {
                    $ids    = array_column( $body['posts'], 'post_id' );
                    $sent[] = $ids;
                    if ( 1 === count( $sent ) ) {
                        $second = $service->queue_with_outcomes( array( 2, 3 ), 8, array( 'title', 'description' ), 'empty' );
                    }
                    return $this->batch_response( 'b-' . count( $sent ), $ids );
                }
            );

        $first = $service->queue( array( 1, 2 ), 7, array( 'title', 'description' ), 'empty' );

        $this->assertSame( 2, $first['queued'] );
        $this->assertSame( array( array( 1, 2 ), array( 3 ) ), $sent, 'The shared post is sent and charged once.' );
        $this->assertSame(
            array(
                2 => 'in_progress',
                3 => 'queued',
            ),
            $second['outcomes']
        );
        $this->assertSame( 1, $second['result']['in_progress'] );
        $this->assertSame( 0, $second['result']['skipped'] );
        $this->assertSame( array(), $this->db->rows, 'Every claim is released.' );
    }

    /**
     * A failed submission releases the lock, so the user can try again at once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_failed_queue_releases_the_lock(): void {
        $this->stub_queueable_posts();
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'post_batch_job' )->once()->andReturn( new WP_Error( 'http_500', 'Down', array( 'status' => 500 ) ) );

        $result = ( new BulkMetaService( $api ) )->queue( array( 1 ), 7, array( 'title' ), 'empty' );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Focus keywords are sent the way Statute Cloud accepts them: each cut to
     * 120 characters, without empty or duplicate entries.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_caps_focus_keywords(): void {
        $this->stub_queueable_posts();
        Functions\when( 'get_option' )->justReturn( array() );
        $this->meta[1]['_statute_seo_focus_keywords'] = array( str_repeat( 'k', 200 ), '', 'short', 'short' );

        $entry = ( new BulkMetaRequestBuilder() )->build( get_post( 1 ) );

        $this->assertSame( array( str_repeat( 'k', 120 ), 'short' ), $entry['context']['focus_keywords'] );
    }

    /**
     * A password protected post is skipped: its text is never sent for a
     * generated title or description, in a bulk run or on publish.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_request_skips_a_password_protected_post(): void {
        $this->stub_queueable_posts();
        Functions\when( 'get_option' )->justReturn( array() );
        $post                = get_post( 1 );
        $post->post_password = 'secret';

        $this->assertNull( ( new BulkMetaRequestBuilder() )->build( $post ) );
    }

    /**
     * Stub posts with text, and what queueing a batch needs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_queueable_posts(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return new WP_Post(
                    (object) array(
                        'ID'           => $id,
                        'post_type'    => 'post',
                        'post_title'   => 'Post ' . $id,
                        'post_content' => 'Some text for post ' . $id . '.',
                    )
                );
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
    }

    /**
     * Record the background jobs queued through Action Scheduler.
     *
     * @since 1.0.0
     *
     * @return object Holder whose jobs property lists each queued hook and its args.
     */
    private function capture_audit_jobs(): object {
        $queued       = new stdClass();
        $queued->jobs = array();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( $queued ) {
                $queued->jobs[] = array( $hook, $args );
                return 1;
            }
        );
        return $queued;
    }

    /**
     * A generate-meta batch response queueing the given posts.
     *
     * @since 1.0.0
     *
     * @param string $batch_id Batch ID.
     * @param int[]  $post_ids Queued post IDs.
     *
     * @return array<string, mixed> Response body.
     */
    private function batch_response( string $batch_id, array $post_ids ): array {
        return array(
            'batch_id' => $batch_id,
            'jobs'     => array_map(
                static function ( $post_id ) {
                    return array(
                        'post_id' => $post_id,
                        'job_id'  => 'j-' . $post_id,
                    );
                },
                $post_ids
            ),
        );
    }

    /**
     * Serve a post type's posts, newest first, through get_posts().
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs, newest first.
     *
     * @return ArrayObject<int, array<string, mixed>> The get_posts() arguments of each call.
     */
    private function stub_post_type_posts( array $post_ids ): ArrayObject {
        $queries = new ArrayObject();
        Functions\when( 'get_posts' )->alias(
            static function ( $args ) use ( $post_ids, $queries ) {
                $queries[] = $args;
                return array_slice( $post_ids, $args['offset'], $args['posts_per_page'] );
            }
        );
        return $queries;
    }

    /**
     * Stored suggestions meta for the given fields.
     *
     * @param string[] $fields Field keys with a pending suggestion.
     *
     * @return array<string, mixed> Meta value.
     */
    private function suggestion( array $fields ): array {
        $entries = array();
        foreach ( $fields as $field ) {
            $entries[ $field ] = array(
                'current' => '',
                'options' => array( 'Suggested ' . $field ),
            );
        }
        return array(
            'created_at' => 1,
            'fields'     => $entries,
        );
    }
}
