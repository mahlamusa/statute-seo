<?php
/**
 * OptimizeUnappliedJob — reports dropped optimize content edits to Statute Cloud.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Optimize\UnappliedEditsReporter;

defined( 'ABSPATH' ) || exit;

/**
 * Action Scheduler job: tell Statute Cloud that an optimize result's content
 * edits were not applied, so it refunds them.
 *
 * Queued by the optimize webhook when the post changed while the AI worked,
 * so the webhook answers Statute Cloud without waiting for this call. A
 * network or server error fails the job and the retry handler runs it again
 * later.
 *
 * @since 1.0.0
 */
class OptimizeUnappliedJob extends AbstractJob {

    /**
     * Statute Cloud job ID of the optimize result.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $job_id;

    /**
     * Post whose content edits were dropped.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $post_id;

    /**
     * Construct a job instance for dispatch, or the registration singleton without arguments.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Statute Cloud job ID of the optimize result.
     * @param int    $post_id Post whose content edits were dropped.
     */
    public function __construct( string $job_id = '', int $post_id = 0 ) {
        $this->job_id  = $job_id;
        $this->post_id = $post_id;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string Hook name.
     */
    public function get_hook(): string {
        return 'statute_seo_optimize_unapplied';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string Group name.
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_AI;
    }

    /**
     * Arguments for this job instance.
     *
     * @since 1.0.0
     *
     * @return array{0: string, 1: int} Job ID and post ID.
     */
    public function get_args(): array {
        return array( $this->job_id, $this->post_id );
    }

    /**
     * Report the dropped content edits to Statute Cloud.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Job ID and post ID from Action Scheduler.
     *
     * @return void
     * @throws JobException When Statute Cloud could not be reached or failed, so the job is retried.
     */
    public function handle( ...$args ): void {
        $job_id  = isset( $args[0] ) ? (string) $args[0] : '';
        $post_id = isset( $args[1] ) ? (int) $args[1] : 0;
        if ( '' === $job_id || $post_id < 1 ) {
            return;
        }

        UnappliedEditsReporter::create()->report( $job_id, $post_id );
    }
}
