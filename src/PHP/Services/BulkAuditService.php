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
 * Queues one background SEO audit job per post.
 *
 * Used by the Posts list "Run SEO Audit" bulk action and the bulk audit REST
 * route, so both queue the same jobs.
 *
 * @since 1.0.0
 */
class BulkAuditService {

    /**
     * Queue an SEO audit job for each post.
     *
     * Each post gets its own job, so the dispatcher's duplicate check, which
     * costs a query per job, is skipped.
     *
     * @since 1.0.0
     *
     * @param array<int, int|string> $post_ids Post IDs; anything that is not a positive ID is skipped.
     *
     * @return int How many jobs were queued.
     */
    public function queue( array $post_ids ): int {
        $count = 0;
        foreach ( $post_ids as $post_id ) {
            $post_id = absint( $post_id );
            if ( ! $post_id ) {
                continue;
            }
            JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
            ++$count;
        }

        return $count;
    }
}
