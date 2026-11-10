<?php
/**
 * Late-result guard for per-user cloud job records.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a finished cloud job may write a user's latest-run record.
 *
 * Tools that keep one record per user (the keyword research tool and the
 * content brief tool) must not let a late webhook overwrite a newer run.
 *
 * @since 1.0.0
 */
final class UserJobGuard {

    /**
     * Whether a job may write the user's record.
     *
     * A job may not overwrite a newer run: one still pending, or one saved
     * after this job was submitted.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $current The user's stored record (carries `job_id`, `status` and `updated_at`).
     * @param string               $job_id  Job ID.
     * @param array<string, mixed> $job     Pending job record (carries `submitted_at`).
     *
     * @return bool True when the record belongs to this job or predates it.
     */
    public static function is_current( array $current, string $job_id, array $job ): bool {
        if ( '' === $current['job_id'] || $current['job_id'] === $job_id ) {
            return true;
        }

        return 'pending' !== $current['status'] && $current['updated_at'] <= (int) ( $job['submitted_at'] ?? 0 );
    }
}
