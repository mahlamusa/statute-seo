<?php
/**
 * Who may read Search Console data.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current user may read Search Console performance and
 * index coverage.
 *
 * Shared by the Search Console read routes and the search data abilities, so
 * both refuse the same users. Changing the connection needs manage_options
 * ({@see SiteWideAccess::can_manage()}).
 *
 * @since 1.0.0
 */
final class SearchConsoleAccess {

    /**
     * Whether the current user may read Search Console data.
     *
     * @since 1.0.0
     *
     * @return bool True for users with the Settings capability or manage_options.
     */
    public static function can_read(): bool {
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }
}
