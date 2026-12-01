<?php
/**
 * In-memory pending-job store for tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey\Functions;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Writing\VoiceProfiles;

/**
 * Stubs the transient functions so pending jobs live in `$pending_jobs`, keyed by job ID.
 *
 * Other transients go to `$transients`. Every transient expires once
 * `$clock` reaches its write time plus its expiration, so a test can move
 * the clock forward to see what is still stored later. The connection stamp
 * option lives in `$connection_stamp`, so a test can disconnect with
 * {@see ConnectionStamp::rotate()}. The plugin settings option reads
 * `$settings_option` and the voice profiles option reads `$voice_profiles`,
 * so a test can save settings and a voice; every other option reads as its
 * default.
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
     * Stored connection stamp option.
     *
     * @var string
     */
    protected string $connection_stamp = '';

    /**
     * Stored plugin settings option, grouped like the real one.
     *
     * @var array<string, mixed>
     */
    protected array $settings_option = array();

    /**
     * Stored voice profiles.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $voice_profiles = array();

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
        $this->connection_stamp  = '';

        // Post meta stand-ins read the test's own arrays, so there is no meta cache to drop.
        Functions\when( 'wp_cache_delete' )->justReturn( true );
        Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );

        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' === $name ) {
                    return $this->settings_option;
                }
                if ( VoiceProfiles::OPTION === $name ) {
                    return $this->voice_profiles;
                }
                return ConnectionStamp::OPTION === $name ? $this->connection_stamp : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                if ( ConnectionStamp::OPTION === $name ) {
                    $this->connection_stamp = (string) $value;
                }
                return true;
            }
        );
        Functions\when( 'wp_generate_uuid4' )->alias(
            static function () {
                return uniqid( 'stamp-', true );
            }
        );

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
