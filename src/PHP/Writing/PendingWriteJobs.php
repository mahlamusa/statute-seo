<?php
/**
 * Pending background writing jobs per user.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers which background writing jobs each user started, so they can be dropped.
 *
 * A pending job is stored under its job ID only (see {@see PendingJobs}),
 * which cannot be looked up by user and holds the run's input until the
 * webhook arrives. The job IDs a user started are kept in their user meta
 * for as long as a pending job lives, so the personal data eraser can drop
 * the user's pending jobs: their input is erased and a webhook that arrives
 * later finds no job and cannot save a run for the erased user.
 *
 * @since 1.0.0
 */
final class PendingWriteJobs {

    /**
     * User meta key holding the job IDs, each with the time it was started.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_pending_write_jobs';

    /**
     * Remember a job a user started.
     *
     * Jobs older than the pending-job lifetime are forgotten at the same
     * time, so the list stays short.
     *
     * @since 1.0.0
     *
     * @param int    $user_id User who started the job.
     * @param string $job_id  Job ID.
     *
     * @return void
     */
    public static function track( int $user_id, string $job_id ): void {
        if ( $user_id < 1 || '' === $job_id ) {
            return;
        }

        $now  = time();
        $jobs = array();
        foreach ( self::of( $user_id ) as $id => $started ) {
            if ( $now - $started <= PendingJobs::ttl() ) {
                $jobs[ $id ] = $started;
            }
        }
        $jobs[ $job_id ] = $now;

        update_user_meta( $user_id, self::META_KEY, $jobs );
    }

    /**
     * Drop every pending job a user started.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     *
     * @return int Jobs that were still pending and are now dropped.
     */
    public static function drop_for_user( int $user_id ): int {
        $dropped = 0;
        foreach ( array_keys( self::of( $user_id ) ) as $job_id ) {
            $job = PendingJobs::get( (string) $job_id );
            if ( null !== $job && TicketClient::JOB_TYPE === ( $job['type'] ?? '' ) && (int) ( $job['user_id'] ?? 0 ) === $user_id ) {
                ++$dropped;
            }
            PendingJobs::delete( (string) $job_id );
        }
        delete_user_meta( $user_id, self::META_KEY );

        return $dropped;
    }

    /**
     * The jobs a user started.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     *
     * @return array<string, int> Start time by job ID.
     */
    private static function of( int $user_id ): array {
        $jobs = get_user_meta( $user_id, self::META_KEY, true );

        return is_array( $jobs ) ? array_map( 'intval', $jobs ) : array();
    }
}
