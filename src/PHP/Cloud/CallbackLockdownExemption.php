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
 * Clears a REST authentication error for the Statute Cloud callback routes only.
 *
 * Plugins that block anonymous REST requests through rest_authentication_errors
 * would otherwise reject Statute Cloud's server-to-server requests before the
 * routes' own HMAC checks run: paid results would never arrive on the job
 * route, and the ownership challenge on the bare callback route would fail,
 * so the site could not connect. Both routes stay authenticated by their HMAC
 * checks; every other route keeps the error the site configured.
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
     * Clear an authentication error when the request targets a callback route.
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
     * Whether the current REST request is dispatched to a callback route.
     *
     * Reads the parsed rest_route query var, which WordPress fills for both
     * pretty /wp-json/ URLs and the ?rest_route= form, and matches it the way
     * the REST server matches routes to handlers: the job result route and the
     * bare ownership challenge route.
     *
     * @since 1.0.0
     *
     * @return bool True for a request to a callback route.
     */
    private function is_cloud_callback_request(): bool {
        $route = $GLOBALS['wp']->query_vars['rest_route'] ?? null;
        if ( ! is_string( $route ) ) {
            return false;
        }

        $pattern = '@^/' . WebhookReceiver::ROUTE_NAMESPACE . '(?:' . WebhookReceiver::ROUTE . '|' . OwnershipChallenge::ROUTE . ')$@i';

        return 1 === preg_match( $pattern, untrailingslashit( $route ) );
    }
}
