<?php
/**
 * The site cloud audit for AI agents.
 *
 * @package StatuteSeo\Abilities\Research
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Research;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\CloudAi\CloudFailure;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\CloudAuditRun;
use StatuteSeo\Cloud\SiteCloudAudit;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the site-level cloud audit through the service the Site Auditor
 * uses, records it as a job, and reports the job from the run the Site
 * Auditor shows.
 *
 * While a cloud audit is already running, no new one is sent or charged: the
 * job follows the running audit, as the site audit ability does. A job reads
 * `cancelled` once a newer cloud audit replaced its run.
 *
 * @since 1.0.0
 */
class CloudAuditJobs {

    /**
     * Job type of a cloud audit.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'cloud_audit';

    /**
     * Cloud audit service.
     *
     * @since 1.0.0
     *
     * @var SiteCloudAudit
     */
    private SiteCloudAudit $audit;

    /**
     * Latest run record.
     *
     * @since 1.0.0
     *
     * @var CloudAuditRun
     */
    private CloudAuditRun $run;

    /**
     * Statute Cloud error mapping.
     *
     * @since 1.0.0
     *
     * @var CloudFailure
     */
    private CloudFailure $failure;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param SiteCloudAudit $audit   Cloud audit service.
     * @param CloudAuditRun  $run     Latest run record.
     * @param CloudFailure   $failure Statute Cloud error mapping.
     * @param JobRegistry    $jobs    Job registry.
     */
    public function __construct( SiteCloudAudit $audit, CloudAuditRun $run, CloudFailure $failure, JobRegistry $jobs ) {
        $this->audit   = $audit;
        $this->run     = $run;
        $this->failure = $failure;
        $this->jobs    = $jobs;
    }

    /**
     * Start a cloud audit, or follow the one running.
     *
     * An audit is followed only once its run is recorded and waiting for
     * the result. While another request is still sending one, the latest
     * run is the previous audit, so the `cloud_audit_running` error is
     * answered instead of a job that would read that older result.
     *
     * @since 1.0.0
     *
     * @return AbilityOutcome|WP_Error The job, and whether it follows an audit already running; or the error.
     */
    public function start() {
        $state   = $this->audit->start();
        $running = is_wp_error( $state ) && SiteCloudAudit::RUNNING === $state->get_error_code() && 'pending' === $this->audit->state()['status'];
        if ( is_wp_error( $state ) && ! $running ) {
            return $this->failure->error( $state );
        }

        $job_id = $this->jobs->create( self::TYPE, $this->run->get()['job_id'], get_current_user_id() );

        return AbilityOutcome::of(
            array(
                'job_id'          => $job_id,
                'already_running' => $running,
            )
        )->with_job_id( $job_id );
    }

    /**
     * The status of a cloud audit job.
     *
     * @since 1.0.0
     *
     * @param array{ref: string} $job Job record; `ref` is the Statute Cloud job ID.
     *
     * @return array{status: string, result?: array<string, mixed>} Status, and the audit or the failure once known.
     */
    public function status( array $job ): array {
        if ( '' === $job['ref'] || $this->run->get()['job_id'] !== $job['ref'] ) {
            return array(
                'status' => 'cancelled',
                'result' => array( 'message' => __( 'A newer cloud audit replaced this one. Start the cloud audit again to follow it.', 'statute-seo' ) ),
            );
        }

        $state = $this->audit->state();
        switch ( $state['status'] ) {
            case 'completed':
                return array(
                    'status' => 'complete',
                    'result' => array( 'audit' => $state['audit'] ),
                );
            case 'pending':
                return array( 'status' => 'running' );
            default:
                return array(
                    'status' => 'failed',
                    'result' => array( 'message' => $state['message'] ),
                );
        }
    }
}
