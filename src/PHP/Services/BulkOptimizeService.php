<?php
/**
 * Bulk optimize orchestration service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shared orchestration for queueing Statute Cloud bulk content-optimization jobs.
 *
 * Used by the bulk-optimize REST endpoint and the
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
     * Statute Cloud client, or null to use the plugin's.
     *
     * @since 1.0.0
     *
     * @var ApiClient|null
     */
    private ?ApiClient $api_client;

    /**
     * Per-post optimize pipeline.
     *
     * @since 1.0.0
     *
     * @var OptimizeService
     */
    private OptimizeService $optimizer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient|null       $api_client Statute Cloud client; defaults to the plugin's.
     * @param OptimizeService|null $optimizer  Per-post optimize pipeline; defaults to a new one.
     */
    public function __construct( ?ApiClient $api_client = null, ?OptimizeService $optimizer = null ) {
        $this->api_client = $api_client;
        $this->optimizer  = $optimizer ?? new OptimizeService();
    }

    /**
     * Queue a Statute Cloud bulk-optimize job and record progress state.
     *
     * Builds each post's request from its stored audit
     * ({@see OptimizeService::prepare_stored()}), so no audit runs inline,
     * skips posts the user may not edit, posts with no failing AI-fixable
     * metric, posts over the size limits and posts whose optimize job (single
     * or bulk) is still running or still being sent by an overlapping request
     * ({@see PostJobClaims}), so they are not paid for twice, and only
     * considers the first {@see self::MAX_POSTS} unique IDs, the window the
     * optimize scope modal previews and prices, so a skipped post never pulls
     * in one the modal did not price. A post with no stored audit yet is not
     * sent: a background audit is queued for it so a later run can include it.
     * On success marks each queued post's {@see OptimizeStatus} as queued, as
     * single optimize does, so an editor open on the post watches the run,
     * and records the batch with {@see BulkProgress}, which the bulk status
     * and cancel endpoints read.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids       Candidate post IDs.
     * @param int      $user_id        User the batch progress is recorded for.
     * @param string[] $groups         Scope groups the user chose.
     * @param bool     $featured_image Whether to set missing featured images once results are applied.
     *
     * @return array{batch_id: string, queued: int, skipped: int, too_long: int, in_progress: int, not_audited: int}|WP_Error
     *         Batch summary (skipped: not editable, password protected or nothing to optimize; too_long: over the size
     *         limits; in_progress: an optimize job is still running or being sent; not_audited: no stored audit yet, a background audit
     *         was queued), or error.
     */
    public function queue( array $post_ids, int $user_id, array $groups, bool $featured_image = false ): array|WP_Error {
        return $this->queue_with_outcomes( $post_ids, $user_id, $groups, $featured_image )['result'];
    }

    /**
     * Queue a batch as {@see self::queue()} does, and name the outcome of each post.
     *
     * The outcome of a post is `queued`, or why it was not: `not_editable`
     * (missing or not editable by the user), `nothing_to_fix` (password
     * protected or nothing the AI can fix), `too_long`, `in_progress`,
     * `not_audited` or `failed` (the cloud took no job for it). Posts past
     * {@see self::MAX_POSTS} are not named; a run refused before the posts
     * were read names none.
     *
     * @since 1.0.0
     *
     * @param int[]    $post_ids       Candidate post IDs.
     * @param int      $user_id        User the batch progress is recorded for.
     * @param string[] $groups         Scope groups the user chose.
     * @param bool     $featured_image Whether to set missing featured images once results are applied.
     *
     * @return array{result: array{batch_id: string, queued: int, skipped: int, too_long: int, in_progress: int, not_audited: int}|WP_Error, outcomes: array<int, string>}
     *         What {@see self::queue()} returns, and the outcome by post ID in the order the posts were named.
     */
    public function queue_with_outcomes( array $post_ids, int $user_id, array $groups, bool $featured_image ): array {
        $outcomes = array();
        if ( empty( $groups ) ) {
            return array(
                'result'   => OptimizeService::no_scope_error(),
                'outcomes' => $outcomes,
            );
        }

        $api_client = $this->api_client ?? Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return array(
                'result'   => ApiClient::unreachable_error(),
                'outcomes' => $outcomes,
            );
        }

        // Each post is claimed before its running-job check, so an overlapping run never sends it too.
        $claims = new PostJobClaims( 'optimize' );
        try {
            $posts       = array();
            $jobs        = array();
            $skipped     = 0;
            $too_long    = 0;
            $in_progress = 0;
            $not_audited = 0;
            // Statute Cloud rejects a whole batch with a repeated post ID. Only the
            // first MAX_POSTS are considered, the posts the scope modal priced.
            foreach ( array_slice( array_unique( array_map( 'intval', $post_ids ) ), 0, self::MAX_POSTS ) as $id ) {
                $id       = (int) $id;
                $post     = $id > 0 ? get_post( $id ) : null;
                $editable = $post instanceof WP_Post && current_user_can( 'edit_post', $id );
                if ( $editable && ! $claims->claim( $id ) ) {
                    ++$in_progress;
                    $outcomes[ $id ] = 'in_progress';
                    continue;
                }
                $payload = $editable ? $this->optimizer->prepare_stored( $post, $groups ) : false;
                if ( null === $payload ) {
                    ++$not_audited;
                    $outcomes[ $id ] = 'not_audited';
                    JobDispatcher::async( new RunAuditJob( $id ) );
                    continue;
                }
                if ( ! is_array( $payload ) ) {
                    if ( is_wp_error( $payload ) && OptimizeService::CONTENT_TOO_LONG === $payload->get_error_code() ) {
                        ++$too_long;
                        $outcomes[ $id ] = 'too_long';
                    } else {
                        ++$skipped;
                        // A missing ID reads like one the user cannot edit, so the outcome never tells whether it exists.
                        $outcomes[ $id ] = $editable ? 'nothing_to_fix' : 'not_editable';
                    }
                    continue;
                }
                $posts[]     = $payload;
                $jobs[ $id ] = OptimizeService::job_record( $post, $payload, $featured_image );
                // Until the cloud answers; a post it does not take a job for stays failed.
                $outcomes[ $id ] = 'failed';
            }

            if ( empty( $posts ) ) {
                return array(
                    'result'   => self::nothing_to_queue( $not_audited, $in_progress, $too_long ),
                    'outcomes' => $outcomes,
                );
            }

            $receipt = $api_client->bulk_optimize( $posts, $jobs, $user_id );
            if ( is_wp_error( $receipt ) ) {
                return array(
                    'result'   => $receipt,
                    'outcomes' => $outcomes,
                );
            }

            foreach ( array_keys( $receipt->jobs ) as $queued_id ) {
                OptimizeStatus::set( (int) $queued_id, OptimizeStatus::QUEUED );
                $outcomes[ (int) $queued_id ] = 'queued';
            }
            ( new BulkProgress() )->start( $user_id, $receipt, BulkProgress::KIND_OPTIMIZE );

            return array(
                'result'   => array(
                    'batch_id'    => $receipt->batch_id,
                    'queued'      => count( $receipt->jobs ),
                    'skipped'     => $skipped,
                    'too_long'    => $too_long,
                    'in_progress' => $in_progress,
                    'not_audited' => $not_audited,
                ),
                'outcomes' => $outcomes,
            );
        } finally {
            $claims->release();
        }
    }

    /**
     * The refusal of a run with no post to send, saying why.
     *
     * @since 1.0.0
     *
     * @param int $not_audited Posts with no stored audit yet.
     * @param int $in_progress Posts already being optimized.
     * @param int $too_long    Posts too long to optimize with AI.
     *
     * @return WP_Error `no_valid_posts`.
     */
    private static function nothing_to_queue( int $not_audited, int $in_progress, int $too_long ): WP_Error {
        if ( $not_audited > 0 ) {
            return new WP_Error( 'no_valid_posts', __( 'Nothing to optimize yet: the selected posts have no SEO audit yet. An audit is now running for them in the background; try again in a few minutes.', 'statute-seo' ) );
        }
        if ( $in_progress > 0 ) {
            return new WP_Error( 'no_valid_posts', __( 'Nothing to optimize: the selected posts are already being optimized or have nothing the AI can fix.', 'statute-seo' ) );
        }
        return new WP_Error(
            'no_valid_posts',
            $too_long > 0
                ? __( 'Nothing to optimize: the selected posts are too long to optimize with AI, are password protected or already pass every check the AI can fix.', 'statute-seo' )
                : __( 'Nothing to optimize: the selected posts are password protected or already pass every check the AI can fix.', 'statute-seo' )
        );
    }
}
