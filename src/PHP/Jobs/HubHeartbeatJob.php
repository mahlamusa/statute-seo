<?php
/**
 * HubHeartbeatJob — daily hub telemetry heartbeat.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Hub\HubSyncSetting;

defined( 'ABSPATH' ) || exit;

/**
 * Recurring job that sends daily hub heartbeat telemetry.
 *
 * Dispatches once per day via Action Scheduler. Uses a short transient
 * lock to prevent overlapping runs when a worker is slow. Delegates all
 * telemetry assembly and HTTP logic to HubClient::send_heartbeat().
 *
 * @since 1.0.0
 */
class HubHeartbeatJob extends AbstractJob implements RecurringJobInterface {

    /**
     * Hub client instance used to send the heartbeat.
     *
     * @since 1.0.0
     *
     * @var HubClient
     */
    private HubClient $hub_client;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param HubClient $hub_client Hub client for sending heartbeats.
     */
    public function __construct( HubClient $hub_client ) {
        $this->hub_client = $hub_client;
    }

    /**
     * Action Scheduler hook name.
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
        return 'statute-seo-hub';
    }

    /**
     * Daily cadence.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_interval_seconds(): int {
        return DAY_IN_SECONDS;
    }

    /**
     * Delay first run by one hour after scheduling.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_initial_delay_seconds(): int {
        return HOUR_IN_SECONDS;
    }

    /**
     * Send the hub heartbeat under a short execution lock.
     *
     * Sends nothing while the Hub sync setting is off.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Unused. Required by JobInterface signature.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        unset( $args );

        if ( ! HubSyncSetting::is_enabled() ) {
            return;
        }

        $hub_client = $this->hub_client;

        $this->with_lock(
            'statute_seo_hub_heartbeat_lock',
            600,
            static function () use ( $hub_client ): void {
                $hub_client->send_heartbeat();
            }
        );
    }
}
