<?php
/**
 * Statute Cloud errors as AI agents get them.
 *
 * @package StatuteSeo\Abilities\CloudAi
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\CloudAi;

use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Cloud\CloudErrorMapper;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the error a Statute Cloud service returned into the error an ability
 * answers with.
 *
 * Used by the AI fix abilities and the research abilities, which call the
 * same services as the screens. A refusal the credit guard also knows
 * (`not_connected`, `insufficient_credits`, `plan_required`) becomes that
 * ability error; any other error keeps the code and message
 * {@see CloudErrorMapper} gives it, so a locked site or organization reads
 * as in the screens, and drops the rest of the cloud answer.
 *
 * @since 1.0.0
 */
class CloudFailure {

    /**
     * Statute Cloud check, for the connect URL of a refusal.
     *
     * @since 1.0.0
     *
     * @var CloudRequirement
     */
    private CloudRequirement $cloud;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CloudRequirement $cloud Statute Cloud check.
     */
    public function __construct( CloudRequirement $cloud ) {
        $this->cloud = $cloud;
    }

    /**
     * The ability error of a Statute Cloud refusal, or the mapped service error.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from a service.
     *
     * @return WP_Error `not_connected`, `insufficient_credits` or `plan_required`, else the mapped code and
     *                  message with an HTTP status and no other data.
     */
    public function error( WP_Error $error ): WP_Error {
        $mapped = CloudErrorMapper::map( $error );
        switch ( $mapped['code'] ) {
            case CloudErrorMapper::NOT_CONNECTED:
            case CloudErrorMapper::SITE_MOVED:
                $context = $this->cloud->connected();

                return is_wp_error( $context ) ? $context : AbilityError::create( 'not_connected', array( 'connect_url' => (string) ( $context['urls']['connect'] ?? '' ) ) );
            case CloudErrorMapper::INSUFFICIENT_CREDITS:
                return AbilityError::create(
                    'insufficient_credits',
                    array(
                        'estimate' => null,
                        'balance'  => $mapped['credit_balance'],
                    )
                );
            case CloudErrorMapper::PLAN_REQUIRED:
                return AbilityError::create( 'plan_required', array( 'plan' => $mapped['required_plan'] ) );
            default:
                // Only the code, message and status reach the agent, as in the REST answer of the screens.
                $data   = $error->get_error_data();
                $status = $mapped['status'];
                if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
                    // A service error without a status refuses the input, such as an Optimize run with no scope.
                    $status = 500 === $status ? 400 : $status;
                }

                return new WP_Error( $mapped['code'], $mapped['message'], array( 'status' => $status ) );
        }
    }
}
