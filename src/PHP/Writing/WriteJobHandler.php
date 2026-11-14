<?php
/**
 * Background writing job handler.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the result of a background writing job to the history of the user who started it.
 *
 * Follows the other job handlers: the user and the run come from the pending
 * job record, never from the webhook payload, and the webhook receiver calls
 * {@see self::handle()} for a completed job while the failure hook calls
 * {@see self::failed()}. The run is saved under the job ID, which is what the
 * panel polls for. The result payload is `{ run_id, action, tier, model_family, text, words, credits, stopped }`.
 *
 * @since 1.0.0
 */
final class WriteJobHandler {

    /**
     * Save a completed job.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job    Pending job record (user_id, job_id, post_id, kind, tool, voice_id, language, tier, input).
     * @param array<string, mixed> $result Unwrapped webhook result.
     *
     * @return bool False when the job has no user or the run could not be saved.
     */
    public static function handle( array $job, array $result ): bool {
        return self::save(
            $job,
            array(
                'output'  => $result['text'] ?? '',
                'words'   => $result['words'] ?? 0,
                'credits' => $result['credits'] ?? 0,
                'status'  => 'done',
            )
        );
    }

    /**
     * Save a failed job so the panel stops waiting for it, hooked to `statute_seo_cloud_job_failed`.
     *
     * Statute Cloud releases the credits of a job it fails, so the run keeps
     * no output and no credits.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job that failed.
     * @param array<string, mixed> $job     Pending job record.
     *
     * @return void
     */
    public static function failed( string $job_id, array $job ): void {
        if ( TicketClient::JOB_TYPE !== ( $job['type'] ?? '' ) ) {
            return;
        }

        // A run that already finished keeps its text when a late failure notice arrives.
        if ( null !== ( new HistoryRepository() )->find_by_cloud_run_id( (int) ( $job['user_id'] ?? 0 ), $job_id ) ) {
            return;
        }

        self::save(
            array_merge( $job, array( 'job_id' => $job_id ) ),
            array( 'status' => 'failed' )
        );
    }

    /**
     * Save a run for the user on a pending job.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job Pending job record.
     * @param array<string, mixed> $run Run fields from the result, plus the status.
     *
     * @return bool False when the job has no user or the run could not be saved.
     */
    private static function save( array $job, array $run ): bool {
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( $user_id < 1 ) {
            return false;
        }

        $record = array_merge(
            $run,
            array(
                'cloud_run_id' => (string) ( $job['job_id'] ?? '' ),
                'kind'         => $job['kind'] ?? 'tool',
                'tool'         => $job['tool'] ?? '',
                'post_id'      => $job['post_id'] ?? 0,
                'voice_id'     => $job['voice_id'] ?? '',
                'language'     => $job['language'] ?? '',
                'tier'         => $job['tier'] ?? '',
                'input'        => $job['input'] ?? array(),
            )
        );

        return 0 !== ( new HistoryRepository() )->save( ( new RunSanitizer() )->clean( $record, $user_id ) );
    }
}
