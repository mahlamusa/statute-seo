<?php
/**
 * Retry-After wording.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Says when to try again after Statute Cloud rate limited a request.
 *
 * ApiClient keeps the seconds of the `Retry-After` header of a 429
 * `rate_limited` answer as `retry_after` in the error data. Used by the AI
 * image tools and by the cloud error mapper for writing runs.
 *
 * @since 1.0.0
 */
final class RetryAfter {

    /**
     * Seconds to wait before trying again, from a cloud error.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from ApiClient.
     *
     * @return int Seconds, or 0 when Statute Cloud did not say.
     */
    public static function seconds( WP_Error $error ): int {
        $data = $error->get_error_data();

        return is_array( $data ) && isset( $data['retry_after'] ) ? max( 0, (int) $data['retry_after'] ) : 0;
    }

    /**
     * The sentence that says when to try again.
     *
     * Under a minute it counts seconds; from a minute on it counts whole
     * minutes, rounded up.
     *
     * @since 1.0.0
     *
     * @param int $seconds Seconds to wait, more than 0.
     *
     * @return string The sentence.
     */
    public static function sentence( int $seconds ): string {
        if ( $seconds < MINUTE_IN_SECONDS ) {
            /* translators: %d: number of seconds. */
            return sprintf( _n( 'Try again in %d second.', 'Try again in %d seconds.', $seconds, 'statute-seo' ), $seconds );
        }

        $minutes = (int) ceil( $seconds / MINUTE_IN_SECONDS );

        /* translators: %d: number of minutes. */
        return sprintf( _n( 'Try again in %d minute.', 'Try again in %d minutes.', $minutes, 'statute-seo' ), $minutes );
    }
}
