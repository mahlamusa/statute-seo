<?php
/**
 * HubHeartbeatJob — daily read-only health heartbeat to the SEO Hub.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Hub\HubStore;
use StatuteSeo\Utils\Logger;

/**
 * Recurring background job that sends one health heartbeat per day.
 *
 * Runs whenever the site is connected to Statute Cloud — connecting is
 * membership in the SEO Hub. Self-healing: a connected site that has no
 * shared secret yet re-registers before sending the heartbeat. Skips entirely
 * when the site is not connected, so it is safe to keep registered.
 *
 * Telemetry flows UP only; this job never receives config. Config sync is a
 * Pro capability that extends this foundation.
 *
 * @since 1.0.0
 */
class HubHeartbeatJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Action Scheduler group used by every Hub job.
     *
     * @since 1.0.0
     */
    public const GROUP = 'statute-seo-hub';

    /**
     * Action Scheduler hook.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_hub_heartbeat';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return self::GROUP;
    }

    /**
     * Re-fire cadence: once per day.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        return DAY_IN_SECONDS;
    }

    /**
     * Delay before the first run.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Send the daily heartbeat.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Action Scheduler arguments (unused).
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        // Connecting to Statute Cloud IS membership in the SEO Hub, so the
        // heartbeat runs whenever the site is connected. A connected site that
        // has no shared secret yet (e.g. connected before the one-connection
        // model) self-registers below.
        $credentials = new CredentialStore();
        if ( ! $credentials->is_connected() ) {
            return;
        }

        $hub    = new HubStore();
        $client = new HubClient( $credentials, $hub );

        $this->with_lock(
            'statute_seo_hub_heartbeat_lock',
            5 * MINUTE_IN_SECONDS,
            function () use ( $hub, $client ) {
                if ( ! $hub->is_registered() ) {
                    $registration = $client->register();
                    if ( is_wp_error( $registration ) ) {
                        Logger::log(
                            'hub_heartbeat',
                            'register_failed',
                            array( 'message' => $registration->get_error_message() )
                        );
                        return;
                    }
                }

                $result = $client->heartbeat();
                if ( is_wp_error( $result ) ) {
                    Logger::log(
                        'hub_heartbeat',
                        'failed',
                        array( 'message' => $result->get_error_message() )
                    );
                    return;
                }

                Logger::log(
                    'hub_heartbeat',
                    'completed',
                    array( 'health_score' => $result['health_score'] ?? null )
                );
            }
        );
    }
}
