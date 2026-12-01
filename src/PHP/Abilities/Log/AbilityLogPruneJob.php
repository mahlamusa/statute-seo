<?php
/**
 * Daily prune of the AI agent log and expired ability jobs.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Jobs\AbstractJob;
use StatuteSeo\Jobs\RecurringJobInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring job that deletes AI agent log rows older than 90 days and the
 * ability jobs older than 7 days.
 *
 * Runs whether or not the AI Agent Access module is on, because rows and
 * jobs already saved stay on the site either way. Deletes in batches of
 * {@see self::BATCH}, at most {@see self::MAX_BATCHES} a run, so a large
 * backlog is cleared over a few days without a long query.
 *
 * @since 1.0.0
 */
class AbilityLogPruneJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Days a log row is kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const RETENTION_DAYS = 90;

    /**
     * Rows deleted per batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const BATCH = 1000;

    /**
     * Most batches per run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_BATCHES = 20;

    /**
     * Agent log.
     *
     * @since 1.0.0
     *
     * @var AbilityLogRepository
     */
    private AbilityLogRepository $log;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param AbilityLogRepository $log  Agent log.
     * @param JobRegistry          $jobs Job registry.
     */
    public function __construct( AbilityLogRepository $log, JobRegistry $jobs ) {
        $this->log  = $log;
        $this->jobs = $jobs;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_ability_log_prune';
    }

    /**
     * Action Scheduler group name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-maintenance';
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
        return 3 * HOUR_IN_SECONDS;
    }

    /**
     * Prune old log rows and expired jobs.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler args (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $this->with_lock(
            'statute_seo_ability_log_prune_lock',
            10 * MINUTE_IN_SECONDS,
            function () {
                $this->prune();
            }
        );
    }

    /**
     * Delete old log rows and expired jobs.
     *
     * @since 1.0.0
     *
     * @return int Log rows deleted.
     */
    public function prune(): int {
        $before  = gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
        $deleted = $this->in_batches(
            function () use ( $before ): int {
                return $this->log->delete_older_than( $before, self::BATCH );
            }
        );

        $this->in_batches(
            function (): int {
                return $this->jobs->prune_expired( self::BATCH );
            }
        );

        return $deleted;
    }

    /**
     * Run a batch delete until a batch is not full, at most {@see self::MAX_BATCHES} times.
     *
     * @since 1.0.0
     *
     * @param callable(): int $delete Deletes one batch of {@see self::BATCH} and returns how many it deleted.
     *
     * @return int Items deleted in all batches.
     */
    private function in_batches( callable $delete ): int {
        $deleted = 0;
        for ( $batch = 0; $batch < self::MAX_BATCHES; $batch++ ) {
            $removed  = $delete();
            $deleted += $removed;
            if ( $removed < self::BATCH ) {
                break;
            }
        }

        return $deleted;
    }
}
