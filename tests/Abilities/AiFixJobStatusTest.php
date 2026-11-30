<?php
/**
 * Tests for the AI fix job status.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Abilities\CloudAi\AiFixJobStatus;
use StatuteSeo\Optimize\BulkProgress;
use WP_Error;

/**
 * Covers the status of a bulk batch at each stage, a batch no longer
 * tracked, and an alt text run with images done, running and left without
 * alt text.
 *
 * @covers \StatuteSeo\Abilities\CloudAi\AiFixJobStatus
 */
class AiFixJobStatusTest extends AbilitiesTestCase {

    /**
     * A job record.
     *
     * @param string $ref Underlying work.
     *
     * @return array{job_id: string, type: string, ref: string, user_id: int, created_at: int} Job.
     */
    private function job( string $ref ): array {
        return array(
            'job_id'     => 'job',
            'type'       => AiFixJobStatus::OPTIMIZE,
            'ref'        => $ref,
            'user_id'    => 7,
            'created_at' => 0,
        );
    }

    /**
     * Status of batch `b1` with given progress, read for user 7.
     *
     * @param array<string, mixed> $batch Progress to change.
     *
     * @return array<string, mixed>|WP_Error Status.
     */
    private function batch_status( array $batch ) {
        $progress = Mockery::mock( BulkProgress::class );
        $progress->shouldReceive( 'statuses' )->with( 7 )->andReturn(
            array(
                $batch + array(
                    'batch_id'      => 'b1',
                    'kind'          => BulkProgress::KIND_META,
                    'active'        => true,
                    'total'         => 4,
                    'completed'     => 0,
                    'content_kept'  => 0,
                    'failed'        => 0,
                    'review'        => 0,
                    'cancelled'     => false,
                    'post_statuses' => array(),
                ),
            )
        );

        return ( new AiFixJobStatus( $progress ) )->batch( $this->job( 'b1' ) );
    }

    /**
     * A batch with no result yet is queued; with some results it is running.
     *
     * @return void
     */
    public function test_batch_queued_then_running(): void {
        $this->assertSame( 'queued', $this->batch_status( array() )['status'] );

        $running = $this->batch_status(
            array(
                'completed'     => 1,
                'review'        => 1,
                'post_statuses' => array(
                    12 => BulkProgress::REVIEW,
                    11 => BulkProgress::COMPLETED,
                ),
            )
        );
        $this->assertSame( 'running', $running['status'] );
        $this->assertSame(
            array(
                'done'  => 2,
                'total' => 4,
            ),
            $running['progress']
        );
        $this->assertSame(
            array(
                'completed'    => array( 11 ),
                'content_kept' => array(),
                'review'       => array( 12 ),
                'failed'       => array(),
            ),
            $running['result'],
            'The result names the done posts per outcome; the running ones are in none.'
        );
    }

    /**
     * A finished batch is complete, failed when every post failed, and cancelled when cancelled.
     *
     * @return void
     */
    public function test_batch_finished(): void {
        $this->assertSame(
            'complete',
            $this->batch_status(
                array(
                    'active'    => false,
                    'completed' => 3,
                    'failed'    => 1,
                )
            )['status']
        );
        $this->assertSame(
            'failed',
            $this->batch_status(
                array(
                    'active' => false,
                    'failed' => 4,
                )
            )['status']
        );
        $this->assertSame(
            'cancelled',
            $this->batch_status(
                array(
                    'active'    => false,
                    'cancelled' => true,
                )
            )['status']
        );
    }

    /**
     * A batch the starting user no longer tracks answers job_not_found.
     *
     * @return void
     */
    public function test_untracked_batch_not_found(): void {
        $progress = Mockery::mock( BulkProgress::class );
        $progress->shouldReceive( 'statuses' )->with( 7 )->andReturn( array() );

        $status = ( new AiFixJobStatus( $progress ) )->batch( $this->job( 'b1' ) );

        $this->assertInstanceOf( WP_Error::class, $status );
        $this->assertSame( 'job_not_found', $status->get_error_code() );
        $this->assertStringContainsString( '12 hours', $status->get_error_message() );
        $this->assertSame( 404, $status->get_error_data()['status'] );
    }

    /**
     * An alt text run names images with alt text as written and the done ones without alt text; running images are in neither.
     *
     * @return void
     */
    public function test_alt_text_run(): void {
        $this->transients['statute_seo_job_j2'] = array(
            'post_id'    => 2,
            'type'       => 'image_alt',
            'connection' => '',
        );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $id, $key ) {
                if ( '_wp_attachment_image_alt' === $key ) {
                    return 1 === (int) $id ? 'Written' : '';
                }

                return 2 === (int) $id ? array(
                    'job_id' => 'j2',
                    'hash'   => 'h',
                ) : '';
            }
        );
        $status = new AiFixJobStatus( Mockery::mock( BulkProgress::class ) );

        $running = $status->alt_text( $this->job( '1,2,3' ) );
        $this->assertSame( 'running', $running['status'] );
        $this->assertSame(
            array(
                'done'  => 2,
                'total' => 3,
            ),
            $running['progress']
        );
        $this->assertSame(
            array(
                'written'     => array( 1 ),
                'without_alt' => array( 3 ),
            ),
            $running['result']
        );

        unset( $this->transients['statute_seo_job_j2'] );
        $this->assertSame( 'complete', $status->alt_text( $this->job( '1,2,3' ) )['status'] );
        $this->assertSame( 'failed', $status->alt_text( $this->job( '3' ) )['status'] );
    }
}
