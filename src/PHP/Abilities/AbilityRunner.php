<?php
/**
 * Runs one Statute SEO ability.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\CreditGuard;
use Throwable;
use UnexpectedValueException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The execute callback {@see AbilityRegistrar} registers for every ability.
 *
 * WordPress has already checked the input against the input schema and the
 * permission callback when this runs. Then, in order:
 *
 * 1. The definition's guards (for example a confirmation check). A refusal
 *    is returned as it is and not logged.
 * 2. {@see CreditGuard}, for an ability that spends credits. A refusal is
 *    not logged; a dry run answers the estimate without running anything.
 * 3. The definition's execute callback, which calls the services.
 * 4. One agent log row for an ability that is not read-only, on success or
 *    failure. A callback that throws is logged as an `exception` error and
 *    the exception goes on to WordPress, which answers it as an error.
 * 5. The output of the {@see AbilityOutcome}, which WordPress checks against
 *    the output schema.
 *
 * @since 1.0.0
 */
class AbilityRunner {

    /**
     * Credit guard.
     *
     * @since 1.0.0
     *
     * @var CreditGuard
     */
    private CreditGuard $credits;

    /**
     * Agent log.
     *
     * @since 1.0.0
     *
     * @var AbilityLogRepository
     */
    private AbilityLogRepository $log;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CreditGuard          $credits Credit guard.
     * @param AbilityLogRepository $log     Agent log.
     */
    public function __construct( CreditGuard $credits, AbilityLogRepository $log ) {
        $this->credits = $credits;
        $this->log     = $log;
    }

    /**
     * Run an ability.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition $definition Ability.
     * @param mixed             $input      Input WordPress validated against the input schema.
     *
     * @return array<string|int, mixed>|WP_Error Output, or the error.
     * @throws UnexpectedValueException When the execute callback returns something else than an outcome or an error.
     * @throws Throwable When the execute callback throws; the run is logged first.
     */
    public function run( AbilityDefinition $definition, $input ) {
        $input = is_array( $input ) ? $input : array();

        foreach ( $definition->guards() as $guard ) {
            $refusal = $guard( $input );
            if ( $refusal instanceof WP_Error ) {
                return $refusal;
            }
        }

        if ( $definition->spends() ) {
            $decision = $this->credits->check( $definition, $input );
            if ( is_wp_error( $decision ) ) {
                return $decision;
            }
            if ( $decision['dry_run'] ) {
                return array(
                    'dry_run'     => true,
                    'estimate'    => $decision['estimate'],
                    'max_credits' => $decision['max_credits'],
                    'ceiling'     => $decision['ceiling'],
                    'balance'     => $decision['balance'],
                );
            }
        }

        try {
            $outcome = ( $definition->execute() )( $input );
        } catch ( Throwable $exception ) {
            if ( ! $definition->is_readonly() ) {
                $this->record( $definition, new WP_Error( 'exception', $exception->getMessage() ) );
            }
            throw $exception;
        }
        if ( ! $outcome instanceof AbilityOutcome && ! $outcome instanceof WP_Error ) {
            throw new UnexpectedValueException( sprintf( 'The execute callback of %s must return an AbilityOutcome or a WP_Error.', $definition->name() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer message; WordPress turns it into an error.
        }

        if ( ! $definition->is_readonly() ) {
            $this->record( $definition, $outcome );
        }

        return $outcome instanceof WP_Error ? $outcome : $outcome->output();
    }

    /**
     * The permission check WordPress calls, with the input as an array.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition $definition Ability.
     * @param mixed             $input      Input.
     *
     * @return bool|WP_Error Whether the current user may run the ability.
     */
    public function permit( AbilityDefinition $definition, $input ) {
        $allowed = ( $definition->permission() )( is_array( $input ) ? $input : array() );

        return $allowed instanceof WP_Error ? $allowed : true === $allowed;
    }

    /**
     * Record a run in the agent log.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition       $definition Ability.
     * @param AbilityOutcome|WP_Error $outcome    What the run produced.
     *
     * @return void
     */
    private function record( AbilityDefinition $definition, $outcome ): void {
        $failed = $outcome instanceof WP_Error;

        $this->log->record(
            array(
                'user_id'     => get_current_user_id(),
                'ability'     => $definition->name(),
                'object_type' => $definition->object_type(),
                'object_ids'  => $failed ? array() : $outcome->object_ids(),
                'credits'     => $failed ? 0 : $outcome->credits(),
                'result'      => $failed ? 'error' : $outcome->result(),
                'error_code'  => $failed ? (string) $outcome->get_error_code() : '',
                'job_id'      => $failed ? '' : $outcome->job_id(),
            )
        );
    }
}
