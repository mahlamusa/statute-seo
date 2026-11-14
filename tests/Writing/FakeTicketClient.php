<?php
/**
 * Fake writing ticket client for tests.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use StatuteSeo\Writing\TicketClient;
use WP_Error;

/**
 * A ticket client that answers from the test instead of calling Statute Cloud.
 *
 * Set `$ticket` or `$job` to the answer (an array, or a WP_Error to simulate a
 * cloud error); every call is recorded in `$calls`. Shared with the other
 * Content AI features' controller tests.
 *
 * @since 1.0.0
 */
class FakeTicketClient extends TicketClient {

    /**
     * What create_ticket() answers.
     *
     * @var array<string, mixed>|WP_Error
     */
    public $ticket = array(
        'ticket'     => 'ticket-1',
        'stream_url' => 'https://api.statute.test/v1/write/stream',
        'expires_in' => 60,
        'run_id'     => 'run-1',
        'estimate'   => null,
    );

    /**
     * What submit_job() answers.
     *
     * @var array<string, mixed>|WP_Error
     */
    public $job = array(
        'job_id'      => 'job-1',
        'status'      => 'queued',
        'eta_seconds' => null,
    );

    /**
     * Calls made: `{ method, run, user_id }`.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $calls = array();

    /**
     * Constructor. Skips the parent: a fake has no API client.
     *
     * @return void
     */
    public function __construct() {
    }

    /**
     * Record the call and answer with the configured ticket.
     *
     * @param array<string, mixed> $run     Clean run.
     * @param int                  $user_id User who writes.
     *
     * @return array<string, mixed>|WP_Error Ticket or error.
     */
    public function create_ticket( array $run, int $user_id ): array|WP_Error {
        $this->calls[] = array(
            'method'  => 'create_ticket',
            'run'     => $run,
            'user_id' => $user_id,
        );

        return $this->ticket;
    }

    /**
     * Record the call and answer with the configured job receipt.
     *
     * @param array<string, mixed> $run     Clean run.
     * @param int                  $user_id User who writes.
     *
     * @return array<string, mixed>|WP_Error Receipt or error.
     */
    public function submit_job( array $run, int $user_id ): array|WP_Error {
        $this->calls[] = array(
            'method'  => 'submit_job',
            'run'     => $run,
            'user_id' => $user_id,
        );

        return $this->job;
    }
}
