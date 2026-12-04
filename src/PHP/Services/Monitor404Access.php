<?php
/**
 * Access rules for the 404 monitor.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides who may read the 404 log, tidy it and turn its entries into
 * redirects.
 *
 * Shared by the 404 monitor REST routes and the 404 abilities, so both
 * refuse the same users.
 *
 * @since 1.0.0
 */
final class Monitor404Access {

    /**
     * Whether the current user may read and tidy the 404 log.
     *
     * @since 1.0.0
     *
     * @return bool True for users with the Status & Tools capability or manage_options.
     */
    public static function can_view(): bool {
        return current_user_can( 'statute_seo_status_tools' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may turn 404 log entries into redirects.
     *
     * A redirect from the 404 monitor is served to every visitor, so it
     * needs the same permission as the Redirections screen.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user may manage redirects.
     */
    public static function can_redirect(): bool {
        return SiteWideAccess::can_manage();
    }

    /**
     * Whether the current user may ignore or delete the given log entries.
     *
     * The log permission is enough unless an entry is redirected: ignoring
     * or deleting it switches its redirect off, which needs the redirect
     * permission.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $ids Log entry IDs.
     *
     * @return bool True for users who can manage redirects, or for log users when no entry is redirected.
     */
    public static function can_write_entries( array $ids ): bool {
        if ( self::can_redirect() ) {
            return true;
        }

        if ( ! self::can_view() ) {
            return false;
        }

        return ! ( new Monitor404Service() )->has_redirected_entries( $ids );
    }
}
