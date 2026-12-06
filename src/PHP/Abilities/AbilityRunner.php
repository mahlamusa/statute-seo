<?php
/**
 * Runs one Statute SEO ability.
 *
 * @package StatuteSeo\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities;

use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The execute callback {@see AbilityRegistrar} registers for every ability.
 *
 * WordPress has already checked the input against the input schema and the
 * permission callback when this runs. Then, in order:
 *
 * 1. The input is cast to the types of the input schema, as the REST route
 *    of WordPress 7.1 does and as WordPress 6.9 and direct calls do not, so
 *    `"12"` reaches the callbacks as 12 and `"true"` as true when the schema
 *    says integer or boolean. A string property stays a string. Input that
 *    cannot be cast is refused with `invalid_input` and not logged. The
 *    permission callback gets the same cast input, or the input as sent
 *    when it cannot be cast, so that refusal is not read as a permission
 *    error.
 * 2. The definition's guards (for example a confirmation check). A refusal
 *    is returned as it is and not logged.
 * 3. {@see CreditGuard}, for an ability that spends credits. A refusal is
 *    not logged; a dry run answers the estimate without running anything.
 * 4. The definition's execute callback, which calls the services. When it
 *    started a job, the cast input is stored with the job, so
 *    `get-job-status` can check the ability's permission for it again.
 * 5. One agent log row for an ability that is not read-only, on success or
 *    failure. An execute callback that throws, or returns something else
 *    than an outcome or an error, is answered and logged as an `exception`
 *    error. A guard, estimator or permission callback that throws is answered
 *    with the same error and not logged, as nothing ran. When the row cannot
 *    be saved, for example because the table is missing, the failure is
 *    written to the PHP error log while `WP_DEBUG` is on.
 * 6. The output of the {@see AbilityOutcome}, which WordPress checks against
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
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CreditGuard          $credits Credit guard.
     * @param AbilityLogRepository $log     Agent log.
     * @param JobRegistry          $jobs    Job registry, which keeps the input of the run that started a job.
     */
    public function __construct( CreditGuard $credits, AbilityLogRepository $log, JobRegistry $jobs ) {
        $this->credits = $credits;
        $this->log     = $log;
        $this->jobs    = $jobs;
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
     */
    public function run( AbilityDefinition $definition, $input ) {
        $input = self::typed_input( $definition, $input );
        if ( is_wp_error( $input ) ) {
            return $input;
        }

        $estimate = null;
        // WordPress 6.9 does not catch what an ability callback throws, so it is answered as an error here.
        try {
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
                $estimate = $decision['estimate'];
            }
        } catch ( Throwable $exception ) {
            return self::exception_error( $exception );
        }

        try {
            $outcome = ( $definition->execute() )( $input );
        } catch ( Throwable $exception ) {
            $outcome = self::exception_error( $exception );
        }
        if ( ! $outcome instanceof AbilityOutcome && ! $outcome instanceof WP_Error ) {
            self::debug_log( sprintf( 'The execute callback of %s must return an AbilityOutcome or a WP_Error.', $definition->name() ) );
            $outcome = AbilityError::create( 'exception' );
        }
        if ( $outcome instanceof AbilityOutcome && '' !== $outcome->job_id() ) {
            $this->jobs->remember_input( $outcome->job_id(), $input );
        }

        if ( ! $definition->is_readonly() ) {
            $this->record( $definition, $outcome, $estimate );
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
        $input = is_array( $input ) ? $input : array();
        $typed = self::typed_input( $definition, $input );
        // Input that cannot be cast is refused by the run as invalid_input; a refusal here would read as a permission error.
        $input = is_wp_error( $typed ) ? $input : $typed;

        try {
            $allowed = ( $definition->permission() )( $input );
        } catch ( Throwable $exception ) {
            return self::exception_error( $exception );
        }

        return $allowed instanceof WP_Error ? $allowed : true === $allowed;
    }

    /**
     * The input cast to the types of the input schema.
     *
     * Uses the sanitizer of WordPress core on input core has validated, so
     * only the type changes: integer and boolean strings become integers and
     * booleans, lists become arrays, and string properties stay strings.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition $definition Ability.
     * @param mixed             $input      Validated input.
     *
     * @return array<string|int, mixed>|WP_Error Cast input, or `invalid_input` with the sanitizer's message as the reason when it refuses it.
     */
    private static function typed_input( AbilityDefinition $definition, $input ) {
        $typed = rest_sanitize_value_from_schema( is_array( $input ) ? $input : array(), $definition->input_schema(), 'input' );
        $error = is_array( $typed ) ? self::first_error( $typed ) : $typed;
        if ( is_array( $typed ) && null === $error ) {
            return $typed;
        }

        $reason = $error instanceof WP_Error ? $error->get_error_message() : __( 'the input is not an object', 'statute-seo' );

        return AbilityError::create( 'invalid_input', array( 'reason' => $reason ) );
    }

    /**
     * The first error a sanitized value holds, at any depth.
     *
     * The sanitizer answers some refusals, such as duplicate items once cast,
     * inside the array it returns.
     *
     * @since 1.0.0
     *
     * @param array<string|int, mixed> $value Sanitized value.
     *
     * @return WP_Error|null The error, or null when there is none.
     */
    private static function first_error( array $value ): ?WP_Error {
        foreach ( $value as $item ) {
            $error = is_array( $item ) ? self::first_error( $item ) : $item;
            if ( $error instanceof WP_Error ) {
                return $error;
            }
        }

        return null;
    }

    /**
     * The error a callback that throws is answered with.
     *
     * The agent gets the generic `exception` error; what was thrown is
     * written to the PHP error log while `WP_DEBUG` is on.
     *
     * @since 1.0.0
     *
     * @param Throwable $exception What the callback threw.
     *
     * @return WP_Error `exception` error.
     */
    private static function exception_error( Throwable $exception ): WP_Error {
        self::debug_log( sprintf( '%s: %s in %s:%d', get_class( $exception ), $exception->getMessage(), $exception->getFile(), $exception->getLine() ) );

        return AbilityError::create( 'exception' );
    }

    /**
     * Write a message to the PHP error log while `WP_DEBUG` is on.
     *
     * @since 1.0.0
     *
     * @param string $message Message.
     *
     * @return void
     */
    private static function debug_log( string $message ): void {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug only, gated on WP_DEBUG.
        error_log( '[statute-seo][abilities] ' . $message );
    }

    /**
     * Record a run in the agent log.
     *
     * A failed run records no credit estimate, as it records no credits; nor
     * does a run of a job ability that started no job, or that followed a run
     * already running (`already_running` true), as it sent nothing to charge
     * for. The object type is the one the run set, if any, and the ability's
     * otherwise.
     *
     * @since 1.0.0
     *
     * @param AbilityDefinition       $definition Ability.
     * @param AbilityOutcome|WP_Error $outcome    What the run produced.
     * @param int|null                $estimate   Credit guard estimate, or null for an ability that spends no credits.
     *
     * @return void
     */
    private function record( AbilityDefinition $definition, $outcome, ?int $estimate ): void {
        $failed   = $outcome instanceof WP_Error;
        $no_job   = ! $failed && '' === $outcome->job_id() && array() !== $definition->job_resolvers();
        $followed = ! $failed && true === ( $outcome->output()['already_running'] ?? null );
        $type     = $failed ? $definition->object_type() : $outcome->object_type() ?? $definition->object_type();

        $saved = $this->log->record(
            array(
                'user_id'         => get_current_user_id(),
                'ability'         => $definition->name(),
                'object_type'     => $type,
                'object_ids'      => $failed ? array() : $outcome->object_ids(),
                'credits'         => $failed ? 0 : $outcome->credits(),
                'credit_estimate' => $failed || $no_job || $followed ? null : $estimate,
                'result'          => $failed ? 'error' : $outcome->result(),
                'error_code'      => $failed ? (string) $outcome->get_error_code() : $outcome->error_code(),
                'job_id'          => $failed ? '' : $outcome->job_id(),
            )
        );
        if ( ! $saved ) {
            self::debug_log( sprintf( 'The agent log row for %s was not saved. Reactivate Statute SEO if the agent log table or one of its columns is missing.', $definition->name() ) );
        }
    }
}
