<?php
namespace StatuteSeo;

use StatuteSeo\Database;
use StatuteSeo\Jobs\HourlyMaintenanceJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RecordScoreSnapshotJob;
use StatuteSeo\Settings;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Sitemap\SitemapRouter;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Frontend\IndexNowKeyFile;
use StatuteSeo\Utils\QueryCache;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin activation logic.
 *
 * @since 1.0.0
 */
class Activate {

    /**
     * Run activation tasks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function run(): void {
        if ( class_exists( Database::class ) && method_exists( Database::class, 'install' ) ) {
            Database::install();
        }

        // Seed an empty option: settings store only values that differ from
        // the schema defaults, so importers can tell untouched settings apart.
        if ( false === get_option( 'statute_seo_settings', false ) && class_exists( Settings::class ) ) {
            add_option( 'statute_seo_settings', array() );
        }

        // Schedule recurring background jobs. JobDispatcher::recurring() is a
        // no-op when the action is already pending, so this is safe to re-run.
        JobDispatcher::recurring( new HourlyMaintenanceJob() );
        JobDispatcher::recurring( new RecordScoreSnapshotJob() );

        if ( class_exists( CapabilityManager::class ) ) {
            CapabilityManager::get()->create_capabilities();
        }

        // Set onboarding flag if not already completed (fresh install).
        if ( false === get_option( 'statute_seo_onboarding_complete' ) ) {
            add_option( 'statute_seo_onboarding_complete', false );
        }

        // Instant Indexing is opt-in: create the IndexNow key only for a site that has it on.
        if ( class_exists( IndexNowService::class ) && ModuleRegistry::is_enabled( 'instant-indexing' ) ) {
            $indexnow_service = new IndexNowService();
            $indexnow_service->get_api_key(); // Auto-generates if empty.
        }

        // Flush rewrite rules so sitemap, llms.txt, and IndexNow key file URLs resolve immediately.
        if ( class_exists( SitemapRouter::class ) ) {
            $sitemap_router = new SitemapRouter();
            $sitemap_router->add_rewrite_rules();
        }
        if ( class_exists( LlmsTxtOutput::class ) ) {
            $llms_txt = new LlmsTxtOutput();
            $llms_txt->add_rewrite_rules();
        }
        if ( class_exists( IndexNowKeyFile::class ) ) {
            $indexnow_key_file = new IndexNowKeyFile();
            $indexnow_key_file->add_rewrite_rules();
        }

        flush_rewrite_rules();

        self::cleanup_legacy_audit_data();
    }

    /**
     * Delete pre-redesign audit-related post meta so the new AuditEngine
     * doesn't read stale or wrong-shape data left over from earlier dev
     * builds. Idempotent — safe to re-run on every activation.
     *
     * There are no public users to
     * migrate, so the cleanest path is to wipe legacy rows and force a
     * fresh audit on first access.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function cleanup_legacy_audit_data(): void {
        global $wpdb;

        // Delete every audit-related post meta key the pre-redesign code wrote.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on activation; the cached post reads are invalidated below.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s)",
                '_statute_seo_audit_data',
                '_statute_seo_last_audit',
                '_statute_seo_score'
            )
        );

        // The direct delete skips the meta API, which would invalidate the cached post reads.
        QueryCache::invalidate( QueryCache::POSTS );
    }
}
