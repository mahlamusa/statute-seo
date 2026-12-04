<?php
/**
 * Who may make site-wide changes: redirects, migrations, robots.txt and settings.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current user may make changes that reach every visitor
 * or crawler of the site.
 *
 * Managing redirects needs manage_options. The same goes for everything that
 * writes redirects some other way, such as the 404 monitor's redirect
 * actions and a migration from another SEO plugin (which also imports
 * settings, role capabilities and robots.txt), for saving robots.txt, for
 * the plugin settings, Search Console, instant indexing and the Role
 * Manager. The capabilities the Role Manager hands out, such as Status &
 * Tools or Settings, are not enough for any of them. The Settings
 * capability only lets a user save the settings of the AI page.
 *
 * @since 1.0.0
 */
final class SiteWideAccess {

    /**
     * Settings groups the Settings capability may write: the ones the AI page saves.
     *
     * AI settings and the house style of AI images. Every other group needs
     * manage_options, including any group added later, so a new group is
     * closed until it is listed here. The Hub sync switch on the AI page is
     * left out: it turns on a daily send of site stats to the Hub, and
     * connecting to Statute Cloud and syncing need manage_options too.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    const DELEGATED_SETTINGS_GROUPS = array( 'content_ai', 'ai_images' );

    /**
     * Whether the current user may manage redirects, run migrations and save robots.txt.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user can manage options.
     */
    public static function can_manage(): bool {
        return current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may write a settings group, given they may save settings at all.
     *
     * @since 1.0.0
     *
     * @param string $group Settings group ID.
     *
     * @return bool True for every group with manage_options, otherwise only for the AI page groups.
     */
    public static function can_write_settings_group( string $group ): bool {
        return self::can_manage() || in_array( $group, self::DELEGATED_SETTINGS_GROUPS, true );
    }
}
