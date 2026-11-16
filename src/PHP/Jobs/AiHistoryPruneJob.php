<?php
/**
 * AiHistoryPruneJob — daily prune of old Content AI history and chat rows.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Utils\Logger;
use StatuteSeo\Writing\ConversationRepository;
use StatuteSeo\Writing\HistoryPruner;
use StatuteSeo\Writing\HistoryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring job that deletes the Content AI runs and chats older than the history retention setting.
 *
 * Runs whether or not the Content AI writer module is on, because the runs
 * already saved stay on the site either way and the retention promise
 * still holds for them.
 *
 * @since 1.0.0
 */
class AiHistoryPruneJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_ai_history_prune';
    }

    /**
     * Action Scheduler group name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_AI;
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
        return 2 * HOUR_IN_SECONDS;
    }

    /**
     * Prune the Content AI runs and chats older than the retention setting.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler args (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        if ( null === HistoryPruner::retention_days() ) {
            return;
        }

        $this->with_lock(
            'statute_seo_ai_history_prune_lock',
            10 * MINUTE_IN_SECONDS,
            function () {
                $deleted = ( new HistoryPruner( new HistoryRepository(), new ConversationRepository() ) )->prune();
                if ( $deleted > 0 ) {
                    Logger::log( 'content_ai', 'history_pruned', array( 'deleted' => $deleted ) );
                }
            }
        );
    }
}
