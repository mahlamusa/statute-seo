<?php
/**
 * The Hub sync setting.
 *
 * @package StatuteSeo\Cloud\Hub
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Hub;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Whether a connected site sends its daily site stats to the Statute SEO Hub.
 *
 * Owns the `hub` settings group: its schema, edited on the AI page, and the
 * check the daily heartbeat and the topbar Sync button make before sending.
 * Off by default, so a connected site sends nothing to the Hub until an
 * administrator turns it on.
 *
 * @since 1.0.0
 */
class HubSyncSetting {

    /**
     * Settings group.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GROUP = 'hub';

    /**
     * Field that turns the Hub sync on or off.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FIELD = 'send_daily_stats';

    /**
     * Value when nothing is stored.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    public const DEFAULT_VALUE = false;

    /**
     * Whether the site may send its daily site stats to the Hub.
     *
     * Reads the stored option without building the settings schema, so it is
     * safe before `init`.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool) Settings::get_raw( self::GROUP, self::FIELD, self::DEFAULT_VALUE );
    }

    /**
     * Schema of the `hub` settings group.
     *
     * @since 1.0.0
     *
     * @return array{label: string, description: string, fields: array}
     */
    public static function schema(): array {
        return array(
            'label'       => __( 'Hub sync', 'statute-seo' ),
            'description' => __( 'The daily summary a connected site sends to the Statute SEO Hub.', 'statute-seo' ),
            'fields'      => array(
                self::FIELD => array(
                    'label'   => __( 'Send daily site stats to the Hub', 'statute-seo' ),
                    'help'    => __( 'Off by default. When on, once a day and when you click Sync, the site sends the WordPress and plugin versions, the average SEO score and counts of posts missing meta, low-score posts, audited posts and broken links. No content or personal data. Turn this off to stop the Hub sync.', 'statute-seo' ),
                    'type'    => 'boolean',
                    'default' => self::DEFAULT_VALUE,
                ),
            ),
        );
    }
}
