<?php
/**
 * UnsubscribeHandler — public unsubscribe endpoint for email reports.
 *
 * @package StatuteSeo\Email
 * @since   1.0.0
 */

namespace StatuteSeo\Email;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the per-recipient unsubscribe link embedded in every report email.
 *
 * The link carries an HMAC-signed token derived from the recipient's email
 * address and the site's auth salt. When the user visits the URL, the token
 * is verified and (on match) the address is removed from the
 * email_reports.recipients list without requiring a login.
 *
 * @since 1.0.0
 */
class UnsubscribeHandler {

    /**
     * Query var that signals an unsubscribe request.
     *
     * @since 1.0.0
     */
    private const QUERY_FLAG = 'statute_seo_unsubscribe';

    /**
     * Per-email HMAC namespace; mixed into wp_salt() to scope tokens to this feature.
     *
     * @since 1.0.0
     */
    private const TOKEN_SCOPE = '|statute-seo-email-reports-unsubscribe';

    /**
     * Generate an unsubscribe token for an email address.
     *
     * @since 1.0.0
     *
     * @param string $email Recipient address.
     *
     * @return string HMAC-SHA256 hex digest.
     */
    public static function generate_token( string $email ): string {
        return hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) . self::TOKEN_SCOPE );
    }

    /**
     * Verify an unsubscribe token in constant time.
     *
     * @since 1.0.0
     *
     * @param string $email Recipient address.
     * @param string $token Token from the URL.
     *
     * @return bool True if the token matches what we would have generated.
     */
    public static function verify_token( string $email, string $token ): bool {
        if ( '' === $email || '' === $token ) {
            return false;
        }
        return hash_equals( self::generate_token( $email ), $token );
    }

    /**
     * Build the absolute unsubscribe URL for a recipient.
     *
     * @since 1.0.0
     *
     * @param string $email Recipient address.
     *
     * @return string URL with statute_seo_unsubscribe / email / token query vars.
     */
    public static function build_url( string $email ): string {
        return add_query_arg(
            array(
                self::QUERY_FLAG => '1',
                'email'          => rawurlencode( $email ),
                'token'          => self::generate_token( $email ),
            ),
            home_url( '/' )
        );
    }

    /**
     * Wire the handler into WordPress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'template_redirect', array( $this, 'maybe_handle' ) );
    }

    /**
     * Inspect the incoming request and process an unsubscribe if applicable.
     *
     * Runs on every front-end request, so the first check is a cheap query-var
     * presence test. Token verification, settings read, and persistence only
     * happen when the request actually targets this endpoint.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_handle(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Unsubscribe is intentionally login-free; the per-recipient HMAC token authenticates the request.
        if ( ! isset( $_GET[ self::QUERY_FLAG ] ) ) {
            return;
        }

        $email = isset( $_GET['email'] ) ? sanitize_email( wp_unslash( (string) $_GET['email'] ) ) : '';
        $token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['token'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( '' === $email || ! is_email( $email ) || ! self::verify_token( $email, $token ) ) {
            $this->render_result( false, __( 'This unsubscribe link is invalid or has expired.', 'statute-seo' ) );
            return;
        }

        $group      = Settings::get_group( 'email_reports' );
        $recipients = isset( $group['recipients'] ) && is_array( $group['recipients'] ) ? $group['recipients'] : array();
        $lowered    = strtolower( $email );
        $filtered   = array();
        foreach ( $recipients as $existing ) {
            if ( is_string( $existing ) && strtolower( $existing ) !== $lowered ) {
                $filtered[] = $existing;
            }
        }

        if ( count( $filtered ) !== count( $recipients ) ) {
            Settings::update_from_nested( array( 'email_reports' => array( 'recipients' => $filtered ) ) );
        }

        $this->render_result(
            true,
            sprintf(
                /* translators: %s: email address that was unsubscribed. */
                __( '%s has been removed from Statute SEO email reports.', 'statute-seo' ),
                $email
            )
        );
    }

    /**
     * Output a minimal confirmation page and exit.
     *
     * @since 1.0.0
     *
     * @param bool   $success Whether the unsubscribe succeeded.
     * @param string $message Human-readable result message.
     *
     * @return void
     */
    private function render_result( bool $success, string $message ): void {
        $title = $success
            ? __( 'Unsubscribed', 'statute-seo' )
            : __( 'Unsubscribe failed', 'statute-seo' );

        wp_die(
            esc_html( $message ),
            esc_html( $title ),
            array(
                'response'  => $success ? 200 : 400,
                'back_link' => false,
            )
        );
    }
}
