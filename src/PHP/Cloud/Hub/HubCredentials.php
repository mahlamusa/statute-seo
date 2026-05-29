<?php
/**
 * Hub site credentials store.
 *
 * @package StatuteSeo\Cloud\Hub
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Hub;

use StatuteSeo\Utils\Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * Persists and retrieves the Hub site_id and shared_secret.
 *
 * The shared_secret is stored encrypted via Encryption::encrypt() and
 * decrypted on read. Both values live in a single WordPress option so
 * one DB read hydrates the full enrollment state.
 *
 * @since 1.0.0 Added as part of spec 054 (richer audit telemetry / hub heartbeat).
 */
class HubCredentials {

    /**
     * WordPress option key for the hub site enrollment data.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTION_KEY = 'statute_seo_hub_site';

    /**
     * Persist the hub site_id and shared_secret (encrypted).
     *
     * @since 1.0.0
     *
     * @param string $site_id       Hub-assigned site identifier.
     * @param string $shared_secret Plaintext HMAC shared secret returned once on enrollment.
     *
     * @return void
     */
    public function save( string $site_id, string $shared_secret ): void {
        $data = array(
            'site_id'       => $site_id,
            'shared_secret' => Encryption::encrypt( $shared_secret ),
        );
        update_option( self::OPTION_KEY, $data, false );
    }

    /**
     * Return the stored hub site_id, or null when not enrolled.
     *
     * @since 1.0.0
     *
     * @return string|null Hub site identifier or null.
     */
    public function get_site_id(): ?string {
        return $this->get_value( 'site_id' );
    }

    /**
     * Return the decrypted shared secret, or null when not enrolled or decryption fails.
     *
     * @since 1.0.0
     *
     * @return string|null Plaintext shared secret or null.
     */
    public function get_shared_secret(): ?string {
        $stored = $this->get_value( 'shared_secret' );
        if ( null === $stored ) {
            return null;
        }
        $decrypted = Encryption::decrypt( $stored );
        return false !== $decrypted ? $decrypted : null;
    }

    /**
     * Read a single non-empty string value from the enrollment option.
     *
     * @since 1.0.0
     *
     * @param string $key The enrollment data key to read.
     *
     * @return string|null The stored value, or null when absent/empty.
     */
    private function get_value( string $key ): ?string {
        $raw = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $raw ) || empty( $raw[ $key ] ) ) {
            return null;
        }
        return (string) $raw[ $key ];
    }

    /**
     * Return whether this site has completed hub enrollment.
     *
     * @since 1.0.0
     *
     * @return bool True when a site_id and shared_secret are stored.
     */
    public function is_enrolled(): bool {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw ) && ! empty( $raw['site_id'] ) && ! empty( $raw['shared_secret'] );
    }

    /**
     * Delete all stored enrollment data and return to unenrolled state.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function clear(): void {
        delete_option( self::OPTION_KEY );
    }
}
