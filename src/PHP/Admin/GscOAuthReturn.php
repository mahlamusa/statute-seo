<?php
/**
 * Return from the Google Search Console consent screen.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use Closure;
use StatuteSeo\Services\GscService;

defined( 'ABSPATH' ) || exit;

/**
 * Finishes connecting Google Search Console when the browser comes back from Google.
 *
 * Statute Cloud sends the browser back to the Search Console page with
 * `statute_gsc_status=ok` and a one-shot `statute_gsc_session` token, or with
 * `statute_gsc_status=error` and an `error_code`. The session is exchanged for
 * the connection, then the browser is redirected to the clean Search Console
 * page with `gsc_connected=1`, or with `gsc_error` holding an error code the
 * page turns into a sentence. Only the code travels in the URL, so a crafted
 * link cannot make the page show text of its choosing.
 *
 * @since 1.0.0
 */
final class GscOAuthReturn {

    /**
     * Query argument Statute Cloud sets to `ok` or `error`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STATUS_ARG = 'statute_gsc_status';

    /**
     * Query argument holding the one-shot session token.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SESSION_ARG = 'statute_gsc_session';

    /**
     * Query argument holding Statute Cloud's or Google's error code.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ERROR_CODE_ARG = 'error_code';

    /**
     * Query argument the Search Console page reads the error code from.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PAGE_ERROR_ARG = 'gsc_error';

    /**
     * Builds the Search Console service when a return needs it.
     *
     * @since 1.0.0
     *
     * @var Closure(): GscService
     */
    private Closure $service_factory;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param Closure $service_factory Returns the GscService that exchanges the session.
     */
    public function __construct( Closure $service_factory ) {
        $this->service_factory = $service_factory;
    }

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'admin_init', array( $this, 'maybe_handle' ) );
    }

    /**
     * Finish the connection and redirect when the request is a return from Google.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_handle(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Return from Statute Cloud; the one-shot session token is the verification.
        $status = isset( $_GET[ self::STATUS_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::STATUS_ARG ] ) ) : '';
        if ( '' === $status ) {
            return;
        }
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'statute_seo_settings' ) ) {
            return;
        }

        $session    = isset( $_GET[ self::SESSION_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SESSION_ARG ] ) ) : '';
        $error_code = isset( $_GET[ self::ERROR_CODE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ERROR_CODE_ARG ] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        wp_safe_redirect( $this->redirect_target( $status, $session, $error_code ) );
        exit;
    }

    /**
     * Finish the connection and work out where to send the browser.
     *
     * @since 1.0.0
     *
     * @param string $status     `ok` or `error`, as Statute Cloud sent it.
     * @param string $session    One-shot session token, empty on an error.
     * @param string $error_code Statute Cloud's or Google's error code, empty on success.
     *
     * @return string Search Console page URL with `gsc_connected` or `gsc_error`.
     */
    public function redirect_target( string $status, string $session, string $error_code ): string {
        $target = admin_url( 'admin.php?page=statute-seo-search-console' );

        if ( 'ok' !== $status ) {
            return add_query_arg( self::PAGE_ERROR_ARG, '' !== $error_code ? $error_code : 'connect_failed', $target );
        }

        $result = ( $this->service_factory )()->handle_oauth_return( $session );
        if ( is_wp_error( $result ) ) {
            return add_query_arg( self::PAGE_ERROR_ARG, sanitize_key( GscService::error_code( $result ) ), $target );
        }

        return add_query_arg( 'gsc_connected', '1', $target );
    }
}
