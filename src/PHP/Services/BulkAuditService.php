<?php
/**
 * Bulk SEO audit service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Audit\AuditMetaStore;
use StatuteSeo\Jobs\BulkAuditFanOutJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\TrackedPostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Queues one background SEO audit job per post the current user may edit.
 *
 * Used by the Posts list "Run SEO Audit" bulk action, the bulk audit REST
 * route and the bulk audit ability, so all queue the same jobs and skip the
 * same posts. The ability queues the jobs through one background job.
 *
 * @since 1.0.0
 */
class BulkAuditService {

    /**
     * Queue an SEO audit job for each post the current user may edit.
     *
     * Each post gets its own job, so the dispatcher's duplicate check, which
     * costs a query per job, is skipped. Posts the user may not edit are
     * skipped and counted.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs; anything that is not a positive ID is ignored.
     *
     * @return array{queued: int, skipped: int} How many jobs were queued, and how many posts were skipped because the user may not edit them.
     */
    public function queue( array $post_ids ): array {
        $post_ids = array_values( array_filter( array_map( 'absint', $post_ids ) ) );
        _prime_post_caches( $post_ids, false, false );

        $result = array(
            'queued'  => 0,
            'skipped' => 0,
        );
        foreach ( $post_ids as $post_id ) {
            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                ++$result['skipped'];
                continue;
            }
            JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
            ++$result['queued'];
        }

        return $result;
    }

    /**
     * Whether the current user may edit at least one of the posts.
     *
     * The permission check of the bulk audit REST route and ability: a
     * request is refused only when the user may edit none of the posts.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs.
     *
     * @return bool True when the user may edit one of them.
     */
    public static function can_queue_any( array $post_ids ): bool {
        $post_ids = self::clean_ids( $post_ids );
        _prime_post_caches( $post_ids, false, false );

        foreach ( $post_ids as $post_id ) {
            if ( current_user_can( 'edit_post', $post_id ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Queue an SEO audit job for each post of a tracked type the user may edit, and list the others.
     *
     * Used by the bulk audit REST route. See {@see self::select()} for the
     * posts that are skipped.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs; duplicates and anything that is not a positive ID are ignored.
     *
     * @return array{queued: int[], skipped: array<int, array{post_id: int, reason: string}>} Post IDs queued, and the skipped posts with their reason.
     */
    public function queue_tracked( array $post_ids ): array {
        $result = self::select( $post_ids );
        foreach ( $result['queued'] as $post_id ) {
            JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
        }

        return $result;
    }

    /**
     * Queue one background job that queues the SEO audits of the posts of a tracked type the user may edit, and list the others.
     *
     * Used by the bulk audit ability, which must return within 2 seconds:
     * queueing one audit job per post takes too long for hundreds of posts,
     * so {@see BulkAuditFanOutJob} queues them in the background. See
     * {@see self::select()} for the posts that are skipped.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs; duplicates and anything that is not a positive ID are ignored.
     *
     * @return array{queued: int[], skipped: array<int, array{post_id: int, reason: string}>} Post IDs queued, and the skipped posts with their reason.
     */
    public function queue_tracked_in_background( array $post_ids ): array {
        $result = self::select( $post_ids );
        if ( $result['queued'] ) {
            JobDispatcher::async_unchecked( new BulkAuditFanOutJob( $result['queued'] ) );
        }

        return $result;
    }

    /**
     * The progress of audits queued at a time.
     *
     * A post counts as done once its audit was stored after the audits were
     * queued, compared to the microsecond so an audit stored earlier in the
     * same second does not count. When no bulk audit job or SEO audit job is
     * waiting or running any more, the posts not audited by then (deleted,
     * or their audit failed) count as done too, so the work always
     * finishes. Reads the stored audits in one query and the queue in one
     * or two more.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids  Post IDs that were queued.
     * @param float $queued_at Unix time the audits were queued, with microseconds.
     *
     * @return array{done: int, total: int, scores: array<int, array{post_id: int, score: int|null}>} Posts done, posts queued, and the score of each post audited since then (null when it was not).
     */
    public function progress( array $post_ids, float $queued_at ): array {
        $post_ids = self::clean_ids( $post_ids );
        update_meta_cache( 'post', $post_ids );

        $scores  = array();
        $audited = 0;
        foreach ( $post_ids as $post_id ) {
            $audit = AuditMetaStore::read( $post_id );
            $fresh = is_array( $audit ) && (float) ( $audit['stored_at'] ?? 0 ) >= $queued_at;

            $scores[] = array(
                'post_id' => $post_id,
                'score'   => $fresh ? (int) ( $audit['score'] ?? 0 ) : null,
            );
            if ( $fresh ) {
                ++$audited;
            }
        }

        $waiting = $audited < count( $post_ids )
            && ( JobDispatcher::has_pending_for_hook( new BulkAuditFanOutJob() ) || JobDispatcher::has_pending_for_hook( new RunAuditJob() ) );

        return array(
            'done'   => $waiting ? $audited : count( $post_ids ),
            'total'  => count( $post_ids ),
            'scores' => $scores,
        );
    }

    /**
     * Sort posts into the ones to audit and the skipped ones.
     *
     * A post the user may not edit is skipped as `not_editable`, and so is an
     * ID that matches no post, so the answer never tells which IDs exist. A
     * post the user may edit whose type Statute SEO does not track has no
     * SEO audit and is skipped as `not_tracked`.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs; duplicates and anything that is not a positive ID are ignored.
     *
     * @return array{queued: int[], skipped: array<int, array{post_id: int, reason: string}>} Post IDs to audit, and the skipped posts with their reason.
     */
    private static function select( array $post_ids ): array {
        $post_ids = self::clean_ids( $post_ids );
        _prime_post_caches( $post_ids, false, false );
        $tracked = TrackedPostTypes::get();

        $result = array(
            'queued'  => array(),
            'skipped' => array(),
        );
        foreach ( $post_ids as $post_id ) {
            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                $result['skipped'][] = array(
                    'post_id' => $post_id,
                    'reason'  => 'not_editable',
                );
                continue;
            }
            if ( ! in_array( get_post_type( $post_id ), $tracked, true ) ) {
                $result['skipped'][] = array(
                    'post_id' => $post_id,
                    'reason'  => 'not_tracked',
                );
                continue;
            }
            $result['queued'][] = $post_id;
        }

        return $result;
    }

    /**
     * Unique positive post IDs.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs.
     *
     * @return int[] Post IDs.
     */
    private static function clean_ids( array $post_ids ): array {
        return array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );
    }
}
