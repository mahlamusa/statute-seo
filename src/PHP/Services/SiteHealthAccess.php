<?php
/**
 * Access rules for the site health screens.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides who may run the Site Auditor and see or recheck broken links.
 *
 * Shared by the Site Auditor and broken link REST routes and the site health
 * abilities, so both refuse the same users.
 *
 * @since 1.0.0
 */
final class SiteHealthAccess {

    /**
     * Whether the current user may run and read the site audit.
     *
     * @since 1.0.0
     *
     * @return bool True for users with the Site Auditor capability or manage_options.
     */
    public static function can_audit_site(): bool {
        return current_user_can( 'statute_seo_site_auditor' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may see the broken links of the whole site.
     *
     * Users who can open the Site Auditor see its broken links widget, as do
     * users with the settings capability or manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when allowed.
     */
    public static function can_view_broken_links(): bool {
        return current_user_can( 'statute_seo_site_auditor' ) || current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may recheck a broken link.
     *
     * Needs `edit_post` on the post the link was found in. A link that does
     * not exist is refused the same way.
     *
     * @since 1.0.0
     *
     * @param int $link_id Broken link row ID.
     *
     * @return bool True when allowed.
     */
    public static function can_recheck_link( int $link_id ): bool {
        $post_id = ( new BrokenLinkService() )->get_post_id_for_link( $link_id );

        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }
}
