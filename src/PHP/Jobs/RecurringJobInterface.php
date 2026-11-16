<?php
/**
 * RecurringJobInterface — contract for jobs that run on a fixed interval.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Marker / contract for recurring background jobs.
 *
 * Recurring jobs are scheduled once on plugin activation by walking the
 * registered job list in {@see JobDispatcher}. They re-fire automatically
 * via Action Scheduler.
 *
 * @since 1.0.0
 */
interface RecurringJobInterface extends JobInterface {

    /**
     * Interval between runs in seconds.
     *
     * Use WordPress time constants (HOUR_IN_SECONDS, DAY_IN_SECONDS, etc.)
     * for readability.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int;

    /**
     * Delay before the first run, in seconds.
     *
     * Used to stagger recurring jobs scheduled simultaneously on activation
     * so they don't all queue up for the same minute.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int;
}
