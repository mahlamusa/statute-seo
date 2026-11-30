<?php
/**
 * Bulk optimize orchestration service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\LatestPostJob;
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
     * Outcome of each post of the last run, by post ID.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $outcomes = array();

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
     * or bulk) is still running, so they are not paid for twice, and only
     * considers the first {@see self::MAX_POSTS} unique IDs, the window the
     * optimize scope modal previews and prices, so a skipped post never pulls
     * in one the modal did not price. A post with no stored audit yet is not
     * sent: a background audit is queued for it so a later run can include it.
     * On success marks each queued post's {@see OptimizeStatus} as queued, as
     * single optimize does, so an editor open on the post watches the run,
     * and records the batch with {@see BulkProgress}, which the bulk status
     * and cancel endpoints read. {@see self::outcomes()} then names the
     * outcome of each post.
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
     *         limits; in_progress: an optimize job is still running; not_audited: no stored audit yet, a background audit
     *         was queued), or error.
     */
    public function queue( array $post_ids, int $user_id, array $groups, bool $featured_image = false ): array|WP_Error {
        $this->outcomes = array();
        if ( empty( $groups ) ) {
            return OptimizeService::no_scope_error();
        }

        $api_client = $this->api_client ?? Plugin::get_instance()->get_cloud_api();

        if ( $api_client->is_cloud_unreachable() ) {
            return ApiClient::unreachable_error();
        }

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
            if ( $editable && null !== LatestPostJob::in_flight( $id, 'optimize' ) ) {
                ++$in_progress;
                $this->outcomes[ $id ] = 'in_progress';
                continue;
            }
            $payload = $editable ? $this->optimizer->prepare_stored( $post, $groups ) : false;
            if ( null === $payload ) {
                ++$not_audited;
                $this->outcomes[ $id ] = 'not_audited';
                JobDispatcher::async( new RunAuditJob( $id ) );
                continue;
            }
            if ( ! is_array( $payload ) ) {
                if ( is_wp_error( $payload ) && OptimizeService::CONTENT_TOO_LONG === $payload->get_error_code() ) {
                    ++$too_long;
                    $this->outcomes[ $id ] = 'too_long';
                } else {
                    ++$skipped;
                    // A missing ID reads like one the user cannot edit, so the outcome never tells whether it exists.
                    $this->outcomes[ $id ] = $editable ? 'nothing_to_fix' : 'not_editable';
                }
                continue;
            }
            $posts[]     = $payload;
            $jobs[ $id ] = OptimizeService::job_record( $post, $payload, $featured_image );
            // Until the cloud answers; a post it does not take a job for stays failed.
            $this->outcomes[ $id ] = 'failed';
        }

        if ( empty( $posts ) ) {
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

        $receipt = $api_client->bulk_optimize( $posts, $jobs, $user_id );
        if ( is_wp_error( $receipt ) ) {
            return $receipt;
        }

        foreach ( array_keys( $receipt->jobs ) as $queued_id ) {
            OptimizeStatus::set( (int) $queued_id, OptimizeStatus::QUEUED );
            $this->outcomes[ (int) $queued_id ] = 'queued';
        }
        ( new BulkProgress() )->start( $user_id, $receipt, BulkProgress::KIND_OPTIMIZE );

        return array(
            'batch_id'    => $receipt->batch_id,
            'queued'      => count( $receipt->jobs ),
            'skipped'     => $skipped,
            'too_long'    => $too_long,
            'in_progress' => $in_progress,
            'not_audited' => $not_audited,
        );
    }

    /**
     * Outcome of each post of the last run, by post ID.
     *
     * `queued`, or why the post was not: `not_editable` (missing or not
     * editable by the user), `nothing_to_fix` (password protected or nothing
     * the AI can fix), `too_long`, `in_progress`, `not_audited` or `failed`
     * (the cloud took no job for it). Posts past {@see self::MAX_POSTS} are
     * not listed; a run refused before the posts were read lists none.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Outcome by post ID, in the order the posts were named.
     */
    public function outcomes(): array {
        return $this->outcomes;
    }
}
