<?php
/**
 * Pending Pro provisioning offer store.
 *
 * @package StatuteSeo\Cloud\Hub
 */

namespace StatuteSeo\Cloud\Hub;

defined( 'ABSPATH' ) || exit;

/**
 * ProOfferStore.
 *
 * Persists a pending "install Pro" offer pushed by the Hub. The offer is
 * surfaced to the admin as a notice; the install is only performed on an
 * explicit one-click admin action. Cleared once Pro is installed or the
 * offer is dismissed.
 *
 * @since 1.0.0
 */
class ProOfferStore {

    /**
     * Option key for the pending Pro offer.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTION_KEY = 'statute_seo_pro_offer';

    /**
     * Whether a Pro offer is currently pending.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function has(): bool {
        $offer = get_option( self::OPTION_KEY, array() );
        return is_array( $offer ) && ! empty( $offer['download_url'] );
    }

    /**
     * Get the pending offer, or null when none is set.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|null
     */
    public function get(): ?array {
        $offer = get_option( self::OPTION_KEY, array() );
        return ( is_array( $offer ) && ! empty( $offer['download_url'] ) ) ? $offer : null;
    }

    /**
     * Persist an offer received from the Hub.
     *
     * Only the fields the installer needs are stored; everything else in the
     * webhook payload is ignored.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload The provision_pro_offer webhook payload.
     *
     * @return void
     */
    public function save( array $payload ): void {
        update_option(
            self::OPTION_KEY,
            array(
                'download_url' => isset( $payload['download_url'] ) ? (string) $payload['download_url'] : '',
                'checksum'     => isset( $payload['checksum'] ) ? (string) $payload['checksum'] : '',
                'version'      => isset( $payload['version'] ) ? (string) $payload['version'] : '',
                'license_key'  => isset( $payload['license_key'] ) ? (string) $payload['license_key'] : '',
                'offered_at'   => time(),
            ),
            false
        );
    }

    /**
     * Forget the pending offer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function clear(): void {
        delete_option( self::OPTION_KEY );
    }
}
