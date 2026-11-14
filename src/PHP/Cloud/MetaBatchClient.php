<?php
/**
 * Statute Cloud client for bulk titles and descriptions.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Jobs\BulkMetaHandler;
use StatuteSeo\Writing\VoicePreferences;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Submits a generate-meta batch (`POST /v1/jobs/generate-meta/batch`) and
 * records one pending job per post for the webhook.
 *
 * The voice preferences go once at the top level of the batch, not per post.
 * Each pending job carries the batch ID, the user who started it and the
 * fields to fill, so its webhook ({@see BulkMetaHandler}) knows what to apply
 * or offer for review and updates that user's batch progress. Posts the
 * cloud reports as failed on submission get no webhook and are left out.
 * Each job is also remembered as the post's latest bulk titles and
 * descriptions job, so a second run skips the post while the job still runs.
 *
 * @since 1.0.0
 */
class MetaBatchClient {

    /**
     * Jobs endpoint, under /v1/jobs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ENDPOINT = 'generate-meta/batch';

    /**
     * Statute Cloud client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api Statute Cloud client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Submit a batch and record its pending jobs.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $posts   Batch entries built by BulkMetaRequestBuilder.
     * @param array<int, string[]>             $fields  Field keys to fill, keyed by post ID.
     * @param int                              $user_id User who started the batch.
     *
     * @return BatchReceipt|WP_Error Receipt of the queued jobs, or error.
     */
    public function submit( array $posts, array $fields, int $user_id ): BatchReceipt|WP_Error {
        $response = $this->api->post_batch_job(
            self::ENDPOINT,
            array(
                'posts'       => array_values( $posts ),
                'preferences' => VoicePreferences::read(),
            )
        );
        if ( is_wp_error( $response ) ) {
            return $this->not_deployed( $response ) ? $this->unavailable() : $response;
        }

        $response['jobs'] = array_values(
            array_filter(
                (array) ( $response['jobs'] ?? array() ),
                static function ( $job ): bool {
                    return is_array( $job ) && empty( $job['failed'] );
                }
            )
        );
        $receipt          = BatchReceipt::from_response( $response, array_map( 'intval', array_column( $posts, 'post_id' ) ) );
        if ( '' === $receipt->batch_id || empty( $receipt->jobs ) ) {
            return new WP_Error( 'batch_failed', __( 'Statute Cloud could not queue any of the posts. Try again later.', 'statute-seo' ) );
        }

        $hashes = array_column( $posts, 'content_hash', 'post_id' );
        foreach ( $receipt->jobs as $post_id => $job_id ) {
            PendingJobs::add(
                $job_id,
                array(
                    'post_id'  => $post_id,
                    'type'     => BulkMetaHandler::TYPE,
                    'batch_id' => $receipt->batch_id,
                    'user_id'  => $user_id,
                    'fields'   => $fields[ $post_id ] ?? array(),
                )
            );
            LatestPostJob::remember( $post_id, BulkMetaHandler::TYPE, $job_id, (string) $hashes[ $post_id ] );
        }

        return $receipt;
    }

    /**
     * Whether an error means Statute Cloud does not offer the endpoint yet.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the request.
     *
     * @return bool True for a 404 or 405 answer.
     */
    private function not_deployed( WP_Error $error ): bool {
        $data = $error->get_error_data();
        return is_array( $data ) && in_array( (int) ( $data['status'] ?? 0 ), array( 404, 405 ), true );
    }

    /**
     * Error for a Statute Cloud that does not offer bulk titles and descriptions yet.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error with HTTP status 501.
     */
    private function unavailable(): WP_Error {
        return new WP_Error(
            'not_available',
            __( 'Bulk titles and descriptions are not available on Statute Cloud yet.', 'statute-seo' ),
            array( 'status' => 501 )
        );
    }
}
