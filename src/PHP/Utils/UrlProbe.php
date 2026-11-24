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
 * or a HEAD request that fails outright, is therefore retried with GET and
 * the GET response is returned. A successful HEAD makes no GET request.
 *
 * @since 1.0.0
 */
class UrlProbe {

    /**
     * Request a URL with HEAD, falling back to GET when HEAD fails.
     *
     * @since 1.0.0
     *
     * @param string $url  Absolute URL to probe.
     * @param array  $args Request arguments passed to both requests.
     * @param bool   $safe Whether to use the wp_safe_remote_* functions, which
     *                     reject local and private hosts.
     *
     * @return array|WP_Error The HEAD response when its status is below 400,
     *                        otherwise the GET response or error.
     */
    public static function request( string $url, array $args, bool $safe = true ) {
        $response = $safe ? wp_safe_remote_head( $url, $args ) : wp_remote_head( $url, $args );

        if ( ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) < 400 ) {
            return $response;
        }

        return $safe ? wp_safe_remote_get( $url, $args ) : wp_remote_get( $url, $args );
    }
}
