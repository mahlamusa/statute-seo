<?php
/**
 * The job status ability.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\Support\JobRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Describes `statute-seo/get-job-status`, which reports the progress and
 * result of any job a start ability returned.
 *
 * Any logged-in user may run it, so the permission callback only checks the
 * `read` capability. Ownership and access are checked when it runs: a job
 * started by another user answers `job_not_found` unless the user has
 * `manage_options`, and so does a job whose starting ability the user may
 * no longer run with the input it was started with, because WordPress hides
 * the error a permission callback returns. A job started for a post that was
 * then deleted for good is therefore not found for anyone, as nobody may
 * edit that post any more.
 *
 * @since 1.0.0
 */
class JobAbilities implements AbilityProvider {

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array {
        return array(
            new AbilityDefinition(
                'statute-seo/get-job-status',
                __( 'Get job status', 'statute-seo' ),
                __( 'Reports the status of a long-running Statute SEO job, such as a site audit or a bulk optimization, from the job_id its start ability returned. Status is queued, running, complete, failed or cancelled; progress counts done and total items when known; result holds the final result once complete. Jobs can be read for 7 days, by the user who started them or an administrator, while that user may still run the ability that started them.', 'statute-seo' ),
                array(
                    'type'       => 'object',
                    'required'   => array( 'job_id' ),
                    'properties' => array(
                        'job_id' => array(
                            'type'        => 'string',
                            'minLength'   => 36,
                            'maxLength'   => 36,
                            'description' => __( 'The job_id a Statute SEO start ability returned.', 'statute-seo' ),
                        ),
                    ),
                ),
                array(
                    'type'       => 'object',
                    'required'   => array( 'job_id', 'type', 'status', 'progress', 'result', 'started_at' ),
                    'properties' => array(
                        'job_id'     => array( 'type' => 'string' ),
                        'type'       => array( 'type' => 'string' ),
                        'status'     => array(
                            'type' => 'string',
                            'enum' => JobRegistry::STATUSES,
                        ),
                        'progress'   => array(
                            'type'       => array( 'object', 'null' ),
                            'properties' => array(
                                'done'  => array( 'type' => 'integer' ),
                                'total' => array( 'type' => 'integer' ),
                            ),
                        ),
                        'result'     => array( 'type' => array( 'object', 'array', 'null' ) ),
                        'started_at' => array(
                            'type'   => 'string',
                            'format' => 'date-time',
                        ),
                    ),
                ),
                AbilityDefinition::READ,
                static function (): bool {
                    return current_user_can( 'read' );
                },
                static function ( array $input ) use ( $jobs ) {
                    $status = $jobs->status( (string) $input['job_id'] );

                    return is_wp_error( $status ) ? $status : AbilityOutcome::of( $status );
                }
            ),
        );
    }
}
