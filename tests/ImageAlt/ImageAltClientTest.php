<?php
/**
 * Tests for the image alt text cloud client.
 *
 * @package StatuteSeo\Tests\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\ImageAlt;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\ImageAlt\ImageAltClient;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;

/**
 * ImageAltClient test suite.
 *
 * @covers \StatuteSeo\ImageAlt\ImageAltClient
 */
class ImageAltClientTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey with in-memory post meta and transients.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta = array();
        $this->stub_pending_jobs();
        Functions\when( 'is_wp_error' )->justReturn( false );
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
     * Each queued image gets a pending job and counts as running until that job ends.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queued_images_are_running_until_their_job_ends(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'image_alt_batch' )->andReturn(
            array(
                'jobs' => array(
                    array(
                        'attachment_id' => 7,
                        'job_id'        => 'job-7',
                    ),
                    array(
                        'attachment_id' => 99,
                        'job_id'        => 'job-99',
                    ),
                ),
            )
        );

        $jobs = ( new ImageAltClient( $api ) )->queue( array( array( 'attachment_id' => 7 ) ), array( 'user_id' => 5 ) );

        $this->assertSame( array( 7 => 'job-7' ), $jobs );
        $this->assertSame( 5, $this->pending_jobs['job-7']['user_id'] );
        $this->assertSame( 'job-7', LatestPostJob::in_flight( 7, ImageAltHandler::TYPE )['job_id'] ?? null );
        $this->assertNull( LatestPostJob::get( 99, ImageAltHandler::TYPE ), 'An image that was not sent is not remembered.' );

        $this->clock += 13 * HOUR_IN_SECONDS;
        $this->assertNull( LatestPostJob::in_flight( 7, ImageAltHandler::TYPE ), 'Once the pending record expires the image can be sent again.' );
    }
}
