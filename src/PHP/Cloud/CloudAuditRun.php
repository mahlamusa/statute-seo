<?php
/**
 * Site-level cloud audit run state.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the latest site-level cloud audit the Site Auditor started.
 *
 * Stores the job ID, when it started and, when Statute Cloud reports that the
 * job failed, the failure message. The result itself is stored by the cloud
 * audit webhook handler; this record only tells the Site Auditor whether the
 * latest run is still waiting, finished or failed.
 *
 * @since 1.0.0
 */
class CloudAuditRun {

    /**
     * Option holding the latest run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION_KEY = 'statute_seo_cloud_audit_run';

    /**
     * Job type the cloud audit webhook carries.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const JOB_TYPE = 'cloud_audit';

    /**
     * The latest run.
     *
     * @since 1.0.0
     *
     * @return array{job_id: string, started_at: string, error: string} Run; job_id is empty when no run was started.
     */
    public function get(): array {
        $run = get_option( self::OPTION_KEY, array() );
        $run = is_array( $run ) ? $run : array();

        return array(
            'job_id'     => isset( $run['job_id'] ) ? (string) $run['job_id'] : '',
            'started_at' => isset( $run['started_at'] ) ? (string) $run['started_at'] : '',
            'error'      => isset( $run['error'] ) ? (string) $run['error'] : '',
        );
    }

    /**
     * Record a newly submitted run.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID Statute Cloud returned.
     *
     * @return void
     */
    public function begin( string $job_id ): void {
        update_option(
            self::OPTION_KEY,
            array(
                'job_id'     => $job_id,
                'started_at' => current_time( 'mysql', true ),
                'error'      => '',
            ),
            false
        );
    }

    /**
     * Record that the latest run failed.
     *
     * Ignored when the failed job is not the latest run.
     *
     * @since 1.0.0
     *
     * @param string $job_id  Job ID that failed.
     * @param string $message Failure message from Statute Cloud.
     *
     * @return void
     */
    public function fail( string $job_id, string $message ): void {
        $run = $this->get();
        if ( '' === $job_id || $run['job_id'] !== $job_id ) {
            return;
        }

        $run['error'] = '' !== $message ? $message : __( 'The cloud audit failed.', 'statute-seo' );
        update_option( self::OPTION_KEY, $run, false );
    }

    /**
     * Record a site-level cloud audit failure webhook.
     *
     * Hooked to `statute_seo_cloud_job_failed`.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID that failed.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Failure payload with an `error` entry.
     *
     * @return void
     */
    public static function on_job_failed( $job_id, $job, $payload ): void {
        if ( ! is_array( $job ) || self::JOB_TYPE !== ( $job['type'] ?? '' ) || 0 !== (int) ( $job['post_id'] ?? 0 ) ) {
            return;
        }

        $message = is_array( $payload ) && isset( $payload['error']['message'] ) ? (string) $payload['error']['message'] : '';
        ( new self() )->fail( (string) $job_id, $message );
    }
}
