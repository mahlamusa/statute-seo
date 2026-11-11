<?php
/**
 * Bulk optimize batch progress.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks a user's bulk AI batch post by post.
 *
 * A batch is either a bulk optimize or a bulk titles and descriptions run;
 * its kind tells the Posts list progress banner what to say. A user has one
 * tracked batch at a time: starting a new one replaces the previous one.
 *
 * The batch (kind, posts, start time, cancel flag and message) lives in a
 * per-user transient written only when the batch starts or is cancelled,
 * kept as long as a pending job so the banner stays until every result can
 * have arrived. Each post's outcome is written to that post's own meta by its
 * webhook, so parallel webhooks never overwrite each other's progress.
 *
 * @since 1.0.0
 */
class BulkProgress {

    /**
     * Per-user batch transient prefix.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TRANSIENT_PREFIX = 'statute_seo_bulk_';

    /**
     * Post meta holding the post's outcome in its latest batch.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_optimize_batch';

    /**
     * Post outcome after a successful webhook.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * Post outcome after an error webhook.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Batch kind of a bulk optimize run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KIND_OPTIMIZE = 'optimize';

    /**
     * Batch kind of a bulk titles and descriptions run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KIND_META = 'meta';

    /**
     * Record a newly queued batch for a user.
     *
     * @since 1.0.0
     *
     * @param int          $user_id User who started the batch.
     * @param BatchReceipt $receipt Batch receipt.
     * @param string       $kind    Batch kind, {@see self::KIND_OPTIMIZE} or {@see self::KIND_META}.
     *
     * @return void
     */
    public function start( int $user_id, BatchReceipt $receipt, string $kind ): void {
        set_transient(
            self::TRANSIENT_PREFIX . $user_id,
            array(
                'kind'       => $kind,
                'batch_id'   => $receipt->batch_id,
                'post_ids'   => array_keys( $receipt->jobs ),
                'jobs'       => $receipt->jobs,
                'cancelled'  => false,
                'started_at' => current_time( 'mysql' ),
            ),
            PendingJobs::ttl()
        );
    }

    /**
     * Record one post's outcome from its webhook.
     *
     * Jobs that are not part of a batch are ignored.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job    Pending job record.
     * @param bool                 $failed Whether the webhook reported an error.
     *
     * @return void
     */
    public function record( array $job, bool $failed ): void {
        $batch_id = isset( $job['batch_id'] ) ? (string) $job['batch_id'] : '';
        $post_id  = (int) ( $job['post_id'] ?? 0 );
        if ( '' === $batch_id || $post_id < 1 ) {
            return;
        }

        update_post_meta(
            $post_id,
            self::META_KEY,
            array(
                'batch_id' => $batch_id,
                'status'   => $failed ? self::FAILED : self::COMPLETED,
            )
        );
    }

    /**
     * Progress of a user's batch.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array{kind: string, active: bool, total: int, completed: int, failed: int, cancelled: bool, cancel_message: string, post_statuses: array<int, string>}|null Progress, or null when no batch is recorded.
     */
    public function status( int $user_id ): ?array {
        $batch = $this->batch( $user_id );
        if ( null === $batch ) {
            return null;
        }

        $post_ids = array_map( 'intval', (array) $batch['post_ids'] );
        update_meta_cache( 'post', $post_ids );

        $statuses = array();
        foreach ( $post_ids as $post_id ) {
            $outcome = get_post_meta( $post_id, self::META_KEY, true );
            if ( is_array( $outcome ) && ( $outcome['batch_id'] ?? '' ) === $batch['batch_id'] ) {
                $statuses[ $post_id ] = (string) $outcome['status'];
            }
        }

        $completed = count( array_keys( $statuses, self::COMPLETED, true ) );
        $failed    = count( array_keys( $statuses, self::FAILED, true ) );
        $total     = count( $post_ids );
        $cancelled = ! empty( $batch['cancelled'] );

        return array(
            'kind'           => (string) $batch['kind'],
            'active'         => ! $cancelled && ( $completed + $failed ) < $total,
            'total'          => $total,
            'completed'      => $completed,
            'failed'         => $failed,
            'cancelled'      => $cancelled,
            'cancel_message' => (string) ( $batch['cancel_message'] ?? '' ),
            'post_statuses'  => $statuses,
        );
    }

    /**
     * Batch ID of a user's batch.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return string|null Batch ID, or null when no batch is recorded.
     */
    public function batch_id( int $user_id ): ?string {
        $batch = $this->batch( $user_id );
        return null === $batch ? null : (string) $batch['batch_id'];
    }

    /**
     * Job IDs of a user's batch.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<int, string> Job IDs keyed by post ID, empty when no batch is recorded.
     */
    public function jobs( int $user_id ): array {
        $batch = $this->batch( $user_id );
        return null === $batch ? array() : (array) ( $batch['jobs'] ?? array() );
    }

    /**
     * Mark a user's batch cancelled.
     *
     * Stores the message that tells the user what the cancel did, for the
     * progress banner. When Statute Cloud cancelled its queued jobs, the
     * pending jobs are kept so the results of jobs it had already started
     * are still applied; the cancelled jobs send no result and their pending
     * records expire on their own. When Statute Cloud could not cancel, the
     * pending jobs are dropped so results that arrive later are refused (the
     * webhook answers 404 for unknown jobs) and never change the posts.
     *
     * @since 1.0.0
     *
     * @param int    $user_id     User ID.
     * @param string $message     What the cancel did, shown to the user.
     * @param bool   $forget_jobs Whether to drop the batch's pending jobs.
     *
     * @return bool False when no batch is recorded.
     */
    public function cancel( int $user_id, string $message, bool $forget_jobs ): bool {
        $batch = $this->batch( $user_id );
        if ( null === $batch ) {
            return false;
        }

        $batch['cancelled']      = true;
        $batch['cancel_message'] = $message;
        set_transient( self::TRANSIENT_PREFIX . $user_id, $batch, PendingJobs::ttl() );

        if ( $forget_jobs ) {
            foreach ( (array) ( $batch['jobs'] ?? array() ) as $job_id ) {
                PendingJobs::delete( (string) $job_id );
            }
        }
        return true;
    }

    /**
     * The user's batch record.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<string, mixed>|null Batch, or null when none is recorded.
     */
    private function batch( int $user_id ): ?array {
        $batch = get_transient( self::TRANSIENT_PREFIX . $user_id );
        return is_array( $batch ) && ! empty( $batch['batch_id'] ) && isset( $batch['post_ids'], $batch['kind'] ) ? $batch : null;
    }
}
