<?php
/**
 * SEO Hub membership state store.
 *
 * @package StatuteSeo\Cloud\Hub
 */

namespace StatuteSeo\Cloud\Hub;

use StatuteSeo\Utils\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * HubStore.
 *
 * Persists the site's read-only SEO Hub membership state in a single
 * option: whether the admin opted in, the Hub-assigned site id, the
 * encrypted per-site shared secret used to sign heartbeats, and the
 * last successful heartbeat timestamp.
 *
 * Kept separate from CredentialStore (cloud OAuth account) because Hub
 * membership is an independent, separately-revocable opt-in — connecting
 * for GSC/AI does not imply agency monitoring.
 *
 * @since 1.0.0
 */
class HubStore {

    /**
     * Option key for Hub membership state.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTION_KEY = 'statute_seo_hub';

    /**
     * Whether the admin has opted into Hub membership.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_enabled(): bool {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw ) && ! empty( $raw['enabled'] );
    }

    /**
     * Whether the site has completed Hub registration (has a site id +
     * shared secret).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_registered(): bool {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw )
            && ! empty( $raw['site_id'] )
            && ! empty( $raw['shared_secret'] );
    }

    /**
     * Hub-assigned site id, or empty string when not registered.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_site_id(): string {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw ) ? (string) ( $raw['site_id'] ?? '' ) : '';
    }

    /**
     * Decrypted shared secret used to sign heartbeats, or empty string.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_shared_secret(): string {
        $raw = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $raw ) || empty( $raw['shared_secret'] ) ) {
            return '';
        }
        $secret = Encryption::decrypt( (string) $raw['shared_secret'] );
        return false === $secret ? '' : (string) $secret;
    }

    /**
     * Last successful heartbeat as a Unix timestamp, or 0.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_last_heartbeat_at(): int {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw ) ? (int) ( $raw['last_heartbeat_at'] ?? 0 ) : 0;
    }

    /**
     * Mark the admin opt-in flag without altering registration data.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether Hub membership is enabled.
     *
     * @return void
     */
    public function set_enabled( bool $enabled ): void {
        $raw            = get_option( self::OPTION_KEY, array() );
        $raw            = is_array( $raw ) ? $raw : array();
        $raw['enabled'] = $enabled;
        update_option( self::OPTION_KEY, $raw, false );
    }

    /**
     * Persist registration credentials returned by the Hub.
     *
     * @since 1.0.0
     *
     * @param string $site_id       Hub-assigned site id.
     * @param string $shared_secret Raw per-site shared secret (stored encrypted).
     *
     * @return void
     */
    public function save_registration( string $site_id, string $shared_secret ): void {
        $raw                  = get_option( self::OPTION_KEY, array() );
        $raw                  = is_array( $raw ) ? $raw : array();
        $raw['enabled']       = true;
        $raw['site_id']       = $site_id;
        $raw['shared_secret'] = Encryption::encrypt( $shared_secret );
        $raw['registered_at'] = time();
        update_option( self::OPTION_KEY, $raw, false );
    }

    /**
     * Record the time of a successful heartbeat.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function touch_heartbeat(): void {
        $raw                      = get_option( self::OPTION_KEY, array() );
        $raw                      = is_array( $raw ) ? $raw : array();
        $raw['last_heartbeat_at'] = time();
        update_option( self::OPTION_KEY, $raw, false );
    }

    /**
     * Forget all Hub membership state (full opt-out).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function clear(): void {
        delete_option( self::OPTION_KEY );
    }
}
