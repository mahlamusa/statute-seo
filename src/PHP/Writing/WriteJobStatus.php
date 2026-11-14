<?php
/**
 * Background writing job status.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the panel where a background writing job stands.
 *
 * A job is `pending` while its pending record exists, `done` or `failed`
 * once the webhook saved its run to the history, and `unknown` when there is
 * neither (it expired, or it belongs to another user). A user only ever sees
 * their own jobs.
 *
 * @since 1.0.0
 */
class WriteJobStatus {

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param HistoryRepository $history History repository.
     */
    public function __construct( HistoryRepository $history ) {
        $this->history = $history;
    }

    /**
     * The status of a user's job.
     *
     * @since 1.0.0
     *
     * @param int    $user_id User who started the job.
     * @param string $job_id  Job ID.
     *
     * @return array{status: string, run?: array<string, mixed>} `pending`, `unknown`, or `done` or `failed` with the saved run.
     */
    public function for_user( int $user_id, string $job_id ): array {
        $run = $this->history->find_by_cloud_run_id( $user_id, $job_id );
        if ( null !== $run ) {
            return array(
                'status' => 'failed' === $run['status'] ? 'failed' : 'done',
                'run'    => $run,
            );
        }

        $pending = PendingJobs::get( $job_id );
        if ( null !== $pending && TicketClient::JOB_TYPE === ( $pending['type'] ?? '' ) && (int) ( $pending['user_id'] ?? 0 ) === $user_id ) {
            return array( 'status' => 'pending' );
        }

        return array( 'status' => 'unknown' );
    }
}
