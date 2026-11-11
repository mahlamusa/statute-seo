<?php
/**
 * Lets Statute Cloud callbacks past a site REST lockdown.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Clears a REST authentication error for the Statute Cloud callback route only.
 *
 * Plugins that block anonymous REST requests through rest_authentication_errors
 * would otherwise reject Statute Cloud's server-to-server callbacks before the
 * route's HMAC permission check runs, so paid results would never arrive. The
 * callback stays authenticated by that HMAC check; every other route keeps the
 * error the site configured.
 *
 * @since 1.0.0
 */
final class CallbackLockdownExemption {

    /**
     * Hook the exemption in after every other authentication filter.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'rest_authentication_errors', array( $this, 'allow_cloud_callback' ), PHP_INT_MAX );
    }

    /**
     * Clear an authentication error when the request targets the callback route.
     *
     * @since 1.0.0
     *
     * @param WP_Error|mixed $result Result from earlier rest_authentication_errors filters.
     *
     * @return WP_Error|mixed Null for a callback request that was refused; the result unchanged otherwise.
     */
    public function allow_cloud_callback( $result ) {
        if ( is_wp_error( $result ) && $this->is_cloud_callback_request() ) {
            return null;
        }

        return $result;
    }

    /**
     * Whether the current REST request is dispatched to the callback route.
     *
     * Reads the parsed rest_route query var, which WordPress fills for both
     * pretty /wp-json/ URLs and the ?rest_route= form, and matches it the way
     * the REST server matches routes to handlers.
     *
     * @since 1.0.0
     *
     * @return bool True for a request to the callback route.
     */
    private function is_cloud_callback_request(): bool {
        $route = $GLOBALS['wp']->query_vars['rest_route'] ?? null;
        if ( ! is_string( $route ) ) {
            return false;
        }

        $pattern = '@^/' . WebhookReceiver::ROUTE_NAMESPACE . WebhookReceiver::ROUTE . '$@i';

        return 1 === preg_match( $pattern, untrailingslashit( $route ) );
    }
}
