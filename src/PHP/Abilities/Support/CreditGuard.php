<?php
/**
 * Credit budget check for abilities that spend Statute Cloud credits.
 *
 * @package StatuteSeo\Abilities\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Support;

use StatuteSeo\Abilities\AbilitiesSetting;
use StatuteSeo\Abilities\AbilityDefinition;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Decides, before anything runs or is charged, whether a credit-spending
 * ability call may go ahead.
 *
 * Runs for every definition with a credit estimator (the AI fixes, the
 * article wizard, keyword research, content briefs, the cloud audit and rank
 * tracking). The consuming definition supplies the estimator through
 * {@see AbilityDefinition::spends_credits()}; it gets the input and the
 * Statute Cloud context and returns the worst-case credits, or null when the
 * prices it needs are unknown. The checks, in order:
 *
 * 1. `max_credits` is an integer, or an integer string, of 0 or more, else
 *    `invalid_input`.
 * 2. The site is connected ({@see CloudRequirement::connected()}), else
 *    `not_connected`.
 * 3. The estimate is known, else `pricing_unavailable`; the guard never
 *    guesses a price.
 * 4. The plan gate: when the cloud names a minimum plan for the action and
 *    the plan order puts the site's plan below it, `plan_required`. When the
 *    plan, the minimum or the order is unknown the call goes on and Statute
 *    Cloud enforces the gate itself.
 * 5. The estimate is within `max_credits`, else `credit_budget_exceeded`.
 * 6. The estimate is within the site ceiling
 *    ({@see AbilitiesSetting::max_credits_per_call()}), else
 *    `credit_ceiling_exceeded`, with the definition's own message when it
 *    has one ({@see AbilityDefinition::with_ceiling_message()}).
 * 7. A true `dry_run` stops here and answers the estimate. It is read the way
 *    WordPress validates it, so `"true"`, `"1"` and `1` are true as well.
 * 8. The balance covers the estimate, else `insufficient_credits`. An unknown
 *    balance lets the call go on; Statute Cloud refuses it if needed.
 *
 * Nothing is charged on a refusal and refusals are not logged as runs.
 *
 * @since 1.0.0
 */
class CreditGuard {

    /**
     * Statute Cloud check.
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
     * Check a call.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition    $definition Ability with a credit estimator.
     * @param array<string, mixed> $input      Validated input, which the ability runner has cast to the
     *                                         schema. `max_credits` and `dry_run` are still read the way
     *                                         WordPress validates them, so a string form is never misread.
     *
     * @return array{estimate: int, max_credits: int, ceiling: int, balance: int|null, dry_run: bool}|WP_Error The decision to go on, or the refusal.
     */
    public function check( AbilityDefinition $definition, array $input ) {
        $max_credits = $input['max_credits'] ?? null;
        $max_credits = rest_is_integer( $max_credits ) ? (int) $max_credits : null;
        $estimator   = $definition->credit_estimator();
        if ( null === $max_credits || $max_credits < 0 || null === $estimator ) {
            return AbilityError::create( 'invalid_input', array( 'reason' => __( 'max_credits must be an integer of 0 or more', 'statute-seo' ) ) );
        }

        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $estimate = $estimator( $input, $context );
        if ( ! is_int( $estimate ) ) {
            return AbilityError::create( 'pricing_unavailable' );
        }
        $estimate = max( 0, $estimate );

        $plan = $this->missing_plan( $definition->plan_action( $input ), $context );
        if ( '' !== $plan ) {
            return AbilityError::create( 'plan_required', array( 'plan' => $plan ) );
        }

        $balance = is_int( $context['credit_balance'] ?? null ) ? $context['credit_balance'] : null;
        if ( $estimate > $max_credits ) {
            return AbilityError::create(
                'credit_budget_exceeded',
                array(
                    'estimate'    => $estimate,
                    'max_credits' => $max_credits,
                    'balance'     => $balance,
                )
            );
        }

        $ceiling = AbilitiesSetting::max_credits_per_call();
        if ( $estimate > $ceiling ) {
            return AbilityError::create(
                'credit_ceiling_exceeded',
                array(
                    'estimate' => $estimate,
                    'ceiling'  => $ceiling,
                ),
                $definition->ceiling_message()
            );
        }

        $dry_run = $input['dry_run'] ?? false;
        $dry_run = ( is_bool( $dry_run ) || is_string( $dry_run ) || is_int( $dry_run ) ) && rest_sanitize_boolean( $dry_run );
        if ( ! $dry_run && null !== $balance && $balance < $estimate ) {
            return AbilityError::create(
                'insufficient_credits',
                array(
                    'estimate' => $estimate,
                    'balance'  => $balance,
                )
            );
        }

        return array(
            'estimate'    => $estimate,
            'max_credits' => $max_credits,
            'ceiling'     => $ceiling,
            'balance'     => $balance,
            'dry_run'     => $dry_run,
        );
    }

    /**
     * The plan the site needs and lacks for an action.
     *
     * @since 1.0.0
     *
     * @param string               $action  Statute Cloud action, or an empty string.
     * @param array<string, mixed> $context Statute Cloud context.
     *
     * @return string Plan slug, or an empty string when the gate passes or cannot be told.
     */
    private function missing_plan( string $action, array $context ): string {
        $required = '' !== $action ? ( $context['pricing']['required_plans'][ $action ] ?? null ) : null;
        $order    = $context['pricing']['plan_order'] ?? null;
        $plan     = $context['plan'] ?? null;
        if ( ! is_string( $required ) || ! is_array( $order ) || ! is_string( $plan ) ) {
            return '';
        }

        $need = array_search( $required, $order, true );
        $have = array_search( $plan, $order, true );
        if ( false === $need || false === $have ) {
            return '';
        }

        return $have < $need ? $required : '';
    }
}
