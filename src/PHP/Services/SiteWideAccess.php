<?php
/**
 * Who may make site-wide changes: redirects, migrations and robots.txt.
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
 * settings, role capabilities and robots.txt), and for saving robots.txt.
 * The capabilities the Role Manager hands out, such as Status & Tools or
 * Settings, are not enough for any of them.
 *
 * @since 1.0.0
 */
final class SiteWideAccess {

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
}
