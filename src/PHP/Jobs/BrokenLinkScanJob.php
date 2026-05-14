<?php
/**
 * BrokenLinkScanJob — daily background sweep of broken links.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Database;
use StatuteSeo\Settings;
use StatuteSeo\Utils\Logger;
use Throwable;

/**
 * Recurring job that walks published posts by least-recently-checked first.
 *
 * Each run picks up at most posts_per_batch posts and fans them out to
 * {@see BrokenLinkCheckPostJob} so the per-post HTTP work is isolated and
 * AS workers can parallelise. A scan-level transient lock prevents a slow
 * fan-out from overlapping with the next daily fire.
 *
 * @since 1.0.0
 */
class BrokenLinkScanJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_broken_links_scan';
    }

    /**
     * Action Scheduler group name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return BrokenLinkCheckPostJob::GROUP;
    }

    /**
     * Re-fire cadence: once per day.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        return DAY_IN_SECONDS;
    }

    /**
     * Delay before the first fire so activation doesn't immediately hit links.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Pick the batch and fan out per-post jobs.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler args (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        if ( ! (bool) Settings::get( 'broken_links', 'enabled', true ) ) {
            return;
        }

        $this->with_lock(
            'statute_seo_broken_links_scan_lock',
            10 * MINUTE_IN_SECONDS,
            function () {
                $batch_size = (int) Settings::get( 'broken_links', 'posts_per_batch', 50 );
                if ( $batch_size < 1 ) {
                    $batch_size = 50;
                }
                $post_ids = $this->select_posts( $batch_size );

                Logger::log(
                    'broken_links',
                    'scan_start',
                    array(
                        'batch_size' => $batch_size,
                        'selected'   => count( $post_ids ),
                    )
                );

                foreach ( $post_ids as $post_id ) {
                    try {
                        JobDispatcher::async_unchecked( new BrokenLinkCheckPostJob( $post_id ) );
                    } catch ( Throwable $e ) {
                        Logger::log(
                            'broken_links',
                            'scan_dispatch_error',
                            array(
                                'post_id' => $post_id,
                                'message' => $e->getMessage(),
                            )
                        );
                    }
                }
            }
        );
    }

    /**
     * Select published posts ordered by least-recently-checked first.
     *
     * Posts that have never been scanned (no row in the broken links table)
     * come first via the LEFT JOIN + ORDER BY last_checked ASC, NULL first.
     *
     * @since 1.0.0
     *
     * @param int $limit Maximum posts to return.
     *
     * @return int[] Post IDs.
     */
    private function select_posts( int $limit ): array {
        global $wpdb;

        $allowed_types = $this->scanned_post_types();
        if ( empty( $allowed_types ) ) {
            return array();
        }

        $links_table = Database::get_broken_links_table();
        $posts_table = $wpdb->posts;
        $types_in    = implode( ',', array_fill( 0, count( $allowed_types ), '%s' ) );
        $query_args  = array_merge( $allowed_types, array( $limit ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tables from internal helpers; %s placeholders for post types resolve to $query_args via prepare().
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, MAX(b.last_checked) AS last_checked FROM {$posts_table} p LEFT JOIN {$links_table} b ON b.post_id = p.ID WHERE p.post_status = 'publish' AND p.post_type IN ({$types_in}) GROUP BY p.ID ORDER BY (MAX(b.last_checked) IS NULL) DESC, MAX(b.last_checked) ASC, p.ID ASC LIMIT %d", $query_args ), ARRAY_A );

        return array_map( static fn( $row ) => (int) $row['ID'], $rows );
    }

    /**
     * Post types the scan is allowed to walk.
     *
     * Mirrors the optimization.post_types setting that already gates the
     * audit pipeline so users don't have to configure two lists.
     *
     * @since 1.0.0
     *
     * @return string[]
     */
    private function scanned_post_types(): array {
        $types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $types ) || empty( $types ) ) {
            return array( 'post', 'page' );
        }
        return array_values( array_filter( array_map( 'strval', $types ) ) );
    }
}
