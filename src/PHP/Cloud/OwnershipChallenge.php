<?php
/**
 * Statute Cloud site ownership challenge.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Answers Statute Cloud's ownership challenge on POST /wp-json/statute-seo/v1/cloud-callback.
 *
 * When the site owner approves a connection, Statute Cloud asks the site at
 * the callback address to confirm it started that connect flow, so a subsite
 * sharing the host cannot enrol another site's address. The site echoes the
 * challenge nonce only when it holds a pending flow for the posted state and
 * the request is signed with that flow's PKCE code challenge.
 *
 * The request is server to server: no WordPress user and no connected account
 * is required, since a first connect has none. Every refusal gets the same
 * answer, so a prober cannot tell which check failed. Nothing is stored or
 * deleted: the OAuth callback still needs the pending flow, and answering a
 * replayed challenge only echoes a nonce the caller already has.
 *
 * @since 1.0.0
 */
final class OwnershipChallenge {

    /**
     * Challenge route within the callback namespace: the bare callback address, with no job id.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ROUTE = '/cloud-callback';

    /**
     * Timestamp tolerance window in seconds (±5 minutes).
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMESTAMP_TOLERANCE = 300;

    /**
     * OAuth client holding the pending connect flows.
     *
     * @since 1.0.0
     *
     * @var OAuthClient
     */
    private OAuthClient $oauth;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param OAuthClient $oauth OAuth client holding the pending connect flows.
     */
    public function __construct( OAuthClient $oauth ) {
        $this->oauth = $oauth;
    }

    /**
     * Register the challenge route with WordPress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            WebhookReceiver::ROUTE_NAMESPACE,
            self::ROUTE,
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle' ),
                // Authenticated by the signature check in handle(), which answers every refusal the same way.
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Answer the challenge with its nonce, or refuse it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request The incoming REST request.
     *
     * @return WP_REST_Response 200 with the nonce when the challenge is valid; 403 otherwise.
     */
    public function handle( WP_REST_Request $request ): WP_REST_Response {
        $timestamp = (string) $request->get_header( 'x-statute-timestamp' );
        $nonce     = (string) $request->get_header( 'x-statute-nonce' );
        $signature = (string) $request->get_header( 'x-statute-signature' );
        $body      = $request->get_body();

        if ( ! $this->is_fresh( $timestamp ) || 1 !== preg_match( '/^[0-9a-f]{64}$/', $nonce ) ) {
            return $this->refuse();
        }

        $payload = json_decode( $body, true );
        $state   = is_array( $payload ) ? ( $payload['state'] ?? null ) : null;
        if ( ! is_string( $state ) || '' === $state ) {
            return $this->refuse();
        }

        $code_challenge = $this->oauth->pending_code_challenge( $state );
        if ( null === $code_challenge || ! hash_equals( $this->sign( $code_challenge, $timestamp, $nonce, $body ), $signature ) ) {
            return $this->refuse();
        }

        return new WP_REST_Response( array( 'nonce' => $nonce ), 200 );
    }

    /**
     * Whether the challenge timestamp is within the tolerance window of the site clock.
     *
     * @since 1.0.0
     *
     * @param string $timestamp Unix seconds from the X-Statute-Timestamp header.
     *
     * @return bool True for a timestamp within the window.
     */
    private function is_fresh( string $timestamp ): bool {
        return ctype_digit( $timestamp ) && abs( time() - (int) $timestamp ) <= self::TIMESTAMP_TOLERANCE;
    }

    /**
     * Compute the signature Statute Cloud sends for a challenge.
     *
     * Same canonical string as result webhooks, keyed with the flow's code challenge.
     *
     * @since 1.0.0
     *
     * @param string $code_challenge PKCE code challenge of the pending flow.
     * @param string $timestamp      X-Statute-Timestamp header value.
     * @param string $nonce          X-Statute-Nonce header value.
     * @param string $body           Raw request body.
     *
     * @return string The expected X-Statute-Signature header value.
     */
    private function sign( string $code_challenge, string $timestamp, string $nonce, string $body ): string {
        return 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $nonce . '.' . $body, $code_challenge );
    }

    /**
     * The single answer for every refused challenge.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response 403 response.
     */
    private function refuse(): WP_REST_Response {
        return new WP_REST_Response( array( 'error' => 'no_pending_connect' ), 403 );
    }
}
