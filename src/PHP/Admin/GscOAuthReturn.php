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
use StatuteSeo\Services\SiteWideAccess;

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
 * The return URL carries a nonce made when the user starts connecting, which
 * Statute Cloud keeps when it adds its own arguments. A return without a
 * valid nonce for the current user is refused before the session is
 * exchanged, so a link someone else started cannot connect this site.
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
     * Query argument holding the nonce made when the user started connecting.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NONCE_ARG = 'statute_gsc_nonce';

    /**
     * Nonce action for starting and finishing the Search Console connection.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NONCE_ACTION = 'statute_seo_gsc_connect';

    /**
     * Error code sent to the Search Console page when the nonce is missing or invalid.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const INVALID_NONCE_ERROR = 'return_not_verified';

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
     * Search Console page URL Statute Cloud sends the browser back to.
     *
     * Carries a nonce for the current user, checked by {@see self::handle_request()}
     * when the browser comes back.
     *
     * @since 1.0.0
     *
     * @return string Search Console page URL with the nonce argument.
     */
    public static function return_url(): string {
        return add_query_arg( self::NONCE_ARG, wp_create_nonce( self::NONCE_ACTION ), self::page_url() );
    }

    /**
     * Finish the connection and redirect when the request is a return from Google.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_handle(): void {
        $target = $this->handle_request();
        if ( null === $target ) {
            return;
        }

        wp_safe_redirect( $target );
        exit;
    }

    /**
     * Check a return from Google and work out where to send the browser.
     *
     * Only a user with manage_options, the capability the connect route
     * needs, coming back with the nonce made when they started connecting,
     * gets the session exchanged.
     *
     * @since 1.0.0
     *
     * @return string|null Search Console page URL to redirect to, or null when the request is not a return this user may finish.
     */
    public function handle_request(): ?string {
        if ( ! isset( $_GET[ self::STATUS_ARG ] ) ) {
            return null;
        }
        if ( ! SiteWideAccess::can_manage() ) {
            return null;
        }

        $nonce = isset( $_GET[ self::NONCE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NONCE_ARG ] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
            return add_query_arg( self::PAGE_ERROR_ARG, self::INVALID_NONCE_ERROR, self::page_url() );
        }

        $status     = sanitize_key( wp_unslash( $_GET[ self::STATUS_ARG ] ) );
        $session    = isset( $_GET[ self::SESSION_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::SESSION_ARG ] ) ) : '';
        $error_code = isset( $_GET[ self::ERROR_CODE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ERROR_CODE_ARG ] ) ) : '';

        return $this->redirect_target( $status, $session, $error_code );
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
        $target = self::page_url();

        if ( 'ok' !== $status ) {
            return add_query_arg( self::PAGE_ERROR_ARG, '' !== $error_code ? $error_code : 'connect_failed', $target );
        }

        $result = ( $this->service_factory )()->handle_oauth_return( $session );
        if ( is_wp_error( $result ) ) {
            return add_query_arg( self::PAGE_ERROR_ARG, sanitize_key( GscService::error_code( $result ) ), $target );
        }

        return add_query_arg( 'gsc_connected', '1', $target );
    }

    /**
     * Search Console page URL without query arguments of the connection.
     *
     * Also the connect URL the search data abilities give while Search
     * Console is not connected.
     *
     * @since 1.0.0
     *
     * @return string Search Console page URL.
     */
    public static function page_url(): string {
        return admin_url( 'admin.php?page=statute-seo-search-console' );
    }
}
