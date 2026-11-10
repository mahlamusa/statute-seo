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
use StatuteSeo\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Cancels a user's bulk AI batch on Statute Cloud and locally.
 *
 * Used by the Posts list progress banner for bulk optimize and bulk titles
 * and descriptions batches. Statute Cloud cancels and refunds the posts it
 * has not started; posts it already started finish, use credits and their
 * results are still applied. The jobs Statute Cloud reports as cancelled
 * are forgotten, so their posts can be sent again at once; a Statute Cloud
 * version that does not report them leaves those records to expire. A
 * Statute Cloud version without the cancel endpoint answers 404: the batch
 * is then only cancelled locally, as before, and the message says so.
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
     * Cancel a user's batch.
     *
     * Asks Statute Cloud first and records the cancel only once it answered,
     * so a failed request leaves the batch running and the user can retry
     * and still get the refund.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array{message: string, refunded: bool, cancelled: int, running: int}|WP_Error What the cancel did, or
     *         error (`no_active_bulk` when no batch is recorded, or the Statute Cloud error).
     */
    public function cancel( int $user_id ): array|WP_Error {
        $progress = new BulkProgress();
        $batch_id = $progress->batch_id( $user_id );
        if ( null === $batch_id ) {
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
            $progress->cancel( $user_id, $outcome['message'], true );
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
        $progress->cancel( $user_id, $outcome['message'], false );
        if ( isset( $result['cancelled_job_ids'] ) && is_array( $result['cancelled_job_ids'] ) ) {
            $this->forget_cancelled( $batch_id, $result['cancelled_job_ids'] );
        }
        return $outcome;
    }

    /**
     * Forget the pending jobs Statute Cloud cancelled, and the latest-job entries pointing at them.
     *
     * Only jobs of the cancelled batch are touched, so jobs still running
     * keep their records and their results are applied.
     *
     * @since 1.0.0
     *
     * @param string  $batch_id Batch that was cancelled.
     * @param mixed[] $job_ids  Job IDs Statute Cloud reported as cancelled.
     *
     * @return void
     */
    private function forget_cancelled( string $batch_id, array $job_ids ): void {
        foreach ( $job_ids as $job_id ) {
            $job_id = is_scalar( $job_id ) ? (string) $job_id : '';
            $job    = PendingJobs::get( $job_id );
            if ( null === $job || ( $job['batch_id'] ?? '' ) !== $batch_id ) {
                continue;
            }
            LatestPostJob::forget( (int) ( $job['post_id'] ?? 0 ), (string) ( $job['type'] ?? '' ), $job_id );
            PendingJobs::delete( $job_id );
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
