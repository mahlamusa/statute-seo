<?php
/**
 * Errors the Statute SEO abilities return.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

use InvalidArgumentException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the `WP_Error` of each error code an ability can answer with.
 *
 * Every Statute SEO ability reports a failure through one of the codes
 * below, with a translated message written so an AI agent can relay it to a
 * person, the data the code documents and an HTTP status for the REST run
 * route. The data is also written out at the end of the message, because
 * MCP clients receive only the message. Used by the credit guard, the Statute Cloud check, the job status
 * ability, the ability runner and every feature ability (post SEO, site
 * health and audits, redirects and 404s, search data, research and the
 * Statute Cloud AI tools).
 *
 * | Code                      | Data                                  |
 * |---------------------------|---------------------------------------|
 * | `not_connected`           | `connect_url`                         |
 * | `pricing_unavailable`     | none                                  |
 * | `credit_budget_exceeded`  | `estimate`, `max_credits`, `balance`  |
 * | `credit_ceiling_exceeded` | `estimate`, `ceiling`                 |
 * | `insufficient_credits`    | `estimate`, `balance`                 |
 * | `plan_required`           | `plan`                                |
 * | `confirmation_required`   | `reason`                              |
 * | `forbidden_setting`       | `keys`                                |
 * | `module_inactive`         | none                                  |
 * | `job_not_found`           | none                                  |
 * | `job_running`             | `job_id`                              |
 * | `not_found`               | none                                  |
 * | `invalid_input`           | `reason`                              |
 * | `exception`               | none                                  |
 *
 * `exception` answers a run whose callback failed unexpectedly (it threw,
 * or returned something else than an outcome or an error). What was thrown
 * never reaches the agent.
 *
 * @since 1.0.0
 */
final class AbilityError {

    /**
     * HTTP status of each code.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const STATUS = array(
        'not_connected'           => 409,
        'pricing_unavailable'     => 503,
        'credit_budget_exceeded'  => 402,
        'credit_ceiling_exceeded' => 402,
        'insufficient_credits'    => 402,
        'plan_required'           => 402,
        'confirmation_required'   => 409,
        'forbidden_setting'       => 403,
        'module_inactive'         => 409,
        'job_not_found'           => 404,
        'job_running'             => 409,
        'not_found'               => 404,
        'invalid_input'           => 400,
        'exception'               => 500,
    );

    /**
     * Build the error of a code.
     *
     * @since 1.0.0
     *
     * @param string               $code    Error code, one of the table in the class description.
     * @param array<string, mixed> $data    Data the code documents.
     * @param string               $message Translated message to use instead of the code's own, for a
     *                                      service the code's message does not name (Search Console
     *                                      rather than Statute Cloud) or an ability that can say more
     *                                      about its own ceiling refusal, or an empty string.
     *
     * @return WP_Error Error with the translated message, the data and its HTTP status.
     * @throws InvalidArgumentException When the code is not one of the ability error codes.
     */
    public static function create( string $code, array $data = array(), string $message = '' ): WP_Error {
        if ( ! isset( self::STATUS[ $code ] ) ) {
            throw new InvalidArgumentException( sprintf( 'Unknown ability error code %s.', $code ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message, never shown.
        }

        return new WP_Error( $code, ( '' !== $message ? $message : self::message( $code ) ) . self::details( $data ), array( 'status' => self::STATUS[ $code ] ) + $data );
    }

    /**
     * The data written out for the end of the message.
     *
     * MCP clients get only the message of an error, not its data, so the
     * values an agent needs (the estimate, the connect URL, the plan) are
     * repeated in the message as `(key: value, ...)`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $data Data the code documents.
     *
     * @return string Details with a leading space, or an empty string without data.
     */
    private static function details( array $data ): string {
        $parts = array();
        foreach ( $data as $key => $value ) {
            if ( is_array( $value ) ) {
                $value = implode( ', ', array_map( 'strval', $value ) );
            } elseif ( null === $value ) {
                $value = __( 'unknown', 'statute-seo' );
            } elseif ( is_bool( $value ) ) {
                $value = $value ? 'true' : 'false';
            }
            $parts[] = $key . ': ' . $value;
        }

        return $parts ? ' (' . implode( '; ', $parts ) . ')' : '';
    }

    /**
     * Every error code.
     *
     * @since 1.0.0
     *
     * @return string[] Codes.
     */
    public static function codes(): array {
        return array_keys( self::STATUS );
    }

    /**
     * The message of a code.
     *
     * @since 1.0.0
     *
     * @param string $code Error code.
     *
     * @return string Translated message.
     */
    private static function message( string $code ): string {
        switch ( $code ) {
            case 'not_connected':
                return __( 'This site is not connected to Statute Cloud, or Statute Cloud could not be reached. Ask a site administrator to connect it at the connect URL, or try again in a few minutes.', 'statute-seo' );
            case 'pricing_unavailable':
                return __( 'The Statute Cloud prices for this action are not available right now, so nothing was run or charged. Try again in a few minutes.', 'statute-seo' );
            case 'credit_budget_exceeded':
                return __( 'This call could cost more credits than the max_credits you allowed, so nothing was run or charged. Raise max_credits to at least the estimate, or ask for less work.', 'statute-seo' );
            case 'credit_ceiling_exceeded':
                return __( 'This call could cost more credits than this site allows for one agent call, so nothing was run or charged. Ask for less work, or ask a site administrator to raise Max credits per agent call.', 'statute-seo' );
            case 'insufficient_credits':
                return __( 'The Statute Cloud balance is lower than this call could cost, so nothing was run or charged. Ask a site administrator to top up credits.', 'statute-seo' );
            case 'plan_required':
                return __( 'This action needs a higher Statute Cloud plan, so nothing was run or charged. Ask a site administrator to upgrade to the plan named in the error data.', 'statute-seo' );
            case 'confirmation_required':
                return __( 'This change affects how search engines index the whole site, so nothing was saved. Check the reason with a person, then send the call again with confirm set to true.', 'statute-seo' );
            case 'forbidden_setting':
                return __( 'These settings control credit spending and can only be changed in the Statute SEO admin screens, so nothing was saved.', 'statute-seo' );
            case 'module_inactive':
                return __( 'The Statute SEO module this needs is switched off. Ask a site administrator to switch it on in Statute SEO > Modules.', 'statute-seo' );
            case 'job_not_found':
                return __( 'No job with this ID was found. It may have expired after 7 days, it was started by another user, or you may no longer run the ability that started it.', 'statute-seo' );
            case 'job_running':
                return __( 'A job of this kind is already running. Follow it with statute-seo/get-job-status and the job ID in the error data.', 'statute-seo' );
            case 'not_found':
                return __( 'The item was not found.', 'statute-seo' );
            case 'exception':
                return __( 'Something went wrong while running this ability. Try again later. If it keeps happening, a site administrator can turn on WP_DEBUG to write the cause to the PHP error log.', 'statute-seo' );
            default:
                return __( 'The input is not valid for this ability.', 'statute-seo' );
        }
    }
}
