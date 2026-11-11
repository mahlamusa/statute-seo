<?php
/**
 * Per-job claim for Statute Cloud webhook deliveries.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Lets only one webhook delivery of a job apply its result at a time.
 *
 * Statute Connect retries a result webhook that timed out, with a new
 * nonce, while the first delivery may still be applying it. The claim is an
 * {@see OptionLock} named after the job.
 *
 * A claim older than {@see self::STALE_AFTER} was left by a delivery that
 * died (out of memory or time), so a later retry takes it over.
 *
 * @since 1.0.0
 */
final class JobClaim {

    /**
     * Option name prefix, followed by the md5 of the job ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PREFIX = 'statute_seo_job_claim_';

    /**
     * Seconds after which a claim counts as left behind by a crashed delivery.
     *
     * Well above the time an apply takes, and below Connect's later retry
     * delays, so a retry after a crash can still apply the result.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const STALE_AFTER = 5 * MINUTE_IN_SECONDS;

    /**
     * Claim a job for this request.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return string|null Token of the claim this request holds, or null when another delivery holds a fresh one.
     */
    public static function claim( string $job_id ): ?string {
        return OptionLock::acquire( self::name( $job_id ), self::STALE_AFTER );
    }

    /**
     * Release a job's claim.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     * @param string $token  Token returned by {@see self::claim()}.
     *
     * @return void
     */
    public static function release( string $job_id, string $token ): void {
        OptionLock::release( self::name( $job_id ), $token );
    }

    /**
     * Option name of a job's claim.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return string Name; the job ID is hashed so any ID fits the option name column.
     */
    private static function name( string $job_id ): string {
        return self::PREFIX . md5( $job_id );
    }
}
