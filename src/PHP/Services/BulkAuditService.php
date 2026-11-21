<?php
/**
 * Bulk SEO audit service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;

defined( 'ABSPATH' ) || exit;

/**
 * Queues one background SEO audit job per post the current user may edit.
 *
 * Used by the Posts list "Run SEO Audit" bulk action and the bulk audit REST
 * route, so both queue the same jobs and skip the same posts.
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
}
