<?php
/**
 * GscSyncJob — daily pre-warm of the Search Console cache.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Services\GscService;
use StatuteSeo\Utils\Logger;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring background job that pre-warms the GSC cache once per day.
 *
 * Fetches the four UI date-range presets × {query, page} dimensions plus
 * the coverage summary so the dashboard renders without waiting on a cold
 * Connect round-trip. Skips entirely when GSC is not connected so the job
 * is safe to keep registered even before the user clicks "Connect".
 *
 * Scheduled idempotently from {@see \StatuteSeo\Plugin::register_hooks} on
 * boot; runs in the `statute-seo-gsc` Action Scheduler group.
 *
 * @since 1.0.0
 */
class GscSyncJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler group used by every GSC job.
     *
     * @since 1.0.0
     */
    public const GROUP = 'statute-seo-gsc';

    /**
     * Date-range presets (in days) the job pre-warms.
     *
     * Mirrors the buttons on the Search Console dashboard so the first
     * paint after the daily sync hits cache for whichever range the user
     * picks. The performance ability offers the same presets, so its reads
     * hit the same cache.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public const PRESET_DAYS = array( 7, 28, 90, 180 );

    /**
     * Search Console service the job pre-warms through.
     *
     * @since 1.0.0
     *
     * @var GscService
     */
    private GscService $service;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param GscService $service Search Console service.
     */
    public function __construct( GscService $service ) {
        $this->service = $service;
    }

    /**
     * Action Scheduler hook.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_gsc_sync';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return self::GROUP;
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
     * Delay before the first run.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Pre-warm the cache.
     *
     * The last sync time is updated only when at least one call succeeded.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler arguments (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        $service = $this->service;
        if ( ! $service->is_connected() ) {
            return;
        }

        $this->with_lock(
            'statute_seo_gsc_sync_lock',
            10 * MINUTE_IN_SECONDS,
            function () use ( $service ) {
                $end_date = gmdate( 'Y-m-d' );
                $fetched  = 0;
                $errors   = 0;

                foreach ( self::PRESET_DAYS as $days ) {
                    $start_date = gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) );
                    foreach ( array( 'query', 'page' ) as $dimension ) {
                        try {
                            $result = $service->get_search_performance( $start_date, $end_date, $dimension, 10, true );
                            if ( is_wp_error( $result ) ) {
                                ++$errors;
                            } else {
                                ++$fetched;
                            }
                        } catch ( Throwable $e ) {
                            ++$errors;
                            Logger::log(
                                'gsc_sync',
                                'error',
                                array(
                                    'dimension'  => $dimension,
                                    'start_date' => $start_date,
                                    'message'    => $e->getMessage(),
                                )
                            );
                        }
                    }
                }

                $coverage = $service->get_index_coverage( true );
                if ( is_wp_error( $coverage ) ) {
                    ++$errors;
                } else {
                    ++$fetched;
                }

                // Every call failing is not a sync, so the last sync time stays as it was.
                if ( $fetched > 0 ) {
                    $service->mark_synced();
                }

                Logger::log(
                    'gsc_sync',
                    'completed',
                    array(
                        'fetched' => $fetched,
                        'errors'  => $errors,
                    )
                );
            }
        );
    }
}
