<?php
/**
 * Pending Statute Cloud job store.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Stores each queued Statute Cloud job under its own key until its webhook arrives.
 *
 * One record per job (a transient keyed by job ID) instead of one shared
 * option, so parallel webhooks, cancels and new submissions never overwrite
 * each other. Records expire on their own after the pending-job TTL, which
 * replaces the old pruning pass. Each record keeps the connection stamp it
 * was queued under, and a record from before the last disconnect reads as
 * unknown, because its result was refused while the site was disconnected.
 *
 * @since 1.0.0
 */
final class PendingJobs {

    /**
     * Transient key prefix, followed by the job ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREFIX = 'statute_seo_job_';

    /**
     * Default lifetime of a pending job (seconds), filterable via `statute_seo_pending_job_ttl`.
     *
     * Statute Connect fails a job that is still queued after three hours and
     * retries a result webhook for about seven hours after the first attempt.
     * Twelve hours covers both with room to spare, so a result Connect can
     * still deliver (and has charged for) is never refused as an unknown job.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TTL = 12 * HOUR_IN_SECONDS;

    /**
     * How long a queued job waits for its webhook before it is forgotten.
     *
     * Also used by the bulk progress banner so a batch lasts as long as its jobs.
     *
     * @since 1.0.0
     *
     * @return int Lifetime in seconds, at least one.
     */
    public static function ttl(): int {
        /**
         * Filter how long a queued job waits for its webhook before it is forgotten.
         *
         * @since 1.0.0
         *
         * @param int $ttl Lifetime in seconds.
         */
        return max( 1, (int) apply_filters( 'statute_seo_pending_job_ttl', self::TTL ) );
    }

    /**
     * Whether a job queued at the given time has outlived the pending-job lifetime.
     *
     * Its pending record is gone by then, so its webhook would be refused and
     * no result can arrive. Used by the optimize and FAQ generator statuses to
     * stop reporting such a run as still queued.
     *
     * @since 1.0.0
     *
     * @param int $queued_at Unix time the job was queued.
     *
     * @return bool True when older than the lifetime.
     */
    public static function outlived( int $queued_at ): bool {
        return time() - $queued_at > self::ttl();
    }

    /**
     * Store a pending job.
     *
     * @since 1.0.0
     *
     * @param string               $job_id Job ID from the cloud.
     * @param array<string, mixed> $record Job record (post_id, type and extras).
     *
     * @return void
     */
    public static function add( string $job_id, array $record ): void {
        if ( '' === $job_id ) {
            return;
        }

        $record['submitted_at'] = time();
        $record['connection']   = ConnectionStamp::current();
        set_transient( self::key( $job_id ), $record, self::ttl() );
    }

    /**
     * A pending job.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return array<string, mixed>|null Record, or null when unknown, expired or queued before the last disconnect.
     */
    public static function get( string $job_id ): ?array {
        $record = '' === $job_id ? false : get_transient( self::key( $job_id ) );
        return is_array( $record ) && ConnectionStamp::matches( $record ) ? $record : null;
    }

    /**
     * Forget a pending job.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return void
     */
    public static function delete( string $job_id ): void {
        if ( '' !== $job_id ) {
            delete_transient( self::key( $job_id ) );
        }
    }

    /**
     * Transient key of a job.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return string Key; an unusually long ID is hashed so the key fits the transient name limit.
     */
    public static function key( string $job_id ): string {
        return self::PREFIX . ( strlen( $job_id ) > 100 ? md5( $job_id ) : $job_id );
    }
}
