<?php
/**
 * Statute Cloud client for image alt text jobs.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\PendingJobs;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Sends one batch of images to Statute Cloud and records a pending job per image.
 *
 * Each image's job carries the attachment as its post ID, so the webhook
 * routes the result to {@see ImageAltHandler}, plus the extra fields the
 * caller passes (who started the run and whether post content is updated).
 *
 * @since 1.0.0
 */
class ImageAltClient {

    /**
     * Cloud API client.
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
     * @param ApiClient $api Cloud API client.
     */
    public function __construct( ApiClient $api ) {
        $this->api = $api;
    }

    /**
     * Queue alt text jobs for a batch of images.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $images Image bodies built by ImageAltRequestBuilder::body().
     * @param array<string, mixed>             $job    Extra fields kept on every pending job.
     *
     * @return array<int, string>|WP_Error Job IDs keyed by attachment ID, or the cloud error.
     */
    public function queue( array $images, array $job ): array|WP_Error {
        $response = $this->api->image_alt_batch( $images );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $sent = array_map( 'intval', array_column( $images, 'attachment_id' ) );
        $jobs = array();
        foreach ( (array) ( $response['jobs'] ?? array() ) as $entry ) {
            $attachment_id = is_array( $entry ) && isset( $entry['attachment_id'] ) ? (int) $entry['attachment_id'] : 0;
            $job_id        = is_array( $entry ) && isset( $entry['job_id'] ) ? (string) $entry['job_id'] : '';
            if ( '' === $job_id || ! in_array( $attachment_id, $sent, true ) ) {
                continue;
            }

            PendingJobs::add(
                $job_id,
                array_merge(
                    $job,
                    array(
                        'post_id' => $attachment_id,
                        'type'    => ImageAltHandler::TYPE,
                    )
                )
            );
            $jobs[ $attachment_id ] = $job_id;
        }

        return $jobs;
    }
}
