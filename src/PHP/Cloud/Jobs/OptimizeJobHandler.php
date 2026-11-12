<?php
/**
 * Statute Cloud optimize job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Optimize\OptimizeResultApplier;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Services\RealtimeService;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI content optimization job callbacks from Statute Cloud.
 *
 * Delegates the work to {@see OptimizeResultApplier} (revision, block edits,
 * SEO fields, re-audit) and broadcasts the outcome to the user who started
 * the job and to the post author. When the post changed while the AI worked,
 * its content edits are not applied, and the completed status carries a
 * message that says so.
 *
 * @since 1.0.0
 */
final class OptimizeJobHandler {

    /**
     * Handle a completed AI optimization webhook result.
     *
     * The completed status carries a message when the result's content edits
     * were dropped because the post changed since the request, and an empty
     * message otherwise.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id The post that was optimized.
     * @param array<string, mixed> $result  Webhook `result` object.
     * @param array<string, mixed> $job     Pending job (content_hash, site_post_ids, user_id).
     *
     * @return bool False when the result could not be applied.
     */
    public static function handle( int $post_id, array $result, array $job ): bool {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return false;
        }

        $summary = ( new OptimizeResultApplier() )->apply( $post, $result, $job );
        if ( ! $summary['success'] ) {
            self::failed( $job, __( 'The optimized content could not be saved.', 'statute-seo' ) );
            return false;
        }

        $message = $summary['content_changed']
            ? __( 'The post changed while the AI worked, so its content changes were not applied. Only the SEO title, description and keywords were updated. Run it again to improve the content.', 'statute-seo' )
            : '';
        OptimizeStatus::set( $post_id, OptimizeStatus::COMPLETED, $message );
        self::broadcast(
            $job,
            'optimization_complete',
            array(
                'post_id' => $post_id,
                'title'   => $summary['seo_title'],
            )
        );
        return true;
    }

    /**
     * Record that an optimize job failed and tell the user who started it.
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
        self::broadcast(
            $job,
            'optimization_failed',
            array(
                'post_id' => (int) ( $job['post_id'] ?? 0 ),
                'message' => $message,
            )
        );
    }

    /**
     * Broadcast an optimize event to the user who started the job and the post author.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job   Pending job.
     * @param string               $event Event name.
     * @param array<string, mixed> $data  Event data.
     *
     * @return void
     */
    private static function broadcast( array $job, string $event, array $data ): void {
        $post_id = (int) ( $job['post_id'] ?? 0 );
        $users   = array_unique(
            array_filter(
                array(
                    (int) ( $job['user_id'] ?? 0 ),
                    $post_id > 0 ? (int) get_post_field( 'post_author', $post_id ) : 0,
                )
            )
        );
        foreach ( $users as $user_id ) {
            RealtimeService::broadcast( $user_id, $event, $data );
        }
    }
}
