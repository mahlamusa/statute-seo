<?php
namespace StatuteSeo;

use StatuteSeo\Database;
use StatuteSeo\Settings;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Sitemap\SitemapRouter;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Frontend\IndexNowKeyFile;

/**
 * Handles plugin activation logic.
 */
class Activate {

    /**
     * Run activation tasks.
     */
    public static function run(): void {
        if ( class_exists( Database::class ) && method_exists( Database::class, 'install' ) ) {
            Database::install();
        }

        if ( false === get_option( 'statute_seo_settings', false ) && class_exists( Settings::class ) ) {
            add_option( 'statute_seo_settings', Settings::get_defaults() );
        }

        if ( ! wp_next_scheduled( 'statute_seo_hourly_maintenance' ) ) {
            wp_schedule_event( time(), 'hourly', 'statute_seo_hourly_maintenance' );
        }

        if ( class_exists( CapabilityManager::class ) ) {
            CapabilityManager::get()->create_capabilities();
        }

        // Set onboarding flag if not already completed (fresh install).
        if ( false === get_option( 'statute_seo_onboarding_complete' ) ) {
            add_option( 'statute_seo_onboarding_complete', false );
        }

        // Auto-generate IndexNow API key on activation if not set.
        if ( class_exists( IndexNowService::class ) ) {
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
    }
}
