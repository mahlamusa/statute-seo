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
 * nonce, while the first delivery may still be applying it. The claim is a
 * row in the options table inserted with INSERT IGNORE: the unique option
 * name makes the insert succeed for one request only. add_option() is not
 * used because it checks for the option through the cache first and then
 * upserts, so two overlapping requests can both get true.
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
     * @return bool True when this request holds the claim, false when another delivery holds a fresh one.
     */
    public static function claim( string $job_id ): bool {
        if ( self::insert( $job_id ) ) {
            return true;
        }

        global $wpdb;
        $held_since = $wpdb->get_var(
            $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::name( $job_id ) )
        );
        if ( null === $held_since || time() - (int) $held_since <= self::STALE_AFTER ) {
            return false;
        }

        // Delete only the stale claim that was read, so of two retries taking it over only one succeeds.
        $removed = $wpdb->delete(
            $wpdb->options,
            array(
                'option_name'  => self::name( $job_id ),
                'option_value' => $held_since,
            )
        );

        return 1 === $removed && self::insert( $job_id );
    }

    /**
     * Release a job's claim.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return void
     */
    public static function release( string $job_id ): void {
        global $wpdb;
        $wpdb->delete( $wpdb->options, array( 'option_name' => self::name( $job_id ) ) );
    }

    /**
     * Insert the claim row unless one exists.
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID.
     *
     * @return bool True when the row was inserted.
     */
    private static function insert( string $job_id ): bool {
        global $wpdb;
        $inserted = $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
                self::name( $job_id ),
                (string) time()
            )
        );

        return 1 === $inserted;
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
