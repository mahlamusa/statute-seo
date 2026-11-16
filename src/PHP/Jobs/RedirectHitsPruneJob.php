<?php
/**
 * RedirectHitsPruneJob — daily prune of old redirect hit log rows.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Settings;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Utils\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring job that deletes redirect hit rows older than the configured
 * retention window so the hits table does not grow unbounded.
 *
 * @since 1.0.0
 */
class RedirectHitsPruneJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_redirect_hits_prune';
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
     * Delay before the first fire after activation.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Prune redirect hit rows older than the configured retention period.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler args (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        if ( ! Settings::get( 'redirections', 'log_hits', true ) ) {
            return;
        }

        $this->with_lock(
            'statute_seo_redirect_hits_prune_lock',
            5 * MINUTE_IN_SECONDS,
            function () {
                $service = new RedirectionService();
                $deleted = $service->prune_hits( (int) Settings::get( 'redirections', 'log_retention_days', 30 ) );

                Logger::log(
                    'redirections',
                    'hits_pruned',
                    array( 'deleted' => $deleted )
                );
            }
        );
    }
}
