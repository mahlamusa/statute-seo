<?php
/**
 * IndexNowBatchSubmitJob — flushes the queued URLs to the IndexNow API.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Services\IndexNowService;

defined( 'ABSPATH' ) || exit;

/**
 * Background job: submit queued URLs to the IndexNow API in one batch.
 *
 * IndexNowService::queue_url_for_submission() collects URLs into a transient
 * and dispatches this job (with a small delay) to flush them. The flush is
 * a single HTTP POST containing all queued URLs.
 *
 * @since 1.0.0
 */
class IndexNowBatchSubmitJob extends AbstractJob {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_indexnow_batch_submit';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-indexnow';
    }

    /**
     * Drain the queued URL transient and submit the batch.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Unused. Required by JobInterface signature.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $transient_key = 'statute_seo_indexnow_queue';
        $queue         = get_transient( $transient_key );
        if ( ! is_array( $queue ) || empty( $queue ) ) {
            return;
        }

        delete_transient( $transient_key );

        $service = new IndexNowService();
        $service->submit_urls( $queue, 'auto' );
    }
}
