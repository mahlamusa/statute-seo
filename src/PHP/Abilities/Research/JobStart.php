<?php
/**
 * The answer of a research ability start, whether it started a run or follows one already going.
 *
 * @package StatuteSeo\Abilities\Research
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Research;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\Support\AbilityError;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Gives the research abilities one answer for "this is already running".
 *
 * A start that finds its run already going sends and charges nothing and
 * answers a success with `already_running` true and a job that follows that
 * run, as a new start answers with `already_running` false. While another
 * request still holds the start lock, the run it is sending is not recorded
 * yet, so there is nothing to follow: the start is called again each second
 * until that request is done, then follows the run it recorded. The services
 * check for a running run under their lock, so the call made after the wait
 * never sends a second run. Only when the other request is still sending
 * after the wait is `job_running` answered, with nothing sent or charged.
 *
 * @since 1.0.0
 */
class JobStart {

    /**
     * Error code answered while another request is still starting the run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STARTING = 'job_running';

    /**
     * Most one-second waits for another request that is starting the same run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const WAITS = 10;

    /**
     * Waits between two calls of a start.
     *
     * @since 1.0.0
     *
     * @var callable
     */
    private $pause;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param callable $pause Waits between two calls of a start.
     */
    public function __construct( callable $pause ) {
        $this->pause = $pause;
    }

    /**
     * Build the starter that waits a second between two calls.
     *
     * @since 1.0.0
     *
     * @return self Starter.
     */
    public static function create(): self {
        return new self(
            static function (): void {
                sleep( 1 );
            }
        );
    }

    /**
     * Call a start, again while another request is still starting the same run.
     *
     * The in-memory cache of this request is dropped before each new call,
     * when the object cache supports it, so the start reads the run the
     * other request recorded meanwhile, not what this request read before.
     *
     * @since 1.0.0
     *
     * @param callable $start    Starts or follows the run; returns the outcome or the error.
     * @param string   $starting Error code the start answers while another request is starting the run.
     *
     * @return AbilityOutcome|WP_Error The outcome, the error of the start, or `job_running` when the other request is still starting after the wait.
     */
    public function follow( callable $start, string $starting ) {
        $result = $start();
        for ( $wait = 0; $wait < self::WAITS; ++$wait ) {
            if ( ! is_wp_error( $result ) || $starting !== $result->get_error_code() ) {
                return $result;
            }

            ( $this->pause )();
            if ( wp_cache_supports( 'flush_runtime' ) ) {
                wp_cache_flush_runtime();
            }
            $result = $start();
        }

        return is_wp_error( $result ) && $starting === $result->get_error_code() ? self::starting() : $result;
    }

    /**
     * The error while another request is still starting the run.
     *
     * @since 1.0.0
     *
     * @return WP_Error `job_running`, without data; nothing was sent or charged.
     */
    public static function starting(): WP_Error {
        return AbilityError::create( self::STARTING );
    }

    /**
     * The outcome of a start: the job, and whether it follows a run already going.
     *
     * @since 1.0.0
     *
     * @param string $job_id          Job ID.
     * @param bool   $already_running True when the job follows a run already going, so nothing was sent or charged.
     *
     * @return AbilityOutcome Outcome.
     */
    public static function outcome( string $job_id, bool $already_running ): AbilityOutcome {
        return AbilityOutcome::of(
            array(
                'job_id'          => $job_id,
                'already_running' => $already_running,
            )
        )->with_job_id( $job_id );
    }
}
