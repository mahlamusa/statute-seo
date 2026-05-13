<?php
namespace SeoMaestro\Services;

/**
 * Daily cron that records site-wide score snapshots.
 *
 * @since 1.0.0
 */
class ScoreHistoryCron {

    const HOOK = 'seo_maestro_record_score_snapshot';

    /**
     * Register the cron hook and schedule the daily event if not already scheduled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register(): void {
        add_action( self::HOOK, array( __CLASS__, 'run' ) );

        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
        }
    }

    /**
     * Clear the scheduled event (called on plugin deactivation).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function unregister(): void {
        $timestamp = wp_next_scheduled( self::HOOK );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::HOOK );
        }
    }

    /**
     * Cron callback — record today's snapshot.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function run(): void {
        ScoreHistoryService::record_snapshot();
    }
}
