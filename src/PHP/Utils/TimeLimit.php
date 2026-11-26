<?php
/**
 * PHP time limit for requests that wait on a slow answer.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Raises the PHP time limit before a request waits on a slow remote answer.
 *
 * Many hosts stop a web request after 30 seconds, and some (FrankenPHP, for
 * example) count the time spent waiting on the network. PHP does not stop a
 * request in the middle of an HTTP call: it stops it right after the answer
 * arrives, so an AI image that took 50 seconds was made and paid for and then
 * lost to the critical error page. Used by the Statute Cloud API client for
 * the calls that may wait 30 seconds or more and by the AI image download.
 *
 * @since 1.0.0
 */
class TimeLimit {

    /**
     * Seconds allowed after the answer, for the work that follows it.
     *
     * Covers saving the result, and for a social image or an AI image the
     * download and the resized copies the Media Library makes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MARGIN = 30;

    /**
     * Let this request wait the given time for an answer, plus the margin.
     *
     * Restarts the PHP time limit at the wait plus the margin, or at the
     * configured limit when that is longer, so the limit is never shortened.
     * Does nothing when the request has no time limit (WP-CLI, cron run from
     * the command line) or when the host disabled set_time_limit().
     *
     * @since 1.0.0
     *
     * @param int $seconds Longest time the request waits for the answer, in seconds.
     *
     * @return void
     */
    public static function allow_wait( int $seconds ): void {
        $limit = (int) ini_get( 'max_execution_time' );
        if ( 0 === $limit || ! function_exists( 'set_time_limit' ) ) {
            return;
        }

        set_time_limit( max( $limit, $seconds + self::MARGIN ) ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Raising the limit is the point of this helper; it only ever extends a finite limit.
    }
}
