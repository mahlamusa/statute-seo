<?php
/**
 * BrokenLinkCheckPostJob — async per-post broken-link check.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Utils\Logger;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Per-post broken-link check, dispatched async via Action Scheduler.
 *
 * Fired from three places:
 *   - the deferred save_post drain in {@see \StatuteSeo\Plugin::flush_pending_post_actions},
 *   - the daily {@see BrokenLinkScanJob} fanning out a batch of stale posts,
 *   - the editor's "Recheck all" REST endpoint.
 *
 * Wraps {@see BrokenLinkService::check_post()} behind an execution lock so
 * two Action Scheduler workers can't double-check the same post.
 *
 * @since 1.0.0
 */
class BrokenLinkCheckPostJob extends AbstractJob {

    /**
     * Action Scheduler group used by every broken-link job.
     *
     * @since 1.0.0
     */
    public const GROUP = 'statute-seo-broken-links';

    /**
     * Post ID to scan.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $post_id = 0;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID to scan. Pass 0 when registering the hook handler.
     */
    public function __construct( int $post_id = 0 ) {
        $this->post_id = $post_id;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_broken_links_check_post';
    }

    /**
     * Action Scheduler group name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return self::GROUP;
    }

    /**
     * Arguments passed to Action Scheduler.
     *
     * @since 1.0.0
     *
     * @return array{0: int}
     */
    public function get_args(): array {
        return array( $this->post_id );
    }

    /**
     * Run the check for the given post.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args First arg is the post ID.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $post_id = isset( $args[0] ) ? (int) $args[0] : 0;
        if ( $post_id <= 0 ) {
            return;
        }

        $this->with_lock(
            'statute_seo_broken_links_post_' . $post_id,
            5 * MINUTE_IN_SECONDS,
            function () use ( $post_id ) {
                try {
                    $summary = ( new BrokenLinkService() )->check_post( $post_id );
                    Logger::log(
                        'broken_links',
                        'checked',
                        array(
                            'post_id' => $post_id,
                            'checked' => $summary['checked'] ?? 0,
                            'broken'  => $summary['broken'] ?? 0,
                            'removed' => $summary['removed'] ?? 0,
                        )
                    );
                } catch ( Throwable $e ) {
                    Logger::log(
                        'broken_links',
                        'error',
                        array(
                            'post_id' => $post_id,
                            'message' => $e->getMessage(),
                        )
                    );
                }
            },
            function () use ( $post_id ) {
                Logger::log( 'broken_links', 'skipped_locked', array( 'post_id' => $post_id ) );
            }
        );
    }
}
