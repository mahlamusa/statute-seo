<?php
/**
 * HourlyMaintenanceJob — trims oversized log option once an hour.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring maintenance job: keeps the statute_seo_logs option from growing unbounded.
 *
 * Trims the in-DB log array down to the most recent 300 entries whenever it
 * exceeds 500. Cheap, idempotent, safe to skip if nothing to do.
 *
 * @since 1.0.0
 */
class HourlyMaintenanceJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Soft cap that triggers a trim.
     *
     * @since 1.0.0
     */
    private const TRIM_THRESHOLD = 500;

    /**
     * Number of most-recent entries to keep when trimming.
     *
     * @since 1.0.0
     */
    private const TRIM_KEEP = 300;

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_hourly_maintenance';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-maintenance';
    }

    /**
     * Hourly cadence.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Run as soon as possible after activation.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return 0;
    }

    /**
     * Trim the log option if it has grown past the threshold.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Unused. Required by JobInterface signature.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $logs = get_option( 'statute_seo_logs', array() );
        if ( ! is_array( $logs ) || count( $logs ) <= self::TRIM_THRESHOLD ) {
            return;
        }
        update_option( 'statute_seo_logs', array_slice( $logs, -self::TRIM_KEEP ) );
    }
}
