<?php
/**
 * HEAD-first URL probe with a GET fallback.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Probes a URL with HEAD and retries with GET when HEAD is not trustworthy.
 *
 * Some servers answer HEAD with 404, 405 or another error while GET returns
 * 200 (support.google.com is one). A HEAD response with a 4xx or 5xx status,
 * or a HEAD request that fails outright (connection refused, SSL error), is
 * therefore retried with GET and the GET response is returned. A successful
 * HEAD makes no GET request, and neither does a HEAD that timed out: a host
 * that times out on HEAD almost always times out on GET too, and the retry
 * would double the wait.
 *
 * @since 1.0.0
 */
class UrlProbe {

    /**
     * Most bytes of the GET fallback body to download.
     *
     * Only the status code and headers matter, so a large file on a host
     * that rejects HEAD is not read into memory.
     *
     * @since 1.0.0
     */
    const GET_SIZE_LIMIT = 64 * 1024;

    /**
     * Request a URL with HEAD, falling back to GET when HEAD fails.
     *
     * @since 1.0.0
     *
     * @param string $url  Absolute URL to probe.
     * @param array  $args Request arguments passed to both requests. The GET
     *                     also gets a body size limit and, unless $args sets
     *                     one, HEAD's default of no redirects.
     * @param bool   $safe Whether to use the wp_safe_remote_* functions, which
     *                     reject local and private hosts.
     *
     * @return array|WP_Error The HEAD response when its status is below 400
     *                        or it timed out, otherwise the GET response or
     *                        error.
     */
    public static function request( string $url, array $args, bool $safe = true ) {
        $response = $safe ? wp_safe_remote_head( $url, $args ) : wp_remote_head( $url, $args );

        if ( is_wp_error( $response ) ) {
            if ( self::is_timeout( $response ) ) {
                return $response;
            }
        } elseif ( (int) wp_remote_retrieve_response_code( $response ) < 400 ) {
            return $response;
        }

        // WordPress follows no redirects on HEAD by default; match that so the
        // fallback changes only the method, not where the request ends up.
        $get_args = $args + array(
            'redirection'         => 0,
            'limit_response_size' => self::GET_SIZE_LIMIT,
        );

        return $safe ? wp_safe_remote_get( $url, $get_args ) : wp_remote_get( $url, $get_args );
    }

    /**
     * Whether a request error is a timeout.
     *
     * WordPress reports cURL timeouts as "cURL error 28: ... timed out" and
     * the Requests transport as "... timed out", both under the
     * http_request_failed code, so the message is checked.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Request error.
     *
     * @return bool True when the request timed out.
     */
    private static function is_timeout( WP_Error $error ): bool {
        $message = (string) $error->get_error_message();

        return false !== stripos( $message, 'cURL error 28' ) || false !== stripos( $message, 'timed out' );
    }
}
