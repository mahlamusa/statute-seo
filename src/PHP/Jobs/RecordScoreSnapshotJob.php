<?php
/**
 * RecordScoreSnapshotJob — daily site-score snapshot.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Services\ScoreHistoryService;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring job that records today's site-wide score snapshot once per day.
 *
 * Replaces the old ScoreHistoryCron WP-Cron implementation. Scheduled by the
 * activation hook with a one-hour initial delay so that fresh installs don't
 * snapshot a half-built score table on the very first request.
 *
 * @since 1.0.0
 */
class RecordScoreSnapshotJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_record_score_snapshot';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-scores';
    }

    /**
     * Daily cadence.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        return DAY_IN_SECONDS;
    }

    /**
     * Delay first run by one hour after activation.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Record the daily snapshot.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Unused. Required by JobInterface signature.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $this->with_lock(
            'statute_seo_score_snapshot_lock',
            600,
            static function (): void {
                ScoreHistoryService::record_snapshot();
            }
        );
    }
}
