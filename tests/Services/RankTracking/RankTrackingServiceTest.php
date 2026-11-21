<?php
/**
 * Tests for RankTrackingService.
 *
 * @package StatuteSeo\Tests\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\RankTracking;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Services\RankTracking\RankTrackingService;
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use WP_Error;
use WP_Post;

/**
 * Covers adding, removing and reading tracked keywords.
 *
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingService
 * @covers \StatuteSeo\Services\RankTracking\RankTrackingStore
 */
class RankTrackingServiceTest extends TestCase {

    /**
     * Options keyed by name.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey and in-memory options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();

        Functions\when( '__' )->returnArg();
        // Close enough to WordPress: strip tags, collapse whitespace and trim.
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $text ) {
                return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stub of sanitize_text_field(), no WordPress loaded.
            }
        );
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'get_the_title' )->alias(
            static function ( $post_id ) {
                return 'Post ' . $post_id;
            }
        );
        // Every post is published and readable unless a test says otherwise.
        Functions\when( 'get_post' )->alias(
            static function ( $post_id ) {
                $post              = new WP_Post();
                $post->ID          = (int) $post_id;
                $post->post_status = 'publish';
                return $post;
            }
        );
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_option' )->alias(
            function ( $name ) {
                unset( $this->options[ $name ] );
                return true;
            }
        );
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
     * A service with a mocked client.
     *
     * @param RankingsClient $client Client.
     *
     * @return RankTrackingService Service.
     */
    private function service( RankingsClient $client ): RankTrackingService {
        return new RankTrackingService( $client, 'https://example.test/' );
    }

    /**
     * A positions answer of the client.
     *
     * @param array<string, mixed>      $keywords Positions keyed by keyword.
     * @param array<string, mixed>|null $tracking Rank tracking status.
     *
     * @return array{keywords: array<string, mixed>, tracking: array<string, mixed>|null} Answer.
     */
    private function answer( array $keywords, ?array $tracking = null ): array {
        return array(
            'keywords' => $keywords,
            'tracking' => $tracking,
        );
    }

    /**
     * Keywords are split on commas, normalised and deduped before tracking.
     *
     * @return void
     */
    public function test_add_normalises_and_stores(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->once()->with( array( 'red shoes', 'boots' ), 'https://example.test/', 2840, 'en' )->andReturn( array( 'tracked' => 2 ) );

        $added = $this->service( $client )->add( array( ' Red Shoes , boots', 'BOOTS' ), 7 );

        $this->assertSame( array( 'red shoes', 'boots' ), $added );
        $stored = RankTrackingStore::all();
        $this->assertSame( array( 'red shoes', 'boots' ), array_keys( $stored ) );
        $this->assertSame( 7, $stored['boots']['post_id'] );
    }

    /**
     * Markup is stripped from keywords before they are tracked or stored.
     *
     * @return void
     */
    public function test_add_strips_markup(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->once()->with( array( 'red shoes' ), 'https://example.test/', 2840, 'en' )->andReturn( array( 'tracked' => 1 ) );

        $this->service( $client )->add( array( '<b>Red</b>   <em>Shoes</em>' ), 0 );

        $this->assertSame( array( 'red shoes' ), array_keys( RankTrackingStore::all() ) );
    }

    /**
     * Empty and over-long keywords are refused without calling the cloud.
     *
     * @return void
     */
    public function test_add_rejects_invalid_keywords(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldNotReceive( 'track' );

        $this->assertSame( 'invalid_keywords', $this->service( $client )->add( array( ' , ' ), 0 )->get_error_code() );
        $this->assertSame( 'invalid_keywords', $this->service( $client )->add( array( str_repeat( 'a', 256 ) ), 0 )->get_error_code() );
    }

    /**
     * Going over the plan limit becomes keyword_limit_reached with the limit and active count.
     *
     * @return void
     */
    public function test_limit_answer_becomes_keyword_limit_reached(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->andReturn(
            new WP_Error(
                'api_error',
                'Over the limit.',
                array(
                    'status'         => 429,
                    'code'           => 'keyword_limit_reached',
                    'plan'           => 'starter',
                    'limit'          => 50,
                    'current_active' => 48,
                )
            )
        );

        $error = $this->service( $client )->add( array( 'shoes' ), 0 );

        $this->assertSame( 'keyword_limit_reached', $error->get_error_code() );
        $this->assertSame( 429, $error->get_error_data()['status'] );
        $this->assertStringContainsString( 'up to 50 keywords', $error->get_error_message() );
        $this->assertSame( 50, $error->get_error_data()['limit'] );
        $this->assertSame( 48, $error->get_error_data()['current_active'] );
        $this->assertSame( array(), RankTrackingStore::all() );
    }

    /**
     * A plan without rank tracking gets a neutral message, as the dialog it opens words the plan action.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_zero_limit_answer_says_the_plan_does_not_include_rank_tracking(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->andReturn(
            new WP_Error(
                'api_error',
                'Over the limit.',
                array(
                    'status' => 429,
                    'code'   => 'keyword_limit_reached',
                    'plan'   => 'payg',
                    'limit'  => 0,
                )
            )
        );

        $error = $this->service( $client )->add( array( 'shoes' ), 0 );

        $this->assertSame( 'keyword_limit_reached', $error->get_error_code() );
        $this->assertSame( 'Your Statute Cloud plan does not include rank tracking.', $error->get_error_message() );
    }

    /**
     * A plan gate passes through for the cloud error mapper.
     *
     * @return void
     */
    public function test_plan_gate_passes_through(): void {
        $gate   = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->andReturn( $gate );

        $this->assertSame( $gate, $this->service( $client )->add( array( 'shoes' ), 0 ) );
    }

    /**
     * No tracked keywords means no cloud call.
     *
     * @return void
     */
    public function test_overview_without_keywords_skips_the_cloud(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldNotReceive( 'positions' );

        $overview = $this->service( $client )->overview( 30 );

        $this->assertSame( 0, $overview['count'] );
        $this->assertFalse( $overview['data_available'] );
        $this->assertNull( $overview['cloud_error'] );
        $this->assertNull( $overview['tracking'] );
    }

    /**
     * Positions, change and history are attached to each keyword.
     *
     * @return void
     */
    public function test_overview_attaches_positions(): void {
        RankTrackingStore::add( array( 'shoes', 'boots' ), 3, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->once()->with( array( 'shoes', 'boots' ), Mockery::type( 'string' ) )->andReturn(
            $this->answer(
                array(
                    'shoes' => array(
                        'current_position'  => 4,
                        'previous_position' => 6,
                        'delta'             => 2,
                        'url'               => 'https://example.test/shoes/',
                        'history'           => array(
                            array(
                                'date'     => '2026-11-09',
                                'position' => 6,
                            ),
                            array(
                                'date'     => '2026-11-10',
                                'position' => 4,
                            ),
                        ),
                    ),
                    'boots' => array(
                        'current_position' => null,
                        'history'          => array(),
                    ),
                )
            )
        );

        $overview = $this->service( $client )->overview( 30 );

        $this->assertTrue( $overview['data_available'] );
        $this->assertSame( 4, $overview['keywords'][0]['current_position'] );
        $this->assertSame( 2, $overview['keywords'][0]['delta'] );
        $this->assertSame( 'Post 3', $overview['keywords'][0]['post_title'] );
        $this->assertCount( 2, $overview['keywords'][0]['history'] );
        $this->assertNull( $overview['keywords'][1]['current_position'] );
    }

    /**
     * A numeric keyword, which PHP stores as an integer key, still matches its positions.
     *
     * @return void
     */
    public function test_numeric_keyword_matches_positions(): void {
        RankTrackingStore::add( array( '404' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->once()->with( array( '404' ), Mockery::type( 'string' ) )->andReturn(
            $this->answer( json_decode( '{"404":{"current_position":8,"history":[]}}', true ) )
        );

        $overview = $this->service( $client )->overview( 30 );

        $this->assertSame( '404', $overview['keywords'][0]['keyword'] );
        $this->assertSame( 8, $overview['keywords'][0]['current_position'] );
    }

    /**
     * Keywords without any position yet report no rank data.
     *
     * @return void
     */
    public function test_overview_without_positions_reports_no_data(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->andReturn(
            $this->answer(
                array(
                    'shoes' => array(
                        'current_position' => null,
                        'history'          => array(),
                    ),
                )
            )
        );

        $overview = $this->service( $client )->overview( 30 );

        $this->assertFalse( $overview['data_available'] );
        $this->assertSame( 1, $overview['count'] );
        $this->assertNull( $overview['tracking'] );
    }

    /**
     * The rank tracking status from the cloud reaches the overview.
     *
     * @return void
     */
    public function test_overview_passes_the_tracking_status_through(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $tracking = array(
            'status'         => 'paused',
            'reason'         => 'credits_exhausted',
            'price'          => array(
                'credits'      => 1,
                'per_keywords' => 10,
            ),
            'daily_cost'     => 1,
            'credit_balance' => 0,
        );
        $client   = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->andReturn( $this->answer( array(), $tracking ) );

        $this->assertSame( $tracking, $this->service( $client )->overview( 30 )['tracking'] );
    }

    /**
     * A cloud failure keeps the keywords and reports the mapped error.
     *
     * @return void
     */
    public function test_overview_keeps_keywords_when_the_cloud_fails(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->andReturn(
            new WP_Error(
                'upgrade_required',
                'Upgrade',
                array(
                    'status' => 426,
                    'code'   => 'plan_upgrade_required',
                )
            )
        );

        $overview = $this->service( $client )->overview( 30 );

        $this->assertSame( 'shoes', $overview['keywords'][0]['keyword'] );
        $this->assertSame( 'plan_required', $overview['cloud_error']['code'] );
        $this->assertArrayNotHasKey( 'status', $overview['cloud_error'] );
        $this->assertNull( $overview['tracking'] );
    }

    /**
     * A post's keywords are those added for it and its tracked focus keywords;
     * the count stays the keywords tracked on the whole site.
     *
     * @return void
     */
    public function test_for_post_scopes_keywords(): void {
        RankTrackingStore::add( array( 'shoes' ), 5, 2840, 'en' );
        RankTrackingStore::add( array( 'boots' ), 0, 2840, 'en' );
        RankTrackingStore::add( array( 'hats' ), 9, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->once()->with( array( 'shoes', 'boots' ), Mockery::type( 'string' ) )->andReturn( $this->answer( array() ) );

        $overview = $this->service( $client )->for_post( 5, array( 'Boots', 'Sandals' ), 30 );

        $this->assertSame( array( 'shoes', 'boots' ), array_column( $overview['keywords'], 'keyword' ) );
        $this->assertSame( array( 'sandals' ), $overview['untracked_focus_keywords'] );
        $this->assertSame( 3, $overview['count'] );
    }

    /**
     * A row names its post only when the user may read it, so another user's
     * draft is neither named nor identified, and offers removal only when
     * the user may remove the keyword.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rows_hide_posts_the_user_may_not_read(): void {
        RankTrackingStore::add( array( 'shoes' ), 5, 2840, 'en' );
        RankTrackingStore::add( array( 'boots' ), 6, 2840, 'en' );
        RankTrackingStore::add( array( 'socks' ), 0, 2840, 'en' );
        Functions\when( 'get_post' )->alias(
            static function ( $post_id ) {
                $post              = new WP_Post();
                $post->ID          = (int) $post_id;
                $post->post_status = 5 === (int) $post_id ? 'publish' : 'draft';
                return $post;
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( string $cap ): bool {
                return 'read_post' === $cap;
            }
        );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'positions' )->once()->andReturn( $this->answer( array() ) );

        $rows = $this->service( $client )->overview( 30 )['keywords'];

        $this->assertSame( array( 5, 0, 0 ), array_column( $rows, 'post_id' ) );
        $this->assertSame( array( 'Post 5', '', '' ), array_column( $rows, 'post_title' ) );
        $this->assertSame( array( false, false, true ), array_column( $rows, 'can_remove' ) );
    }

    /**
     * Removing untracks on the cloud, then drops the keyword locally.
     *
     * @return void
     */
    public function test_remove_untracks_and_forgets(): void {
        RankTrackingStore::add( array( 'shoes', 'boots' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'shoes' ), 'https://example.test/', 2840, 'en' )->andReturn( array( 'untracked' => 1 ) );

        $this->assertTrue( $this->service( $client )->remove( ' Shoes ' ) );
        $this->assertSame( array( 'boots' ), array_keys( RankTrackingStore::all() ) );
    }

    /**
     * A failed untrack keeps the keyword.
     *
     * @return void
     */
    public function test_failed_remove_keeps_the_keyword(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->andReturn( new WP_Error( 'cloud_unreachable', 'Down' ) );

        $this->assertInstanceOf( WP_Error::class, $this->service( $client )->remove( 'shoes' ) );
        $this->assertSame( array( 'shoes' ), array_keys( RankTrackingStore::all() ) );
    }

    /**
     * Untracking everything sends every keyword, numeric ones as strings,
     * then forgets the keywords.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_all_untracks_every_keyword_and_clears_the_store(): void {
        RankTrackingStore::add( array( 'red shoes', '404' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'red shoes', '404' ), 'https://example.test/', 2840, 'en' )->andReturn( array( 'untracked' => 2 ) );

        $this->service( $client )->untrack_all();

        $this->assertArrayNotHasKey( RankTrackingStore::OPTION, $this->options );
    }

    /**
     * More keywords than Statute Cloud accepts in one request go in several requests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_all_splits_long_lists(): void {
        $keywords = array();
        for ( $i = 0; $i < RankTrackingService::MAX_KEYWORDS_PER_ADD + 1; $i++ ) {
            $keywords[] = 'keyword ' . $i;
        }
        RankTrackingStore::add( $keywords, 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->with( array_slice( $keywords, 0, RankTrackingService::MAX_KEYWORDS_PER_ADD ), 'https://example.test/', 2840, 'en' )->andReturn( array() );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'keyword 1000' ), 'https://example.test/', 2840, 'en' )->andReturn( array() );

        $this->service( $client )->untrack_all();

        $this->assertArrayNotHasKey( RankTrackingStore::OPTION, $this->options );
    }

    /**
     * A failed untrack is logged and keeps the local keywords.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_all_failure_keeps_the_store(): void {
        Functions\when( 'current_time' )->justReturn( '2026-01-01 00:00:00' );
        RankTrackingStore::add( array( 'red shoes' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->andReturn( new WP_Error( 'cloud_unreachable', 'Down' ) );

        $this->service( $client )->untrack_all();

        $this->assertArrayHasKey( 'red shoes', RankTrackingStore::all() );
        $this->assertSame( 'rank_tracking_untrack_all', $this->options['statute_seo_logs'][0]['action'] );
        $this->assertSame( 'error', $this->options['statute_seo_logs'][0]['status'] );
    }

    /**
     * With no tracked keywords nothing is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_all_without_keywords_sends_nothing(): void {
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldNotReceive( 'untrack' );

        $this->service( $client )->untrack_all();

        $this->assertSame( array(), RankTrackingStore::all() );
    }

    /**
     * New keywords are tracked for the saved country and language, which their rows report.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_add_sends_and_stores_the_saved_locale(): void {
        $this->options['statute_seo_rank_tracking_locale'] = array(
            'country'  => 'GB',
            'language' => 'de',
        );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->once()->with( array( 'shoes' ), 'https://example.test/', 2826, 'de' )->andReturn( array( 'tracked' => 1 ) );
        $client->shouldReceive( 'positions' )->andReturn( $this->answer( array() ) );

        $service = $this->service( $client );
        $service->add( array( 'shoes' ), 0 );

        $this->assertSame( 2826, RankTrackingStore::all()['shoes']['location_code'] );
        $row = $service->overview( 30 )['keywords'][0];
        $this->assertSame( 'GB', $row['country'] );
        $this->assertSame( 'de', $row['language'] );
    }

    /**
     * Keywords already tracked are not sent again, so they keep their country and language.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_add_sends_only_keywords_not_tracked_yet(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $this->options['statute_seo_rank_tracking_locale'] = array(
            'country'  => 'GB',
            'language' => 'en',
        );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'track' )->once()->with( array( 'boots' ), 'https://example.test/', 2826, 'en' )->andReturn( array( 'tracked' => 1 ) );

        $this->assertSame( array( 'shoes', 'boots' ), $this->service( $client )->add( array( 'shoes, boots' ), 0 ) );
        $this->assertSame( 2840, RankTrackingStore::all()['shoes']['location_code'] );
        $this->assertSame( 2826, RankTrackingStore::all()['boots']['location_code'] );

        $client->shouldNotReceive( 'track' );
        $this->assertSame( array( 'shoes' ), $this->service( $client )->add( array( 'shoes' ), 0 ) );
    }

    /**
     * Removing sends the country and language the keyword was tracked for, not the current setting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_remove_sends_the_keyword_locale(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2276, 'de' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'shoes' ), 'https://example.test/', 2276, 'de' )->andReturn( array( 'untracked' => 1 ) );

        $this->assertTrue( $this->service( $client )->remove( 'shoes' ) );
    }

    /**
     * Untracking everything sends one list per country and language.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_untrack_all_groups_by_locale(): void {
        RankTrackingStore::add( array( 'shoes', 'boots' ), 0, 2840, 'en' );
        RankTrackingStore::add( array( 'schuhe' ), 0, 2276, 'de' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'shoes', 'boots' ), 'https://example.test/', 2840, 'en' )->andReturn( array() );
        $client->shouldReceive( 'untrack' )->once()->with( array( 'schuhe' ), 'https://example.test/', 2276, 'de' )->andReturn( array() );

        $this->service( $client )->untrack_all();

        $this->assertArrayNotHasKey( RankTrackingStore::OPTION, $this->options );
    }
}
