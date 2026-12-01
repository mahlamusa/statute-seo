<?php
/**
 * Bulk optimize batch progress.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\OptionLock;
use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Tracks a user's bulk AI batches post by post.
 *
 * A batch is either a bulk optimize or a bulk titles and descriptions run;
 * its kind tells the progress banner of the Posts list and the Licensio
 * Knowledge Base Articles app what to say. A user can have
 * several batches at once: starting a new one adds it next to the others, and
 * each is cancelled on its own.
 *
 * The batches (kind, posts, start time, cancel flag and message), keyed by
 * batch ID, live in a per-user transient written only when a batch starts or
 * is cancelled, under a per-user {@see OptionLock}, so two batches started
 * together are both kept. Each batch is dropped once it is older than a pending job, so
 * the banner keeps it until every result can have arrived, or once the site
 * disconnects from Statute Cloud, which refuses its results. Each post's
 * outcome is added to that post's own meta by its webhook, one row per batch,
 * so parallel webhooks never overwrite each other's progress.
 *
 * @since 1.0.0
 */
class BulkProgress {

    /**
     * Per-user batches transient prefix.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TRANSIENT_PREFIX = 'statute_seo_bulk_';

    /**
     * Post meta holding the post's outcome in each batch, one row per batch.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_optimize_batch';

    /**
     * Option name prefix of the lock on a user's batches, followed by the user ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LOCK_PREFIX = 'statute_seo_bulk_progress_lock_';

    /**
     * Seconds after which the lock on a user's batches counts as left behind by a request that died.
     *
     * Reading and writing the batches takes milliseconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const LOCK_STALE_AFTER = 5;

    /**
     * Seconds a request waits for the lock on a user's batches.
     *
     * Longer than the stale age, so a lock left behind is always taken over.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const LOCK_WAIT = 7;

    /**
     * Post outcome after a successful webhook.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * Post outcome after an optimize whose content edits were not applied
     * because the post changed while the AI worked; only its SEO fields changed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONTENT_KEPT = 'content_kept';

    /**
     * Post outcome after a bulk titles and descriptions result whose suggestions
     * wait for review, because the field already had a value.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REVIEW = 'review';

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
     * Record a newly queued batch for a user, next to the user's other batches.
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
        $lock = $this->lock( $user_id );
        try {
            $batches                       = $this->batches( $user_id );
            $batches[ $receipt->batch_id ] = array(
                'kind'       => $kind,
                'batch_id'   => $receipt->batch_id,
                'post_ids'   => array_keys( $receipt->jobs ),
                'jobs'       => $receipt->jobs,
                'cancelled'  => false,
                'started_at' => current_time( 'mysql' ),
                'queued_at'  => time(),
                'connection' => ConnectionStamp::current(),
            );
            $this->save( $user_id, $batches );
        } finally {
            $this->unlock( $user_id, $lock );
        }
    }

    /**
     * Record one post's outcome from its webhook.
     *
     * Adds a row for the post's batch, so the outcome of the same post in
     * another batch is kept, and drops rows older than a pending job, whose
     * batch can no longer be tracked. Jobs that are not part of a batch are
     * ignored.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job record.
     * @param string               $outcome {@see self::COMPLETED}, {@see self::CONTENT_KEPT}, {@see self::REVIEW} or {@see self::FAILED}.
     *
     * @return void
     */
    public function record( array $job, string $outcome ): void {
        $batch_id = isset( $job['batch_id'] ) ? (string) $job['batch_id'] : '';
        $post_id  = (int) ( $job['post_id'] ?? 0 );
        if ( '' === $batch_id || $post_id < 1 ) {
            return;
        }

        foreach ( (array) get_post_meta( $post_id, self::META_KEY, false ) as $row ) {
            if ( is_array( $row ) && PendingJobs::outlived( (int) ( $row['at'] ?? 0 ) ) ) {
                delete_post_meta( $post_id, self::META_KEY, $row );
            }
        }

        add_post_meta(
            $post_id,
            self::META_KEY,
            array(
                'batch_id' => $batch_id,
                'status'   => $outcome,
                'at'       => time(),
            )
        );
    }

    /**
     * Progress of each of a user's batches, oldest first.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<int, array{batch_id: string, kind: string, active: bool, total: int, completed: int, content_kept: int, failed: int, review: int, cancelled: bool, cancel_message: string, post_statuses: array<int, string>}> Progress per batch, empty when none is recorded.
     */
    public function statuses( int $user_id ): array {
        $statuses = array();
        foreach ( $this->batches( $user_id ) as $batch ) {
            $statuses[] = $this->progress( $batch );
        }
        return $statuses;
    }

    /**
     * Whether any batch is recorded for a user.
     *
     * A cheap check that reads only the transient, so a screen polls the
     * progress only when there may be something to show.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return bool True when the user's batches transient is set.
     */
    public static function recorded( int $user_id ): bool {
        return (bool) get_transient( self::TRANSIENT_PREFIX . $user_id );
    }

    /**
     * Whether a user has a batch with this ID.
     *
     * @since 1.0.0
     *
     * @param int    $user_id  User ID.
     * @param string $batch_id Batch ID.
     *
     * @return bool True when the batch is recorded for the user.
     */
    public function has( int $user_id, string $batch_id ): bool {
        return isset( $this->batches( $user_id )[ $batch_id ] );
    }

    /**
     * Job IDs of one of a user's batches.
     *
     * @since 1.0.0
     *
     * @param int    $user_id  User ID.
     * @param string $batch_id Batch ID.
     *
     * @return array<int, string> Job IDs keyed by post ID, empty when the batch is not recorded.
     */
    public function jobs( int $user_id, string $batch_id ): array {
        return (array) ( $this->batches( $user_id )[ $batch_id ]['jobs'] ?? array() );
    }

    /**
     * Mark one of a user's batches cancelled.
     *
     * The user's other batches are left as they are. Stores the message that
     * tells the user what the cancel did, for the progress banner. When
     * Statute Cloud cancelled its queued jobs, the pending jobs are kept so
     * the results of jobs it had already started are still applied; the
     * cancelled jobs send no result and their pending records expire on their
     * own. When Statute Cloud could not cancel, the pending jobs are dropped
     * so results that arrive later are refused (the webhook answers 404 for
     * unknown jobs) and never change the posts.
     *
     * @since 1.0.0
     *
     * @param int    $user_id     User ID.
     * @param string $batch_id    Batch ID.
     * @param string $message     What the cancel did, shown to the user.
     * @param bool   $forget_jobs Whether to drop the batch's pending jobs.
     *
     * @return bool False when the batch is not recorded.
     */
    public function cancel( int $user_id, string $batch_id, string $message, bool $forget_jobs ): bool {
        $lock = $this->lock( $user_id );
        try {
            $batches = $this->batches( $user_id );
            if ( ! isset( $batches[ $batch_id ] ) ) {
                return false;
            }

            $batches[ $batch_id ]['cancelled']      = true;
            $batches[ $batch_id ]['cancel_message'] = $message;
            $this->save( $user_id, $batches );
        } finally {
            $this->unlock( $user_id, $lock );
        }

        if ( $forget_jobs ) {
            foreach ( (array) $batches[ $batch_id ]['jobs'] as $job_id ) {
                PendingJobs::delete( (string) $job_id );
            }
        }
        return true;
    }

    /**
     * Progress of one batch, counted from its posts' outcome rows.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $batch Batch record.
     *
     * @return array{batch_id: string, kind: string, active: bool, total: int, completed: int, content_kept: int, failed: int, review: int, cancelled: bool, cancel_message: string, post_statuses: array<int, string>} Progress.
     */
    private function progress( array $batch ): array {
        $post_ids = array_map( 'intval', (array) $batch['post_ids'] );
        update_meta_cache( 'post', $post_ids );

        $statuses = array();
        foreach ( $post_ids as $post_id ) {
            foreach ( (array) get_post_meta( $post_id, self::META_KEY, false ) as $row ) {
                if ( is_array( $row ) && ( $row['batch_id'] ?? '' ) === $batch['batch_id'] ) {
                    $statuses[ $post_id ] = (string) ( $row['status'] ?? '' );
                }
            }
        }

        $completed    = count( array_keys( $statuses, self::COMPLETED, true ) );
        $content_kept = count( array_keys( $statuses, self::CONTENT_KEPT, true ) );
        $review       = count( array_keys( $statuses, self::REVIEW, true ) );
        $failed       = count( array_keys( $statuses, self::FAILED, true ) );
        $total        = count( $post_ids );
        $cancelled    = ! empty( $batch['cancelled'] );

        return array(
            'batch_id'       => (string) $batch['batch_id'],
            'kind'           => (string) $batch['kind'],
            'active'         => ! $cancelled && ( $completed + $content_kept + $review + $failed ) < $total,
            'total'          => $total,
            'completed'      => $completed,
            'content_kept'   => $content_kept,
            'failed'         => $failed,
            'review'         => $review,
            'cancelled'      => $cancelled,
            'cancel_message' => (string) ( $batch['cancel_message'] ?? '' ),
            'post_statuses'  => $statuses,
        );
    }

    /**
     * The user's batch records still within the pending-job lifetime and queued since the last disconnect.
     *
     * Entries that are not a batch record are left out, so a stored value
     * of another shape reads as no batches.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return array<string, array<string, mixed>> Batches keyed by batch ID, oldest first.
     */
    private function batches( int $user_id ): array {
        $stored  = get_transient( self::TRANSIENT_PREFIX . $user_id );
        $batches = array();
        foreach ( is_array( $stored ) ? $stored : array() as $batch ) {
            if (
                is_array( $batch )
                && ! empty( $batch['batch_id'] )
                && isset( $batch['post_ids'], $batch['kind'], $batch['jobs'], $batch['queued_at'] )
                && ! PendingJobs::outlived( (int) $batch['queued_at'] )
                && ConnectionStamp::matches( $batch )
            ) {
                $batches[ (string) $batch['batch_id'] ] = $batch;
            }
        }
        return $batches;
    }

    /**
     * Store the user's batches for as long as a pending job.
     *
     * @since 1.0.0
     *
     * @param int                                 $user_id User ID.
     * @param array<string, array<string, mixed>> $batches Batches keyed by batch ID.
     *
     * @return void
     */
    private function save( int $user_id, array $batches ): void {
        set_transient( self::TRANSIENT_PREFIX . $user_id, $batches, PendingJobs::ttl() );
    }

    /**
     * Wait for the lock on a user's batches.
     *
     * Retries until the lock is free; a lock left by a request that died is
     * taken over once stale, which happens within the wait. Should the wait
     * still end without it, the caller writes anyway rather than drop the
     * change.
     *
     * Once the wait ends, this request's cached copy of the batches is
     * dropped, so the caller reads what other requests wrote meanwhile. A
     * cancel reads the batches before it asks Statute Cloud, and without an
     * external object cache WordPress would answer the read under the lock
     * from that earlier copy, so a batch started during the cancel call
     * would be lost.
     *
     * @since 1.0.0
     *
     * @param int $user_id User ID.
     *
     * @return string|null Token of the lock this request holds, or null when it could not be taken within the wait.
     */
    private function lock( int $user_id ): ?string {
        $deadline = microtime( true ) + self::LOCK_WAIT;
        do {
            $token = OptionLock::acquire( self::LOCK_PREFIX . $user_id, self::LOCK_STALE_AFTER );
            if ( null !== $token ) {
                break;
            }
            usleep( 50000 );
        } while ( microtime( true ) < $deadline );

        // With an external object cache the transient is read from that shared cache, so only the options cache is dropped.
        if ( ! wp_using_ext_object_cache() ) {
            wp_cache_delete( 'notoptions', 'options' );
            wp_cache_delete( '_transient_' . self::TRANSIENT_PREFIX . $user_id, 'options' );
            wp_cache_delete( '_transient_timeout_' . self::TRANSIENT_PREFIX . $user_id, 'options' );
        }

        return $token;
    }

    /**
     * Release the lock on a user's batches.
     *
     * @since 1.0.0
     *
     * @param int         $user_id User ID.
     * @param string|null $token   Token from {@see self::lock()}; null when the lock was not taken.
     *
     * @return void
     */
    private function unlock( int $user_id, ?string $token ): void {
        if ( null !== $token ) {
            OptionLock::release( self::LOCK_PREFIX . $user_id, $token );
        }
    }
}
