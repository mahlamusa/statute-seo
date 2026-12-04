<?php
/**
 * Tests for TrackedKeywordsSync.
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
use StatuteSeo\Services\RankTracking\RankTrackingStore;
use StatuteSeo\Services\RankTracking\TrackedKeywordsSync;
use WP_Error;

/**
 * Covers replacing the local tracked keywords with the ones Statute Cloud tracks.
 *
 * @covers \StatuteSeo\Services\RankTracking\TrackedKeywordsSync
 */
class TrackedKeywordsSyncTest extends TestCase {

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
        Functions\when( 'sanitize_text_field' )->alias( 'trim' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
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
     * Keywords Statute Cloud no longer tracks leave; ones it tracks join; shared ones keep their post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_list_replaces_the_local_list(): void {
        $this->store_old( array( 'shoes', 'gone' ), 7 );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'tracked' )->once()->andReturn(
            array(
                array(
                    'keyword'       => 'shoes',
                    'location_code' => 2826,
                    'language_code' => 'en',
                    'tracked_since' => '2026-11-01T00:00:00Z',
                ),
                array(
                    'keyword'       => 'Boots',
                    'location_code' => 2276,
                    'language_code' => 'DE',
                    'tracked_since' => '2026-11-02T00:00:00Z',
                ),
                array(
                    'keyword'       => 'boots',
                    'location_code' => 2840,
                    'language_code' => 'en',
                ),
            )
        );

        $this->assertTrue( ( new TrackedKeywordsSync( $client ) )->run() );

        $entries = RankTrackingStore::all();
        $this->assertSame( array( 'shoes', 'boots' ), array_keys( $entries ) );
        $this->assertSame( 7, $entries['shoes']['post_id'] );
        $this->assertSame( 2826, $entries['shoes']['location_code'] );
        $this->assertSame( 0, $entries['boots']['post_id'] );
        $this->assertSame( strtotime( '2026-11-02T00:00:00Z' ), $entries['boots']['added_at'] );
        $this->assertSame( 2276, $entries['boots']['location_code'] );
        $this->assertSame( 'de', $entries['boots']['language_code'] );
    }

    /**
     * An empty cloud list empties the local list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_empty_cloud_list_clears_the_local_list(): void {
        $this->store_old( array( 'shoes' ), 0 );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'tracked' )->once()->andReturn( array() );

        ( new TrackedKeywordsSync( $client ) )->run();

        $this->assertSame( array(), RankTrackingStore::all() );
    }

    /**
     * When Statute Cloud cannot be read, the local list is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cloud_failure_keeps_the_local_list(): void {
        RankTrackingStore::add( array( 'shoes' ), 0, 2840, 'en' );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'tracked' )->once()->andReturn( new WP_Error( 'not_available', 'Not yet.' ) );

        $this->assertFalse( ( new TrackedKeywordsSync( $client ) )->run() );
        $this->assertSame( array( 'shoes' ), array_keys( RankTrackingStore::all() ) );
    }

    /**
     * A keyword added while Statute Cloud is read is kept; an older local-only keyword still leaves.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keyword_added_during_the_sync_is_kept(): void {
        $this->store_old( array( 'gone' ), 0 );
        $client = Mockery::mock( RankingsClient::class );
        $client->shouldReceive( 'tracked' )->once()->andReturnUsing(
            static function (): array {
                // A concurrent add lands after Statute Cloud answered without it.
                RankTrackingStore::add( array( 'boots' ), 9, 2840, 'en' );

                return array();
            }
        );

        $this->assertTrue( ( new TrackedKeywordsSync( $client ) )->run() );

        $entries = RankTrackingStore::all();
        $this->assertSame( array( 'boots' ), array_keys( $entries ) );
        $this->assertSame( 9, $entries['boots']['post_id'] );
    }

    /**
     * Store keywords added a day before the sync runs.
     *
     * @since 1.0.0
     *
     * @param string[] $keywords Normalised keywords.
     * @param int      $post_id  Post they were added for.
     *
     * @return void
     */
    private function store_old( array $keywords, int $post_id ): void {
        $entries = array();
        foreach ( $keywords as $keyword ) {
            $entries[ $keyword ] = array(
                'post_id'       => $post_id,
                'added_at'      => time() - DAY_IN_SECONDS,
                'location_code' => 2840,
                'language_code' => 'en',
            );
        }
        RankTrackingStore::replace( $entries );
    }
}
