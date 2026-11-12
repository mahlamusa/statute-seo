<?php
/**
 * Statute Cloud optimize job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\OptimizeUnappliedJob;
use StatuteSeo\Optimize\OptimizeResultApplier;
use StatuteSeo\Optimize\OptimizeStatus;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI content optimization job callbacks from Statute Cloud.
 *
 * Delegates the work to {@see OptimizeResultApplier} (revision, block edits,
 * SEO fields, re-audit) and records the outcome in the post's optimize
 * status. When the post changed while the AI worked,
 * its content edits are not applied, the completed status carries a
 * message that says so, and a background job reports the dropped edits to
 * Statute Cloud for a refund.
 *
 * @since 1.0.0
 */
final class OptimizeJobHandler {

    /**
     * Handle a completed AI optimization webhook result.
     *
     * The completed status carries a message when the result's content edits
     * were dropped because the post changed since the request, and an empty
     * message otherwise. Dropped edits are reported to Statute Cloud from a
     * queued job, so the webhook answers without waiting for that call.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Statute Cloud job ID of the result.
     * @param int                  $post_id The post that was optimized.
     * @param array<string, mixed> $result  Webhook `result` object.
     * @param array<string, mixed> $job     Pending job (content_hash, site_post_ids, user_id).
     *
     * @return bool False when the result could not be applied.
     */
    public static function handle( string $job_id, int $post_id, array $result, array $job ): bool {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return false;
        }

        $summary = ( new OptimizeResultApplier() )->apply( $post, $result, $job );
        if ( ! $summary['success'] ) {
            self::failed( $job, __( 'The optimized content could not be saved.', 'statute-seo' ) );
            return false;
        }

        if ( $summary['content_changed'] ) {
            OptimizeStatus::content_kept( $post_id, $job_id );
            JobDispatcher::async( new OptimizeUnappliedJob( $job_id, $post_id ) );
        } else {
            OptimizeStatus::set( $post_id, OptimizeStatus::COMPLETED );
        }
        return true;
    }

    /**
     * Record that an optimize job failed, with the reason the post's optimize status shows.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job.
     * @param string               $message Why it failed.
     *
     * @return void
     */
    public static function failed( array $job, string $message ): void {
        OptimizeStatus::set( (int) ( $job['post_id'] ?? 0 ), OptimizeStatus::FAILED, $message );
    }
}
