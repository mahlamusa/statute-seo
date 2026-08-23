<?php
/**
 * Bulk optimize orchestration service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Plugin;
use StatuteSeo\Utils\Sanitizer;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shared orchestration for queueing Statute Cloud content-optimization jobs.
 *
 * Single source of truth for building the per-post context the cloud requires
 * and for dispatching a bulk job, so the REST endpoint
 * ({@see \StatuteSeo\REST\ContentController::bulk_optimize()}) and the admin
 * list-table bulk action ({@see \StatuteSeo\Admin\BulkActions}) stay in lockstep
 * with the cloud contract.
 *
 * @since 1.0.0
 */
class BulkOptimizeService {

    /**
     * Maximum posts accepted in a single bulk-optimize request.
     *
     * Matches the cloud's `ai.jobs.bulk_optimize.max_posts` cap (default 50);
     * the cloud rejects larger batches with `400 too_many_posts`, so we slice
     * client-side to stay within the contract.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_POSTS = 50;

    /**
     * Build the per-post context the cloud optimize endpoints expect.
     *
     * The cloud requires `content` (string, min:1) and accepts an optional
     * `title` and `focus_keywords` array (capped at 50). Shared by single and
     * bulk optimize so both send an identical per-post shape.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post to build context for.
     *
     * @return array<string, mixed> Context payload (title, content, focus_keywords).
     */
    public function build_context( WP_Post $post ): array {
        $context = array(
            'title'   => $post->post_title,
            'content' => (string) $post->post_content,
        );

        $keywords = Sanitizer::string_list( get_post_meta( $post->ID, '_statute_seo_focus_keywords', true ), 50 );
        if ( ! empty( $keywords ) ) {
            $context['focus_keywords'] = $keywords;
        }

        return $context;
    }

    /**
     * Queue a Statute Cloud bulk-optimize job and record progress state.
     *
     * Skips posts with no content (the cloud requires a non-empty body) and
     * caps the batch at {@see self::MAX_POSTS}. On success records the
     * `statute_seo_bulk_{user_id}` transient that
     * {@see \StatuteSeo\REST\ContentController::get_bulk_status()} and
     * {@see \StatuteSeo\REST\ContentController::cancel_bulk_optimize()} read.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Candidate post IDs.
     * @param int   $user_id  User the progress transient is keyed to.
     *
     * @return array{job_id: string, queued: int}|WP_Error Receipt summary, or error.
     */
    public function queue( array $post_ids, int $user_id ): array|WP_Error {
        $api_client = Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min.', 'statute-seo' )
            );
        }

        // Build the per-post payload the cloud requires (post_id + content);
        // skip posts with no content and cap at the cloud's batch limit.
        $posts = array();
        foreach ( $post_ids as $id ) {
            $id   = (int) $id;
            $post = $id > 0 ? get_post( $id ) : null;
            if ( ! $post || '' === trim( (string) $post->post_content ) ) {
                continue;
            }
            $posts[] = array( 'post_id' => $id ) + $this->build_context( $post );
            if ( count( $posts ) >= self::MAX_POSTS ) {
                break;
            }
        }

        if ( empty( $posts ) ) {
            return new WP_Error(
                'no_valid_posts',
                __( 'No posts with content to optimize.', 'statute-seo' )
            );
        }

        $valid_ids = array_column( $posts, 'post_id' );

        $receipt = $api_client->bulk_optimize( $posts );
        if ( is_wp_error( $receipt ) ) {
            return $receipt;
        }

        // Record the operation so get_bulk_status()/cancel_bulk_optimize() can
        // report progress and accept a cancel. Progress is recomputed there
        // from each post's _statute_seo_last_optimization timestamp.
        set_transient(
            'statute_seo_bulk_' . $user_id,
            array(
                'total'         => count( $valid_ids ),
                'completed'     => 0,
                'failed'        => 0,
                'cancelled'     => false,
                'post_ids'      => $valid_ids,
                'post_statuses' => array(),
                'started_at'    => current_time( 'mysql' ),
                'job_id'        => $receipt->job_id,
            ),
            HOUR_IN_SECONDS
        );

        return array(
            'job_id' => $receipt->job_id,
            'queued' => count( $valid_ids ),
        );
    }
}
