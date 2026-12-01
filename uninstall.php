<?php
/**
 * Fired when the plugin is uninstalled (deleted).
 *
 * @package StatuteSeo
 * @since   1.0.0
 */

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\RankingsClient;
use StatuteSeo\Database;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\Services\RankTracking\RankTrackingService;
use StatuteSeo\Utils\QueryCache;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$statute_seo_autoload = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $statute_seo_autoload ) ) {
    require_once $statute_seo_autoload;
}

// Bootstrap Action Scheduler so as_unschedule_all_actions is available below.
$statute_seo_action_scheduler = __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( file_exists( $statute_seo_action_scheduler ) ) {
    require_once $statute_seo_action_scheduler;
}

/**
 * Remove the plugin's data from the current site.
 *
 * Capabilities and scheduled work always go; everything else only when the
 * site chose to delete its data on uninstall. Data in tables every site of a
 * network shares is left to $statute_seo_uninstall_shared.
 *
 * @since 1.0.0
 *
 * @return bool True when the site chose to delete its data on uninstall.
 */
$statute_seo_uninstall_site = static function (): bool {
    global $wpdb;

    // Always remove capabilities.
    if ( class_exists( CapabilityManager::class ) ) {
        CapabilityManager::get()->remove_capabilities();
    }

    // Always clear pending background work, even when the user did not opt in to
    // full data cleanup — leftover scheduled actions for a deleted plugin would
    // fire forever and never find a handler.
    if ( class_exists( JobDispatcher::class ) ) {
        JobDispatcher::unschedule_all_plugin_groups();
    }

    // Only perform full data cleanup if the user opted in.
    $settings   = get_option( 'statute_seo_settings', array() );
    $delete_all = isset( $settings['general']['delete_data_on_uninstall'] ) && $settings['general']['delete_data_on_uninstall'];

    if ( ! $delete_all ) {
        return false;
    }

    // Stop tracking the site's keywords and revoke the cloud token first, while
    // the stored credentials still exist, so Statute Cloud stops charging for
    // daily rank checks and stops treating the site as connected. Best effort:
    // a failed or slow request never stops the cleanup below. The account is read
    // after untracking because that request may have refreshed the token.
    if ( class_exists( CredentialStore::class ) ) {
        $cloud_store = new CredentialStore();
        $cloud_oauth = new OAuthClient( $cloud_store );
        ( new RankTrackingService( new RankingsClient( new ApiClient( $cloud_store, $cloud_oauth ) ), home_url( '/' ) ) )->untrack_all();

        $cloud_account = $cloud_store->get_account();
        if ( $cloud_account ) {
            $cloud_oauth->revoke_token( $cloud_account->get_access_token() );
        }
    }

    // Delete every plugin option, including the encrypted cloud credentials.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'statute_seo_' ) . '%'
        )
    );
    wp_cache_delete( 'alloptions', 'options' );

    // Delete the custom AI writing templates (their meta goes with the prefix delete below).
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_type = %s", 'statute_seo_ai_tpl' ) );

    // Batch delete all post meta with _statute_seo_ prefix.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
            $wpdb->esc_like( '_statute_seo_' ) . '%'
        )
    );

    // Batch delete all term meta with _statute_seo_ prefix.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
            $wpdb->esc_like( '_statute_seo_' ) . '%'
        )
    );

    // Delete all transients and site transients with statute_seo_ prefix. On a
    // single site, site transients are stored in the options table too.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like( '_transient_statute_seo_' ) . '%',
            $wpdb->esc_like( '_transient_timeout_statute_seo_' ) . '%',
            $wpdb->esc_like( '_site_transient_statute_seo_' ) . '%',
            $wpdb->esc_like( '_site_transient_timeout_statute_seo_' ) . '%'
        )
    );

    // Drop every custom table.
    foreach ( Database::tables() as $table ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin tables only when Delete all data on uninstall is on.
        $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
    }

    // The direct deletes above skip the WordPress API, so invalidate the cached reads of the posts and 404 logs tables.
    QueryCache::invalidate( QueryCache::POSTS );
    QueryCache::invalidate( QueryCache::LOGS_404 );

    return true;
};

/**
 * Remove the plugin's data from the tables every site of a network shares.
 *
 * User meta (and, on multisite, the network meta that holds site transients)
 * is shared by every site, so it is deleted once, and only when every site
 * chose to delete its data on uninstall.
 *
 * @since 1.0.0
 *
 * @return void
 */
$statute_seo_uninstall_shared = static function () {
    global $wpdb;

    // Batch delete all user meta with _statute_seo_ prefix.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
            $wpdb->esc_like( '_statute_seo_' ) . '%'
        )
    );

    // On multisite, site transients are stored in the network meta table.
    if ( is_multisite() ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                $wpdb->esc_like( '_site_transient_statute_seo_' ) . '%',
                $wpdb->esc_like( '_site_transient_timeout_statute_seo_' ) . '%'
            )
        );
    }
};

// A network uninstall removes the plugin from every site of the network, and
// each site keeps its own settings, roles, cloud connection and tables. Data
// the sites share goes only when every site chose to delete its data.
if ( is_multisite() ) {
    $statute_seo_all_sites_delete = true;
    foreach ( get_sites(
        array(
            'fields' => 'ids',
            'number' => 0,
        )
    ) as $statute_seo_site_id ) {
        switch_to_blog( $statute_seo_site_id );
        if ( ! $statute_seo_uninstall_site() ) {
            $statute_seo_all_sites_delete = false;
        }
        restore_current_blog();
    }
    if ( $statute_seo_all_sites_delete ) {
        $statute_seo_uninstall_shared();
    }
} elseif ( $statute_seo_uninstall_site() ) {
    $statute_seo_uninstall_shared();
}
