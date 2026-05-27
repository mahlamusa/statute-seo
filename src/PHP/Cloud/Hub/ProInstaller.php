<?php
/**
 * One-click Statute SEO Pro installer.
 *
 * @package StatuteSeo\Cloud\Hub
 */

namespace StatuteSeo\Cloud\Hub;

use Automatic_Upgrader_Skin;
use Plugin_Upgrader;
use StatuteSeo\Cloud\CredentialStore;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * ProInstaller.
 *
 * Performs the admin-initiated one-click install of Statute SEO Pro from a
 * pending Hub offer. Defence in depth before any code runs:
 *
 *   1. The offer must exist (set only by an HMAC-verified Hub webhook).
 *   2. The download host must be on *.statuteseo.com (vendor allow-list).
 *   3. The downloaded zip's sha256 must match the offer's published checksum.
 *
 * Only then is WordPress's own Plugin_Upgrader used to install + activate.
 * The install is never autonomous — it is triggered by an explicit admin
 * click via the REST endpoint.
 *
 * @since 1.0.0
 */
class ProInstaller {

    /**
     * Allowed download host suffix (vendor allow-list).
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ALLOWED_HOST_SUFFIX = '.statuteseo.com';

    /**
     * Pro plugin basename used for activation after install.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const PRO_BASENAME = 'statute-seo-pro/statute-seo-pro.php';

    /**
     * Option key Pro reads its licence key from after install.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const PRO_LICENSE_OPTION = 'statute_seo_pro_license_key';

    /**
     * Cloud OAuth credential store (provides the Bearer token).
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $credentials;

    /**
     * Pending Pro offer store.
     *
     * @since 1.0.0
     *
     * @var ProOfferStore
     */
    private ProOfferStore $offers;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $credentials Cloud OAuth credential store.
     * @param ProOfferStore   $offers      Pending Pro offer store.
     */
    public function __construct( CredentialStore $credentials, ProOfferStore $offers ) {
        $this->credentials = $credentials;
        $this->offers      = $offers;
    }

    /**
     * Install and activate Pro from the pending offer.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Result on success, or error.
     */
    public function install() {
        $offer = $this->offers->get();
        if ( null === $offer ) {
            return new WP_Error(
                'statute_seo_pro_no_offer',
                __( 'There is no pending Pro offer to install.', 'statute-seo' )
            );
        }

        $url = (string) $offer['download_url'];
        if ( ! $this->is_allowed_host( $url ) ) {
            return new WP_Error(
                'statute_seo_pro_host_not_allowed',
                __( 'The Pro download URL is not on an allowed host.', 'statute-seo' )
            );
        }

        $account = $this->credentials->get_account();
        if ( null === $account ) {
            return new WP_Error(
                'statute_seo_pro_not_connected',
                __( 'Connect a Statute SEO cloud account before installing Pro.', 'statute-seo' )
            );
        }

        $package = $this->download_package( $url, $account->get_access_token() );
        if ( is_wp_error( $package ) ) {
            return $package;
        }

        // Fail closed: an empty checksum means we cannot verify integrity, so
        // we refuse rather than install an unverified package.
        $expected = (string) $offer['checksum'];
        if ( '' === $expected || ! hash_equals( $expected, (string) hash_file( 'sha256', $package ) ) ) {
            wp_delete_file( $package );
            return new WP_Error(
                'statute_seo_pro_checksum_mismatch',
                __( 'The downloaded Pro package failed its integrity check.', 'statute-seo' )
            );
        }

        $installed = $this->run_upgrader( $package );
        wp_delete_file( $package );
        if ( is_wp_error( $installed ) ) {
            return $installed;
        }

        if ( ! empty( $offer['license_key'] ) ) {
            update_option( self::PRO_LICENSE_OPTION, (string) $offer['license_key'], false );
        }

        $this->offers->clear();

        return array(
            'installed' => true,
            'version'   => (string) $offer['version'],
        );
    }

    /**
     * Whether the download URL is an https URL on an allowed vendor host.
     *
     * Requires TLS so the paid artifact is never fetched over cleartext, and
     * pins the host to the vendor allow-list to prevent fetching code from an
     * arbitrary origin even if the offer payload were tampered with.
     *
     * @since 1.0.0
     *
     * @param string $url The download URL.
     *
     * @return bool
     */
    private function is_allowed_host( string $url ): bool {
        $parts  = wp_parse_url( $url );
        $scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
        $host   = strtolower( (string) ( $parts['host'] ?? '' ) );

        if ( 'https' !== $scheme || '' === $host ) {
            return false;
        }

        return 'statuteseo.com' === $host || str_ends_with( $host, self::ALLOWED_HOST_SUFFIX );
    }

    /**
     * Download the Pro package to a temp file using the Bearer token.
     *
     * @since 1.0.0
     *
     * @param string $url   The download URL.
     * @param string $token The cloud access token.
     *
     * @return string|WP_Error Temp file path, or error.
     */
    protected function download_package( string $url, string $token ) {
        $tmp = wp_tempnam( 'statute-seo-pro' );
        if ( ! $tmp ) {
            return new WP_Error(
                'statute_seo_pro_tempfile_failed',
                __( 'Could not create a temporary file for the download.', 'statute-seo' )
            );
        }

        $response = wp_remote_get(
            $url,
            array(
                'timeout'  => 60,
                'stream'   => true,
                'filename' => $tmp,
                'headers'  => array(
                    'Authorization'       => 'Bearer ' . $token,
                    'Statute-API-Version' => '1',
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            wp_delete_file( $tmp );
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            wp_delete_file( $tmp );
            return new WP_Error(
                'statute_seo_pro_download_failed',
                __( 'The Pro package download failed.', 'statute-seo' ),
                array( 'status' => $code )
            );
        }

        return $tmp;
    }

    /**
     * Install + activate the package via WordPress's Plugin_Upgrader.
     *
     * @since 1.0.0
     *
     * @param string $package Local path to the downloaded zip.
     *
     * @return true|WP_Error True on success, or error.
     */
    protected function run_upgrader( string $package ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

        $upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
        $result   = $upgrader->install( $package, array( 'overwrite_package' => true ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }
        if ( true !== $result ) {
            return new WP_Error(
                'statute_seo_pro_install_failed',
                __( 'WordPress could not install the Pro package.', 'statute-seo' )
            );
        }

        $activated = activate_plugin( self::PRO_BASENAME );
        if ( is_wp_error( $activated ) ) {
            return $activated;
        }

        return true;
    }
}
