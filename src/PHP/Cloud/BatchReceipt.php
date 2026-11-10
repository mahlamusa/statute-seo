<?php
/**
 * Statute Cloud batch receipt value object.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable receipt for a bulk optimize batch: one queued job per post.
 *
 * @since 1.0.0
 */
final class BatchReceipt {

    /**
     * Batch identifier on Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $batch_id;

    /**
     * Job IDs keyed by post ID.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public array $jobs;

    /**
     * Batch status (queued on creation).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $status;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string             $batch_id Batch identifier.
     * @param array<int, string> $jobs     Job IDs keyed by post ID.
     * @param string             $status   Batch status.
     */
    public function __construct( string $batch_id, array $jobs, string $status ) {
        $this->batch_id = $batch_id;
        $this->jobs     = $jobs;
        $this->status   = $status;
    }

    /**
     * Build a receipt from the bulk-optimize response body.
     *
     * Entries without a job ID, or for a post that was not sent, are dropped.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $data     Decoded response: {batch_id, jobs: [{post_id, job_id}], status}.
     * @param int[]                $post_ids Post IDs sent in the batch.
     *
     * @return self Receipt.
     */
    public static function from_response( array $data, array $post_ids ): self {
        $jobs = array();
        foreach ( (array) ( $data['jobs'] ?? array() ) as $job ) {
            $post_id = is_array( $job ) && isset( $job['post_id'] ) ? (int) $job['post_id'] : 0;
            $job_id  = is_array( $job ) && isset( $job['job_id'] ) ? (string) $job['job_id'] : '';
            if ( '' !== $job_id && in_array( $post_id, $post_ids, true ) ) {
                $jobs[ $post_id ] = $job_id;
            }
        }

        return new self(
            isset( $data['batch_id'] ) ? (string) $data['batch_id'] : '',
            $jobs,
            isset( $data['status'] ) ? (string) $data['status'] : 'queued'
        );
    }
}
