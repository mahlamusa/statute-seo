<?php
/**
 * Bulk batch cancel service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Cloud\ApiClient;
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
 * results are still applied. A Statute Cloud version without the cancel
 * endpoint answers 404: the batch is then only cancelled locally, as before,
 * and the message says so.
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
        return $outcome;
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
