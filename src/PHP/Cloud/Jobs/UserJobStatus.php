<?php
/**
 * Read-time status of per-user cloud job records.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Reports a user's pending run as failed once its pending job is gone.
 *
 * Tools that keep one record per user (the keyword research tool and the
 * content brief tool) only leave `pending` when their webhook arrives. Once
 * the pending job has expired or been evicted, a late webhook is refused and
 * no result can arrive, so the run is presented as failed instead of waiting
 * for good. The stored record is left as is, so {@see UserJobGuard} keeps
 * reading the real stored status.
 *
 * @since 1.0.0
 */
final class UserJobStatus {

    /**
     * The record as the user should see it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $record The user's stored record (carries `status`, `job_id` and `message`).
     *
     * @return array<string, mixed> The record, with status `failed` and a message when it is pending on a job that is gone.
     */
    public static function present( array $record ): array {
        if ( 'pending' !== $record['status'] || '' === $record['job_id'] || null !== PendingJobs::get( $record['job_id'] ) ) {
            return $record;
        }

        $record['status']  = 'failed';
        $record['message'] = __( 'Statute Cloud did not return a result. Try again.', 'statute-seo' );

        return $record;
    }
}
