<?php
/**
 * In-memory pending-job store for tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey\Functions;
use StatuteSeo\Cloud\PendingJobs;

/**
 * Stubs the transient functions so pending jobs live in `$pending_jobs`, keyed by job ID.
 *
 * Other transients go to `$transients`. Every transient expires once
 * `$clock` reaches its write time plus its expiration, so a test can move
 * the clock forward to see what is still stored later.
 *
 * @since 1.0.0
 */
trait StubsPendingJobs {

    /**
     * Pending jobs keyed by job ID.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $pending_jobs = array();

    /**
     * Other transients keyed by name.
     *
     * @var array<string, mixed>
     */
    protected array $transients = array();

    /**
     * Test clock in seconds; move it forward to let transients expire.
     *
     * @var int
     */
    protected int $clock = 0;

    /**
     * Expiration of every transient, keyed by name, as a `$clock` value.
     *
     * @var array<string, int>
     */
    protected array $transient_expires = array();

    /**
     * Install the transient stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function stub_pending_jobs(): void {
        $this->pending_jobs      = array();
        $this->transients        = array();
        $this->clock             = 0;
        $this->transient_expires = array();

        Functions\when( 'set_transient' )->alias(
            function ( $key, $value, $expiration = 0 ) {
                $this->transient_expires[ $key ] = $expiration > 0 ? $this->clock + $expiration : PHP_INT_MAX;
                if ( 0 === strpos( $key, PendingJobs::PREFIX ) ) {
                    $this->pending_jobs[ substr( $key, strlen( PendingJobs::PREFIX ) ) ] = $value;
                } else {
                    $this->transients[ $key ] = $value;
                }
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                if ( $this->clock >= ( $this->transient_expires[ $key ] ?? PHP_INT_MAX ) ) {
                    return false;
                }
                if ( 0 === strpos( $key, PendingJobs::PREFIX ) ) {
                    return $this->pending_jobs[ substr( $key, strlen( PendingJobs::PREFIX ) ) ] ?? false;
                }
                return $this->transients[ $key ] ?? false;
            }
        );
        // Like WordPress, report whether the transient existed, so a claim by delete can be tested.
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                if ( 0 === strpos( $key, PendingJobs::PREFIX ) ) {
                    $job_id  = substr( $key, strlen( PendingJobs::PREFIX ) );
                    $existed = isset( $this->pending_jobs[ $job_id ] );
                    unset( $this->pending_jobs[ $job_id ] );
                } else {
                    $existed = isset( $this->transients[ $key ] );
                    unset( $this->transients[ $key ] );
                }
                return $existed;
            }
        );
    }
}
