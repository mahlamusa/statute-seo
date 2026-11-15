<?php
/**
 * Statute Cloud social image job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Cloud\OgImage\OgImageService;

defined( 'ABSPATH' ) || exit;

/**
 * Handles social image render webhooks from Statute Cloud.
 *
 * A finished render (`result.url`) is saved into the Media Library by
 * {@see OgImageService::complete_job()}; a failure webhook (`error.code`)
 * marks the post's render failed with the message of its code.
 *
 * @since 1.0.0
 */
final class OgImageJobHandler {

    /**
     * Register the job-failure listener.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register_hooks(): void {
        add_action( 'statute_seo_cloud_job_failed', array( self::class, 'failed' ), 10, 3 );
    }

    /**
     * Save a finished render.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID.
     * @param int                  $post_id Post the image is for.
     * @param array<string, mixed> $result  Webhook result (`url`, `width`, `height`).
     *
     * @return bool False when the image could not be saved.
     */
    public static function handle( string $job_id, int $post_id, array $result ): bool {
        return OgImageService::make()->complete_job( $job_id, $post_id, isset( $result['url'] ) && is_string( $result['url'] ) ? $result['url'] : '' );
    }

    /**
     * Mark a post's render failed when its job failed.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Failed job ID.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Failure payload (`error.code`).
     *
     * @return void
     */
    public static function failed( string $job_id, array $job, array $payload ): void {
        if ( OgImageService::JOB_TYPE !== ( $job['type'] ?? '' ) ) {
            return;
        }

        OgImageService::make()->fail_job( $job_id, (int) ( $job['post_id'] ?? 0 ), (string) ( $payload['error']['code'] ?? '' ) );
    }
}
