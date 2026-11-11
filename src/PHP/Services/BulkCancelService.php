<?php
/**
 * Bulk batch cancel service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Cancels one of a user's bulk AI batches on Statute Cloud and locally.
 *
 * Used by the Posts list progress banner for bulk optimize and bulk titles
 * and descriptions batches. Statute Cloud cancels and refunds the posts it
 * has not started; posts it already started finish, use credits and their
 * results are still applied. The jobs Statute Cloud reports as cancelled
 * are forgotten, so their posts can be sent again at once; a Statute Cloud
 * version that does not report them leaves those records to expire. A
 * Statute Cloud version without the cancel endpoint answers 404: the batch
 * is then only cancelled locally, as before, and the message says so.
 * Posts whose optimize will never send a result (cancelled by Statute Cloud,
 * or any post still waiting after a local-only cancel) stop reporting their
 * optimize as queued, so an editor watching it stops waiting.
 *
 * @since 1.0.0
 */
class BulkCancelService {

    /**
     * Statute Cloud client, or null to use the plugin's.
     *
     * @since 1.0.0
     *
     * @var ApiClient|null
     */
    private ?ApiClient $api_client;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient|null $api_client Statute Cloud client; defaults to the plugin's.
     */
    public function __construct( ?ApiClient $api_client = null ) {
        $this->api_client = $api_client;
    }

    /**
     * Cancel one of a user's batches.
     *
     * Only a batch recorded for the user can be cancelled, so a user never
     * cancels another user's batch; the user's other batches keep running.
     * Asks Statute Cloud first and records the cancel only once it answered,
     * so a failed request leaves the batch running and the user can retry
     * and still get the refund.
     *
     * @since 1.0.0
     *
     * @param int    $user_id  User ID.
     * @param string $batch_id Batch ID.
     *
     * @return array{message: string, refunded: bool, cancelled: int, running: int}|WP_Error What the cancel did, or
     *         error (`no_active_bulk` when the user has no such batch, or the Statute Cloud error).
     */
    public function cancel( int $user_id, string $batch_id ): array|WP_Error {
        $progress = new BulkProgress();
        if ( ! $progress->has( $user_id, $batch_id ) ) {
            return new WP_Error( 'no_active_bulk', __( 'No active bulk operation.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $api_client = $this->api_client ?? Plugin::get_instance()->get_cloud_api();
        $result     = $api_client->cancel_batch( $batch_id );

        if ( is_wp_error( $result ) ) {
            $data = $result->get_error_data();
            if ( ! is_array( $data ) || 404 !== (int) ( $data['status'] ?? 0 ) ) {
                return $result;
            }

            $outcome = array(
                'message'   => __( 'Cancelled on this site only: Statute Cloud cannot cancel queued posts yet, so they may still run and use credits. Their results are not applied.', 'statute-seo' ),
                'refunded'  => false,
                'cancelled' => 0,
                'running'   => 0,
            );
            // Read before the cancel drops the batch's pending jobs.
            $this->cancel_optimize_statuses( $this->batch_jobs( $batch_id, $progress->jobs( $user_id, $batch_id ) ) );
            $progress->cancel( $user_id, $batch_id, $outcome['message'], true );
            return $outcome;
        }

        $cancelled = max( 0, (int) ( $result['cancelled'] ?? 0 ) );
        $running   = max( 0, (int) ( $result['running'] ?? 0 ) );
        $outcome   = array(
            'message'   => $this->message( $cancelled, $running ),
            'refunded'  => true,
            'cancelled' => $cancelled,
            'running'   => $running,
        );
        $progress->cancel( $user_id, $batch_id, $outcome['message'], false );
        if ( isset( $result['cancelled_job_ids'] ) && is_array( $result['cancelled_job_ids'] ) ) {
            $this->forget_cancelled( $batch_id, $result['cancelled_job_ids'] );
        }
        return $outcome;
    }

    /**
     * Forget the pending jobs Statute Cloud cancelled, and the latest-job entries pointing at them.
     *
     * Only jobs of the cancelled batch are touched, so jobs still running
     * keep their records and their results are applied. Cancelled optimize
     * jobs stop reporting their post's optimize as queued.
     *
     * @since 1.0.0
     *
     * @param string  $batch_id Batch that was cancelled.
     * @param mixed[] $job_ids  Job IDs Statute Cloud reported as cancelled.
     *
     * @return void
     */
    private function forget_cancelled( string $batch_id, array $job_ids ): void {
        $jobs = $this->batch_jobs( $batch_id, $job_ids );
        foreach ( $jobs as $job_id => $job ) {
            LatestPostJob::forget( (int) ( $job['post_id'] ?? 0 ), (string) ( $job['type'] ?? '' ), $job_id );
            PendingJobs::delete( $job_id );
        }
        $this->cancel_optimize_statuses( $jobs );
    }

    /**
     * Pending jobs of a batch among the given job IDs.
     *
     * Unknown jobs and jobs of another batch are left out.
     *
     * @since 1.0.0
     *
     * @param string  $batch_id Batch ID.
     * @param mixed[] $job_ids  Job IDs.
     *
     * @return array<string, array<string, mixed>> Pending job records keyed by job ID.
     */
    private function batch_jobs( string $batch_id, array $job_ids ): array {
        $jobs = array();
        foreach ( $job_ids as $job_id ) {
            $job_id = is_scalar( $job_id ) ? (string) $job_id : '';
            $job    = PendingJobs::get( $job_id );
            if ( null !== $job && ( $job['batch_id'] ?? '' ) === $batch_id ) {
                $jobs[ $job_id ] = $job;
            }
        }
        return $jobs;
    }

    /**
     * Mark the queued optimize of each optimize job's post as cancelled.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $jobs Pending job records that will never send a result.
     *
     * @return void
     */
    private function cancel_optimize_statuses( array $jobs ): void {
        foreach ( $jobs as $job ) {
            if ( 'optimize' === ( $job['type'] ?? '' ) ) {
                OptimizeStatus::cancel( (int) ( $job['post_id'] ?? 0 ) );
            }
        }
    }

    /**
     * Message for a cancel that Statute Cloud carried out.
     *
     * @since 1.0.0
     *
     * @param int $cancelled Queued posts cancelled and refunded.
     * @param int $running   Posts already running.
     *
     * @return string Message.
     */
    private function message( int $cancelled, int $running ): string {
        $message = sprintf(
            /* translators: %d: number of queued posts cancelled and refunded */
            _n( '%d queued post cancelled and refunded.', '%d queued posts cancelled and refunded.', $cancelled, 'statute-seo' ),
            $cancelled
        );
        if ( $running > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of posts Statute Cloud had already started */
                _n( '%d post still running: it will finish, use credits and its result will be applied.', '%d posts still running: they will finish, use credits and their results will be applied.', $running, 'statute-seo' ),
                $running
            );
        }
        return $message;
    }
}
