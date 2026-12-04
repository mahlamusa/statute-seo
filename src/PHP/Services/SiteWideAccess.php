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
 * settings, role capabilities and robots.txt), for saving robots.txt, and
 * for the settings that switch redirects on or off.
 * The capabilities the Role Manager hands out, such as Status & Tools or
 * Settings, are not enough for any of them.
 *
 * @since 1.0.0
 */
final class SiteWideAccess {

    /**
     * Settings groups only users who can make site-wide changes may write.
     *
     * The redirections group switches every redirect on or off. The modules
     * group switches modules on or off, the Redirections and 404 Monitor
     * modules among them, and their redirects stop with them; the Modules
     * page is for administrators only too.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    const SETTINGS_GROUPS = array( 'redirections', 'modules' );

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
