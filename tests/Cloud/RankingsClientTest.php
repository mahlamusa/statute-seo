<?php
/**
 * Tests for RankingsClient.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\RankingsClient;
use WP_Error;

/**
 * Covers the rank tracking requests and the not deployed answer.
 *
 * @covers \StatuteSeo\Cloud\RankingsClient
 */
class RankingsClientTest extends TestCase {

    /**
     * Set up Brain\Monkey.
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
     * Tracking posts the site and keywords.
     *
     * @return void
     */
    public function test_track_posts_site_and_keywords(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->once()->with(
            'POST',
            'track',
            array(
                'site_url' => 'https://example.test/',
                'keywords' => array( 'shoes', 'boots' ),
            )
        )->andReturn(
            array(
                'tracked' => 2,
                'skipped' => 0,
            )
        );

        $result = ( new RankingsClient( $api ) )->track( array( 'shoes', 'boots' ), 'https://example.test/' );

        $this->assertSame( 2, $result['tracked'] );
    }

    /**
     * Untracking sends a DELETE with the keywords.
     *
     * @return void
     */
    public function test_untrack_sends_delete(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->once()->with(
            'DELETE',
            'track',
            array(
                'site_url' => 'https://example.test/',
                'keywords' => array( 'shoes' ),
            )
        )->andReturn( array( 'untracked' => 1 ) );

        $this->assertSame( array( 'untracked' => 1 ), ( new RankingsClient( $api ) )->untrack( array( 'shoes' ), 'https://example.test/' ) );
    }

    /**
     * Positions of a long keyword list come from several requests, merged.
     *
     * @return void
     */
    public function test_positions_split_long_lists(): void {
        $keywords = array();
        for ( $i = 0; $i < 60; $i++ ) {
            $keywords[] = str_repeat( 'k', 200 ) . $i;
        }

        $calls = array();
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->andReturnUsing(
            static function ( $method, $path, $params ) use ( &$calls ) {
                $calls[] = $params;
                $out     = array();
                foreach ( explode( ',', $params['keywords'] ) as $keyword ) {
                    $out[ $keyword ] = array( 'current_position' => 3 );
                }
                return array( 'keywords' => $out );
            }
        );

        $positions = ( new RankingsClient( $api ) )->positions( $keywords, '2026-10-01' );

        $this->assertGreaterThan( 1, count( $calls ) );
        foreach ( $calls as $params ) {
            $this->assertLessThanOrEqual( 8192, strlen( rawurlencode( $params['keywords'] ) ) );
            $this->assertSame( '2026-10-01', $params['from'] );
        }
        $this->assertCount( 60, $positions );
    }

    /**
     * Multibyte keywords are split by their URL encoded length, so no request line gets too long.
     *
     * @return void
     */
    public function test_positions_split_multibyte_lists_by_encoded_length(): void {
        // 300 Cyrillic keywords of under 10 characters: under 3000 characters, but over 11 KB URL encoded.
        $keywords = array();
        for ( $i = 0; $i < 300; $i++ ) {
            $keywords[] = str_repeat( 'ж', 6 ) . $i;
        }

        $calls = array();
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->andReturnUsing(
            static function ( $method, $path, $params ) use ( &$calls ) {
                $calls[] = $params;
                return array( 'keywords' => array() );
            }
        );

        ( new RankingsClient( $api ) )->positions( $keywords, '2026-10-01' );

        $this->assertGreaterThan( 1, count( $calls ) );
        $sent = array();
        foreach ( $calls as $params ) {
            $this->assertLessThanOrEqual( 6000, strlen( rawurlencode( $params['keywords'] ) ) );
            $sent = array_merge( $sent, explode( ',', $params['keywords'] ) );
        }
        $this->assertSame( $keywords, $sent );
    }

    /**
     * Numeric keywords keep their positions, which the cloud returns under integer keys once decoded.
     *
     * @return void
     */
    public function test_positions_keep_numeric_keywords(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->once()->andReturn(
            array(
                'keywords' => array(
                    404     => array( 'current_position' => 4 ),
                    'shoes' => array( 'current_position' => 9 ),
                ),
            )
        );

        $positions = ( new RankingsClient( $api ) )->positions( array( '404', 'shoes' ), '2026-10-01' );

        $this->assertSame( 4, $positions['404']['current_position'] );
        $this->assertSame( 9, $positions['shoes']['current_position'] );
    }

    /**
     * A cloud without the endpoint answers not available.
     *
     * @return void
     */
    public function test_missing_endpoint_is_not_available(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->andReturn( new WP_Error( 'api_error', 'Not found', array( 'status' => 404 ) ) );

        $result = ( new RankingsClient( $api ) )->positions( array( 'shoes' ), '2026-10-01' );

        $this->assertSame( 'not_available', $result->get_error_code() );
        $this->assertSame( 501, $result->get_error_data()['status'] );
    }

    /**
     * Other cloud errors pass through.
     *
     * @return void
     */
    public function test_other_errors_pass_through(): void {
        $error = new WP_Error(
            'upgrade_required',
            'Upgrade',
            array(
                'status' => 426,
                'code'   => 'plan_upgrade_required',
            )
        );
        $api   = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'rankings' )->andReturn( $error );

        $this->assertSame( $error, ( new RankingsClient( $api ) )->track( array( 'shoes' ), 'https://example.test/' ) );
    }
}
