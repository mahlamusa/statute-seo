<?php
/**
 * Tests for the bulk image alt text service.
 *
 * @package StatuteSeo\Tests\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\ImageAlt;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\ImageAlt\ImageAltClient;
use StatuteSeo\ImageAlt\ImageAltRequestBuilder;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;

/**
 * ImageAltService test suite.
 *
 * @covers \StatuteSeo\ImageAlt\ImageAltService
 */
class ImageAltServiceTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Alt text per attachment ID.
     *
     * @var array<int, string>
     */
    private array $alts = array();

    /**
     * Temporary image file sent as data.
     *
     * @var string
     */
    private string $file = '';

    /**
     * Batches the client received.
     *
     * @var array<int, array<int, array<string, mixed>>>
     */
    private array $sent = array();

    /**
     * Set up Brain\Monkey and the WordPress stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
        Monkey\setUp();

        $this->alts = array();
        $this->sent = array();
        $this->file = (string) tempnam( sys_get_temp_dir(), 'alt' );
        file_put_contents( $this->file, 'img' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

        Functions\when( 'absint' )->alias(
            function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'get_post_type' )->justReturn( 'attachment' );
        Functions\when( 'wp_attachment_is_image' )->justReturn( true );
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_locale' )->justReturn( 'de_DE' );
        Functions\when( 'wp_cache_delete' )->justReturn( true );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id ) {
                return $this->alts[ $id ] ?? '';
            }
        );
    }

    /**
     * Tear down Brain\Monkey and the fixture.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        if ( is_file( $this->file ) ) {
            unlink( $this->file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
        }
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Images with alt text are skipped; the rest are sent as URLs with the run fields on each job.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_images_with_alt_and_queues_the_rest(): void {
        $this->alts[2] = 'Written by hand';
        $service       = $this->service(
            array( 1, 3 ),
            true,
            array( $this, 'accept' ),
            array(
                'user_id'        => 5,
                'update_content' => true,
            )
        );

        $run    = $service->queue_with_outcomes( array( 1, 2, 3, 3 ), 5, true );
        $result = $run['result'];

        $this->assertSame(
            array(
                'queued'      => 2,
                'has_alt'     => 1,
                'in_progress' => 0,
                'unsupported' => 0,
                'over_limit'  => 0,
                'failed'      => 0,
                'out_of_time' => 0,
                'error'       => null,
            ),
            $result,
            'The Media Library notice stores these counts only.'
        );
        $this->assertSame(
            array(
                1 => 'queued',
                2 => 'has_alt',
                3 => 'queued',
            ),
            $run['outcomes']
        );
        $this->assertSame( array( 1, 3 ), array_column( $this->sent[0], 'attachment_id' ) );
        $this->assertSame( 'https://example.com/1.jpg', $this->sent[0][0]['image_url'] );
        $this->assertSame( 'de', $this->sent[0][0]['language'] );
    }

    /**
     * An image whose alt text job still runs is reported in progress and not sent again until that job ends.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_images_with_a_running_job_are_in_progress(): void {
        $this->stub_pending_jobs();
        $meta = array();
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) use ( &$meta ) {
                $meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) use ( &$meta ) {
                return ImageAltService::ALT_META_KEY === $key ? ( $this->alts[ $id ] ?? '' ) : ( $meta[ (int) $id ][ $key ] ?? '' );
            }
        );
        PendingJobs::add(
            'job-2',
            array(
                'post_id' => 2,
                'type'    => ImageAltHandler::TYPE,
            )
        );
        LatestPostJob::remember( 2, ImageAltHandler::TYPE, 'job-2', 'image_alt' );

        $result = $this->service( array( 1, 2 ), true, array( $this, 'accept' ) )->queue( array( 1, 2 ), 5, false );

        $this->assertSame( 1, $result['queued'] );
        $this->assertSame( 1, $result['in_progress'] );
        $this->assertSame( array( 'queued', 'has_alt', 'in_progress', 'unsupported', 'over_limit', 'failed', 'out_of_time', 'error' ), array_keys( $result ), 'The Media Library notice stores these counts only.' );
        $this->assertSame( array( 1 ), array_column( $this->sent[0], 'attachment_id' ) );

        PendingJobs::delete( 'job-2' );
        $this->sent = array();
        $result     = $this->service( array( 2 ), true, array( $this, 'accept' ) )->queue( array( 2 ), 5, false );

        $this->assertSame( 1, $result['queued'], 'Once the webhook arrives an image still without alt can be queued again.' );
        $this->assertSame( 0, $result['in_progress'] );
    }

    /**
     * Images on a private site go as base64 data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_private_images_are_sent_as_data(): void {
        $result = $this->service( array( 4 ), false, array( $this, 'accept' ) )->queue( array( 4 ), 5, false );

        $this->assertSame( 1, $result['queued'] );
        $this->assertSame( base64_encode( 'img' ), $this->sent[0][0]['image_data'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Expected value.
    }

    /**
     * A refused URL batch is sent again as data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unsafe_url_falls_back_to_data(): void {
        $respond = function ( array $images ) {
            if ( isset( $images[0]['image_url'] ) ) {
                return new WP_Error(
                    'api_error',
                    'Unsafe',
                    array(
                        'status' => 422,
                        'code'   => 'unsafe_image_url',
                    )
                );
            }
            return $this->accept( $images );
        };

        $result = $this->service( array( 1, 2 ), true, $respond )->queue( array( 1, 2 ), 5, false );

        $this->assertSame( 2, $result['queued'] );
        $this->assertCount( 1, $this->sent, 'Only the data batch is accepted.' );
        $this->assertArrayHasKey( 'image_data', $this->sent[0][0] );
    }

    /**
     * A 413 splits the batch until the oversized image is isolated and dropped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_too_large_splits_the_batch(): void {
        $respond = function ( array $images ) {
            if ( in_array( 3, array_column( $images, 'attachment_id' ), true ) ) {
                return new WP_Error(
                    'api_error',
                    'Too large',
                    array(
                        'status' => 413,
                        'code'   => 'batch_too_large',
                    )
                );
            }
            return $this->accept( $images );
        };

        $result = $this->service( array( 1, 2, 3, 4 ), false, $respond )->queue( array( 1, 2, 3, 4 ), 5, false );

        $this->assertSame( 3, $result['queued'] );
        $this->assertSame( 1, $result['failed'] );
        $this->assertNull( $result['error'] );
    }

    /**
     * An unreadable image counts as failed once, even when its batch is split.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unreadable_image_is_counted_once_when_the_batch_splits(): void {
        $respond = function ( array $images ) {
            if ( in_array( 3, array_column( $images, 'attachment_id' ), true ) ) {
                return new WP_Error(
                    'api_error',
                    'Too large',
                    array(
                        'status' => 413,
                        'code'   => 'batch_too_large',
                    )
                );
            }
            return $this->accept( $images );
        };

        $service = $this->service( array( 1, 3, 4 ), false, $respond, null, 60.0, array( 2 ) );
        $result  = $service->queue( array( 1, 2, 3, 4 ), 5, false );

        $this->assertSame( 2, $result['queued'] );
        $this->assertSame( 2, $result['failed'], 'The unreadable image and the oversized one.' );
        $this->assertNull( $result['error'] );
    }

    /**
     * A credit error stops the run and is reported.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_credit_error_stops_the_run(): void {
        $error   = new WP_Error(
            'api_error',
            'No credits',
            array(
                'status' => 429,
                'code'   => 'credits_exhausted',
            )
        );
        $respond = function () use ( $error ) {
            return $error;
        };

        $service = $this->service( array( 1 ), true, $respond );
        $run     = $service->queue_with_outcomes( array( 1 ), 5, false );
        $result  = $run['result'];

        $this->assertSame( 0, $result['queued'] );
        $this->assertSame( $error, $result['error'] );
        $this->assertSame( array( 1 => 'not_sent' ), $run['outcomes'] );
    }

    /**
     * Images the user may not edit, or that are not images, are not sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unsupported_images_are_not_sent(): void {
        Functions\when( 'current_user_can' )->justReturn( false );
        $client = Mockery::mock( ImageAltClient::class );
        $client->shouldNotReceive( 'queue' );

        $service = new ImageAltService( Mockery::mock( ImageAltRequestBuilder::class ), $client, 60.0 );
        $run     = $service->queue_with_outcomes( array( 1, 2 ), 5, false );
        $result  = $run['result'];

        $this->assertSame( 2, $result['unsupported'] );
        $this->assertSame( 0, $result['queued'] );
        $this->assertSame(
            array(
                1 => 'not_editable',
                2 => 'not_editable',
            ),
            $run['outcomes']
        );
    }

    /**
     * An ID that does not exist, or is not an image, is counted as unsupported like an image the user may not edit.
     *
     * Its outcome tells an attachment that is not an image apart, but reads
     * a missing ID or a post like an image the user may not edit.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_and_non_image_ids_are_unsupported(): void {
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                return array(
                    1 => 'attachment',
                    2 => 'post',
                )[ $id ] ?? false;
            }
        );
        Functions\when( 'wp_attachment_is_image' )->justReturn( false );
        $client = Mockery::mock( ImageAltClient::class );
        $client->shouldNotReceive( 'queue' );

        $service = new ImageAltService( Mockery::mock( ImageAltRequestBuilder::class ), $client, 60.0 );
        $run     = $service->queue_with_outcomes( array( 1, 2, 3 ), 5, false );
        $result  = $run['result'];

        $this->assertSame( 3, $result['unsupported'] );
        $this->assertSame( 0, $result['queued'] );
        $this->assertSame(
            array(
                1 => 'unsupported',
                2 => 'not_editable',
                3 => 'not_editable',
            ),
            $run['outcomes']
        );
    }

    /**
     * Starting a run needs the upload_files capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_can_run_needs_upload_files(): void {
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ): bool {
                return 'upload_files' === $cap;
            }
        );
        $this->assertTrue( ImageAltService::can_run() );

        Functions\when( 'current_user_can' )->justReturn( false );
        $this->assertFalse( ImageAltService::can_run() );
    }

    /**
     * Once the time budget is used up no further batch starts; the rest count as out of time.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_stops_starting_batches_when_out_of_time(): void {
        $ids     = range( 1, 25 );
        $service = $this->service( $ids, true, array( $this, 'accept' ), null, 0.0 );
        $run     = $service->queue_with_outcomes( $ids, 5, false );
        $result  = $run['result'];

        $this->assertSame( 20, $result['queued'], 'The first batch always goes.' );
        $this->assertSame( 5, $result['out_of_time'] );
        $this->assertSame(
            array(
                'queued'      => 20,
                'out_of_time' => 5,
            ),
            array_count_values( $run['outcomes'] )
        );
        $this->assertCount( 1, $this->sent );
        $this->assertNull( $result['error'] );
    }

    /**
     * An image another run is still sending is not sent again and is reported as in progress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_another_run_is_sending_is_in_progress(): void {
        $other = new PostJobClaims( ImageAltHandler::TYPE );
        $other->claim( 1 );

        $run = $this->service( array( 1, 2 ), true, array( $this, 'accept' ) )->queue_with_outcomes( array( 1, 2 ), 5, false );

        $this->assertSame(
            array(
                1 => 'in_progress',
                2 => 'queued',
            ),
            $run['outcomes']
        );
        $this->assertSame( 1, $run['result']['in_progress'] );
        $this->assertSame( array( 2 ), array_column( $this->sent[0], 'attachment_id' ), 'Only the free image is sent and charged.' );
        $this->assertSame( array( PostJobClaims::PREFIX . ImageAltHandler::TYPE . '_1' ), array_keys( $GLOBALS['wpdb']->rows ) );
    }

    /**
     * A run releases its claims after a cloud error stops it, as after a run that queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_claims_are_released_when_a_cloud_error_stops_the_run(): void {
        $respond = static function () {
            return new WP_Error( 'http_request_failed', 'Timed out.' );
        };

        $run = $this->service( array( 1, 2 ), true, $respond )->queue_with_outcomes( array( 1, 2 ), 5, false );

        $this->assertNotNull( $run['result']['error'] );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows );

        $this->service( array( 1, 2 ), true, array( $this, 'accept' ) )->queue( array( 1, 2 ), 5, false );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows );
    }

    /**
     * Client stand-in that accepts every image.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $images Image bodies.
     *
     * @return array<int, string> Job IDs keyed by attachment ID.
     */
    public function accept( array $images ): array {
        $this->sent[] = $images;
        $jobs         = array();
        foreach ( $images as $image ) {
            $jobs[ $image['attachment_id'] ] = 'job-' . $image['attachment_id'];
        }
        return $jobs;
    }

    /**
     * Build the service with a stubbed builder and client.
     *
     * @since 1.0.0
     *
     * @param int[]                     $ids     Attachments the builder describes.
     * @param bool                      $is_public Whether their URLs are public.
     * @param callable                  $respond Client response for a batch.
     * @param array<string, mixed>|null $job     Expected pending-job fields, or null to not check.
     * @param float                     $budget  Time budget of a run in seconds.
     * @param int[]                     $missing Attachments whose file cannot be read.
     *
     * @return ImageAltService Service.
     */
    private function service( array $ids, bool $is_public, callable $respond, ?array $job = null, float $budget = 60.0, array $missing = array() ): ImageAltService {
        $builder = Mockery::mock( ImageAltRequestBuilder::class );
        foreach ( $missing as $id ) {
            $builder->shouldReceive( 'build' )->with( $id )->andReturn(
                array(
                    'attachment_id' => $id,
                    'path'          => $this->file . '-missing',
                    'url'           => 'https://example.com/' . $id . '.jpg',
                    'bytes'         => 3,
                    'public'        => $is_public,
                    'focus_keyword' => '',
                )
            );
        }
        foreach ( $ids as $id ) {
            $builder->shouldReceive( 'build' )->with( $id )->andReturn(
                array(
                    'attachment_id' => $id,
                    'path'          => $this->file,
                    'url'           => 'https://example.com/' . $id . '.jpg',
                    'bytes'         => 3,
                    'public'        => $is_public,
                    'focus_keyword' => '',
                )
            );
        }

        $client = Mockery::mock( ImageAltClient::class );
        $client->shouldReceive( 'queue' )->andReturnUsing(
            function ( array $images, array $fields ) use ( $respond, $job ) {
                if ( null !== $job ) {
                    $this->assertSame( $job, $fields );
                }
                return $respond( $images );
            }
        );

        return new ImageAltService( $builder, $client, $budget );
    }
}
