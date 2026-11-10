<?php
/**
 * Bulk optimize orchestration service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Plugin;
use StatuteSeo\REST\ContentController;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shared orchestration for queueing Statute Cloud bulk content-optimization jobs.
 *
 * Used by the REST endpoint ({@see ContentController::bulk_optimize()}) and the
 * admin list-table bulk action so both batch posts the same way.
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
     * Queue a Statute Cloud bulk-optimize job and record progress state.
     *
     * Runs the same per-post pipeline as single optimize
     * ({@see OptimizeService::prepare()}) for each post, skips posts with no
     * failing AI-fixable metric or over the size limits, and caps the batch at {@see self::MAX_POSTS}.
     * On success records the `statute_seo_bulk_{user_id}` transient that
     * {@see ContentController::get_bulk_status()} and
     * {@see ContentController::cancel_bulk_optimize()} read.
     *
     * @since 1.0.0
     *
     * @param int[]         $post_ids Candidate post IDs.
     * @param int           $user_id  User the progress transient is keyed to.
     * @param string[]|null $groups   Scope groups to limit metrics to, or null for every group.
     *
     * @return array{job_id: string, queued: int, skipped: int, too_long: int}|WP_Error Receipt summary
     *         (skipped: nothing to optimize; too_long: over the size limits), or error.
     */
    public function queue( array $post_ids, int $user_id, ?array $groups = null ): array|WP_Error {
        $api_client = Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min.', 'statute-seo' )
            );
        }

        $optimizer = new OptimizeService();
        $posts     = array();
        $skipped   = 0;
        $too_long  = 0;
        // Statute Cloud rejects a whole batch with a repeated post ID.
        foreach ( array_unique( array_map( 'intval', $post_ids ) ) as $id ) {
            if ( count( $posts ) >= self::MAX_POSTS ) {
                break;
            }
            $id      = (int) $id;
            $post    = $id > 0 ? get_post( $id ) : null;
            $payload = $post instanceof WP_Post ? $optimizer->prepare( $post, $groups ) : null;
            if ( ! is_array( $payload ) ) {
                if ( is_wp_error( $payload ) && OptimizeService::CONTENT_TOO_LONG === $payload->get_error_code() ) {
                    ++$too_long;
                } else {
                    ++$skipped;
                }
                continue;
            }
            $posts[] = $payload;
        }

        if ( empty( $posts ) ) {
            return new WP_Error(
                'no_valid_posts',
                $too_long > 0
                    ? __( 'Nothing to optimize: the selected posts are too long to optimize with AI or already pass every check the AI can fix.', 'statute-seo' )
                    : __( 'Nothing to optimize: the selected posts already pass every check the AI can fix.', 'statute-seo' )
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
            'job_id'   => $receipt->job_id,
            'queued'   => count( $valid_ids ),
            'skipped'  => $skipped,
            'too_long' => $too_long,
        );
    }
}
