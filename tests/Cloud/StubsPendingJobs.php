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
 * Other transients go to `$transients`.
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
     * Install the transient stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function stub_pending_jobs(): void {
        $this->pending_jobs = array();
        $this->transients   = array();

        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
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
                if ( 0 === strpos( $key, PendingJobs::PREFIX ) ) {
                    return $this->pending_jobs[ substr( $key, strlen( PendingJobs::PREFIX ) ) ] ?? false;
                }
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                if ( 0 === strpos( $key, PendingJobs::PREFIX ) ) {
                    unset( $this->pending_jobs[ substr( $key, strlen( PendingJobs::PREFIX ) ) ] );
                } else {
                    unset( $this->transients[ $key ] );
                }
                return true;
            }
        );
    }
}
