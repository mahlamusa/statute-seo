<?php
/**
 * Statute Cloud optimize job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Optimize\OptimizeResultApplier;
use StatuteSeo\Services\RealtimeService;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI content optimization job callbacks from Statute Cloud.
 *
 * Delegates the work to {@see OptimizeResultApplier} (revision, block edits,
 * SEO fields, re-audit) and broadcasts a live update to the post author.
 *
 * @since 1.0.0
 */
final class OptimizeJobHandler {

    /**
     * Handle a completed AI optimization webhook result.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post that was optimized.
     * @param array<string, mixed> $result       Webhook `result` object.
     * @param string               $content_hash Hash of the content the request was built from.
     *
     * @return void
     */
    public static function handle( int $post_id, array $result, string $content_hash ): void {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return;
        }

        $summary = ( new OptimizeResultApplier() )->apply( $post, $result, $content_hash );

        $author_id = (int) $post->post_author;
        if ( $author_id > 0 ) {
            RealtimeService::broadcast(
                $author_id,
                'optimization_complete',
                array(
                    'post_id' => $post_id,
                    'title'   => $summary['seo_title'],
                )
            );
        }
    }
}
