<?php
/**
 * Statute Cloud credit balance for AI agents.
 *
 * @package StatuteSeo\Abilities\CloudAi
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\CloudAi;

use StatuteSeo\Abilities\AbilitiesSetting;
use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Support\CloudRequirement;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The plan, credit balance and action prices of a connected site, from the
 * same Statute Cloud context the AI buttons read, and the site ceiling on
 * the credits one agent call may spend.
 *
 * Billing links are left out: an agent relays the balance, and a person tops
 * up from the Statute SEO screens. A price the cloud does not report is null.
 *
 * @since 1.0.0
 */
class CreditBalance {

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
     * The balance report.
     *
     * @since 1.0.0
     *
     * @return AbilityOutcome|WP_Error Report, or `not_connected` with the connect URL.
     */
    public function report() {
        $context = $this->cloud->connected();
        if ( is_wp_error( $context ) ) {
            return $context;
        }

        $pricing = is_array( $context['pricing'] ?? null ) ? $context['pricing'] : array();

        return AbilityOutcome::of(
            array(
                'connected'            => true,
                'plan'                 => $context['plan'] ?? null,
                'credit_balance'       => $context['credit_balance'] ?? null,
                'credits_per_period'   => $context['credits_per_period'] ?? null,
                'period_renews_at'     => $context['period_renews_at'] ?? null,
                'max_credits_per_call' => AbilitiesSetting::max_credits_per_call(),
                'prices'               => array(
                    'actions'  => $pricing['actions'] ?? null,
                    'optimize' => $pricing['optimize'] ?? null,
                ),
            )
        );
    }
}
