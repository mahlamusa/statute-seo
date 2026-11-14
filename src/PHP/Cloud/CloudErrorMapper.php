<?php
/**
 * Statute Cloud error mapper.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use WP_Error;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a Statute Cloud error into one the AI buttons can act on.
 *
 * Every AI feature (the Content AI page, the editor drawer AI tab, the Posts
 * list bulk actions, keyword research, internal link suggestions, the cloud
 * audit, OG image generation, bulk titles and descriptions, bulk alt text,
 * the FAQ generator, the content brief and rank tracking) returns cloud
 * errors through this mapper so the browser can open the right dialog.
 *
 * Mapping, from the WP_Error ApiClient returns:
 * - `not_connected`: no stored credentials, a token refresh that failed, or a
 *   401 that survived the refresh. Call to action `connect`.
 * - `insufficient_credits`: HTTP 402, or HTTP 429 with the `credits_exhausted`
 *   code. A 429 without that code is rate limiting and passes through.
 *   Call to action `top_up`.
 * - `plan_required`: HTTP 426 with the `plan_upgrade_required` code. Any other
 *   426 means the plugin is outdated and passes through. Call to action `upgrade`.
 * - `site_locked`: HTTP 423 with the `site_locked` code, sent when the site was
 *   removed from or paused in Statute Cloud. Call to action `connect`.
 * - `organization_locked`: HTTP 423 with the `organization_locked` code, sent
 *   when Statute Cloud suspended or deleted the organization that owns the
 *   site. Reconnecting does not help, so the message says why (from the
 *   `organization_status` Statute Cloud sends) and to contact Statute Cloud
 *   support. Call to action `support`. Adds `support_email`, the support
 *   address Statute Cloud sends with the answer, or an empty string.
 * - `site_moved`: ApiClient did not submit a job because the site address no
 *   longer matches the one Statute Cloud has. Call to action `connect`.
 * - anything else passes through with its own code and message and no call to action.
 *   A 429 `rate_limited` whose `Retry-After` Statute Cloud sent adds when to try again to the message.
 *
 * The REST body built by {@see self::to_rest_response()} is the contract the
 * JavaScript `handleCloudError()` helper reads:
 * `{ code, message, cta, credit_balance, current_plan, required_plan }`,
 * plus `support_email` for a locked organization.
 *
 * @since 1.0.0
 */
final class CloudErrorMapper {

    /**
     * Mapped code: the site is not connected to Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOT_CONNECTED = 'not_connected';

    /**
     * Mapped code: the account does not have enough credits.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const INSUFFICIENT_CREDITS = 'insufficient_credits';

    /**
     * Mapped code: the plan does not include the feature.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PLAN_REQUIRED = 'plan_required';

    /**
     * Mapped code: the site was removed from or paused in Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SITE_LOCKED = 'site_locked';

    /**
     * Mapped code: the site address changed since the site connected to Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SITE_MOVED = 'site_moved';

    /**
     * Mapped code: Statute Cloud suspended or deleted the organization that owns the site.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORGANIZATION_LOCKED = 'organization_locked';

    /**
     * WP_Error codes that mean the site must connect (again).
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const NOT_CONNECTED_CODES = array( 'not_connected', 'refresh_failed' );

    /**
     * Map a cloud error to a code, message and call to action.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by ApiClient or a service that called it.
     *
     * @return array{code: string, message: string, cta: string, status: int, credit_balance: int|null, current_plan: string|null, required_plan: string|null, support_email?: string} Mapped error; `support_email` only for a locked organization.
     */
    public static function map( WP_Error $error ): array {
        $data     = $error->get_error_data();
        $data     = is_array( $data ) ? $data : array();
        $status   = isset( $data['status'] ) ? (int) $data['status'] : 0;
        $api_code = isset( $data['code'] ) ? (string) $data['code'] : '';

        $mapped = array(
            'code'           => (string) $error->get_error_code(),
            'message'        => $error->get_error_message(),
            'cta'            => '',
            'status'         => $status >= 400 ? $status : self::default_status( (string) $error->get_error_code() ),
            'credit_balance' => isset( $data['credit_balance'] ) ? (int) $data['credit_balance'] : null,
            'current_plan'   => isset( $data['current_plan'] ) ? (string) $data['current_plan'] : null,
            'required_plan'  => isset( $data['required_plan'] ) ? (string) $data['required_plan'] : null,
        );

        if ( in_array( $mapped['code'], self::NOT_CONNECTED_CODES, true ) || 401 === $status ) {
            return array_merge(
                $mapped,
                array(
                    'code'    => self::NOT_CONNECTED,
                    'message' => __( 'Connect this site to Statute Cloud to use AI features.', 'statute-seo' ),
                    'cta'     => 'connect',
                    'status'  => 409,
                )
            );
        }

        if ( 402 === $status || ( 429 === $status && 'credits_exhausted' === $api_code ) ) {
            return array_merge(
                $mapped,
                array(
                    'code'    => self::INSUFFICIENT_CREDITS,
                    'message' => __( 'You do not have enough Statute Cloud credits for this. Top up or subscribe to continue.', 'statute-seo' ),
                    'cta'     => 'top_up',
                    'status'  => 402,
                )
            );
        }

        if ( 426 === $status && 'plan_upgrade_required' === $api_code ) {
            return array_merge(
                $mapped,
                array(
                    'code'    => self::PLAN_REQUIRED,
                    'message' => __( 'Your Statute Cloud plan does not include this. Upgrade your plan to use it.', 'statute-seo' ),
                    'cta'     => 'upgrade',
                    'status'  => 426,
                )
            );
        }

        if ( 423 === $status && 'site_locked' === $api_code ) {
            return array_merge(
                $mapped,
                array(
                    'code'    => self::SITE_LOCKED,
                    'message' => __( 'This site was removed from or paused in Statute Cloud. Reconnect it from the settings page.', 'statute-seo' ),
                    'cta'     => 'connect',
                    'status'  => 423,
                )
            );
        }

        if ( 423 === $status && self::ORGANIZATION_LOCKED === $api_code ) {
            return array_merge(
                $mapped,
                array(
                    'code'          => self::ORGANIZATION_LOCKED,
                    'message'       => self::organization_locked_message( isset( $data['organization_status'] ) ? (string) $data['organization_status'] : '' ),
                    'cta'           => 'support',
                    'status'        => 423,
                    'support_email' => self::support_email( $data ),
                )
            );
        }

        $retry_after = RetryAfter::seconds( $error );
        if ( 429 === $status && 'rate_limited' === $api_code && $retry_after > 0 ) {
            $mapped['message'] = rtrim( $mapped['message'] ) . ' ' . RetryAfter::sentence( $retry_after );
        }

        if ( self::SITE_MOVED === $mapped['code'] ) {
            return array_merge(
                $mapped,
                array(
                    'cta'    => 'connect',
                    'status' => 409,
                )
            );
        }

        return $mapped;
    }

    /**
     * Build the REST error response for a cloud error.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by ApiClient or a service that called it.
     *
     * @return WP_REST_Response Response with the mapped error body and its HTTP status.
     */
    public static function to_rest_response( WP_Error $error ): WP_REST_Response {
        $mapped = self::map( $error );
        $status = $mapped['status'];
        unset( $mapped['status'] );

        return new WP_REST_Response( $mapped, $status );
    }

    /**
     * Why the organization is locked and what to do, for the status Statute Cloud reports.
     *
     * Only the known statuses pick a wording; any other value gets the
     * general one and is never shown.
     *
     * @since 1.0.0
     *
     * @param string $status Organization status from the error body: `suspended`, `deleted` or anything else.
     *
     * @return string Translated message.
     */
    private static function organization_locked_message( string $status ): string {
        if ( 'suspended' === $status ) {
            return __( 'Your Statute Cloud organization is suspended, so AI features are paused on every site it owns. Contact Statute Cloud support to find out why and to restore it.', 'statute-seo' );
        }
        if ( 'deleted' === $status ) {
            return __( 'Your Statute Cloud organization was deleted, so this site can no longer use AI features. Contact Statute Cloud support if this is a mistake.', 'statute-seo' );
        }

        return __( 'Your Statute Cloud organization is locked, so AI features are paused. Contact Statute Cloud support to restore it.', 'statute-seo' );
    }

    /**
     * The support address Statute Cloud sent with a locked organization answer.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $data Error data.
     *
     * @return string Valid email address, or an empty string when none was sent.
     */
    private static function support_email( array $data ): string {
        $email = isset( $data['support_email'] ) && is_string( $data['support_email'] ) ? sanitize_email( $data['support_email'] ) : '';

        return '' !== $email && is_email( $email ) ? $email : '';
    }

    /**
     * HTTP status for an error that did not come from a cloud HTTP response.
     *
     * @since 1.0.0
     *
     * @param string $code WP_Error code.
     *
     * @return int HTTP status.
     */
    private static function default_status( string $code ): int {
        return 'cloud_unreachable' === $code ? 503 : 500;
    }
}
