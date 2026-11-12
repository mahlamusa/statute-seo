<?php
/**
 * Statute Cloud credential store.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Utils\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the statute_seo_cloud_account option.
 *
 * All sensitive token fields (access_token, refresh_token, webhook_secret)
 * are stored encrypted via Encryption::encrypt() and decrypted on read.
 * If decryption fails — which happens when WordPress AUTH_KEY salts are
 * rotated — the option is cleared entirely and the plugin re-enters the
 * disconnected state.
 *
 * @since 1.0.0
 */
class CredentialStore {

    /**
     * WordPress option key used to store cloud account data.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTION_KEY = 'statute_seo_cloud_account';

    /**
     * Per-request memo for {@see is_connected()} so repeated calls within one
     * request only read the WordPress option once. Invalidated whenever the
     * account is written or cleared via {@see save_account()} / {@see disconnect()}.
     *
     * @since 1.0.0
     *
     * @var bool|null
     */
    private static $is_connected_cache = null;

    /**
     * Retrieve the stored account, decrypting tokens.
     *
     * Returns null when not connected or when any encrypted field fails to
     * decrypt (salt rotation detected — store is cleared first).
     *
     * @since 1.0.0
     *
     * @return Account|null The connected account or null.
     */
    public function get_account(): ?Account {
        $raw = get_option( self::OPTION_KEY, array() );

        if ( ! is_array( $raw ) || empty( $raw['connected'] ) ) {
            return null;
        }

        $access_token = Encryption::decrypt( $raw['access_token'] ?? '' );
        if ( false === $access_token ) {
            $this->disconnect();
            return null;
        }

        $refresh_token = Encryption::decrypt( $raw['refresh_token'] ?? '' );
        if ( false === $refresh_token ) {
            $this->disconnect();
            return null;
        }

        // webhook_secret is optional — an empty stored value is a legitimately
        // absent secret, not salt rotation. Treat it as an empty string rather
        // than a decrypt failure so it never wipes an otherwise-valid
        // connection (which would strand the UI on the "Connect" button).
        $stored_secret  = (string) ( $raw['webhook_secret'] ?? '' );
        $webhook_secret = '' === $stored_secret ? '' : Encryption::decrypt( $stored_secret );
        if ( false === $webhook_secret ) {
            $this->disconnect();
            return null;
        }

        return new Account(
            $raw['account_id'] ?? '',
            $raw['email'] ?? '',
            $raw['plan'] ?? 'free',
            $access_token,
            $refresh_token,
            $webhook_secret,
            (int) ( $raw['token_expires_at'] ?? 0 ),
            (int) ( $raw['api_version'] ?? 1 )
        );
    }

    /**
     * Retrieve the stored account, bypassing the object cache.
     *
     * Used while refreshing tokens, when another PHP process may have saved
     * newer tokens after this request first read the option.
     *
     * @since 1.0.0
     *
     * @return Account|null The connected account or null.
     */
    public function get_fresh_account(): ?Account {
        wp_cache_delete( self::OPTION_KEY, 'options' );

        return $this->get_account();
    }

    /**
     * Persist an Account, encrypting all sensitive fields before storage.
     *
     * @since 1.0.0
     *
     * @param Account $account The account to persist.
     *
     * @return void
     */
    public function save_account( Account $account ): void {
        $data = array(
            'connected'        => true,
            'account_id'       => $account->get_account_id(),
            'email'            => $account->get_email(),
            'plan'             => $account->get_plan(),
            'access_token'     => Encryption::encrypt( $account->get_access_token() ),
            'refresh_token'    => Encryption::encrypt( $account->get_refresh_token() ),
            'webhook_secret'   => Encryption::encrypt( $account->get_webhook_secret() ),
            'token_expires_at' => $account->get_token_expires_at(),
            'api_version'      => $account->get_api_version(),
        );

        update_option( self::OPTION_KEY, $data, false );
        self::$is_connected_cache = true;
    }

    /**
     * Remove the stored account and enter disconnected state.
     *
     * Also writes a new connection stamp, because Statute Cloud results are
     * refused from now on: AI jobs, bulk batches and queued statuses from
     * before the disconnect stop counting as running, so the posts can be
     * sent again after reconnecting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function disconnect(): void {
        delete_option( self::OPTION_KEY );
        self::$is_connected_cache = false;
        ConnectionStamp::rotate();
    }

    /**
     * Return whether a valid account is currently stored.
     *
     * @since 1.0.0
     *
     * @return bool True when connected.
     */
    public function is_connected(): bool {
        if ( null !== self::$is_connected_cache ) {
            return self::$is_connected_cache;
        }
        $raw                      = get_option( self::OPTION_KEY, array() );
        self::$is_connected_cache = is_array( $raw ) && ! empty( $raw['connected'] );
        return self::$is_connected_cache;
    }
}
