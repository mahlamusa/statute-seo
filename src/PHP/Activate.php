<?php
namespace SeoMaestro;

use SeoMaestro\Database;
use SeoMaestro\Settings;
use SeoMaestro\RoleManager\CapabilityManager;
use SeoMaestro\Services\IndexNowService;
use SeoMaestro\Sitemap\SitemapRouter;
use SeoMaestro\Frontend\LlmsTxtOutput;
use SeoMaestro\Frontend\IndexNowKeyFile;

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

        if ( false === get_option( 'seo_maestro_settings', false ) && class_exists( Settings::class ) ) {
            add_option( 'seo_maestro_settings', Settings::get_defaults() );
        }

        if ( ! wp_next_scheduled( 'seo_maestro_hourly_maintenance' ) ) {
            wp_schedule_event( time(), 'hourly', 'seo_maestro_hourly_maintenance' );
        }

        if ( class_exists( CapabilityManager::class ) ) {
            CapabilityManager::get()->create_capabilities();
        }

        // Set onboarding flag if not already completed (fresh install).
        if ( false === get_option( 'seo_maestro_onboarding_complete' ) ) {
            add_option( 'seo_maestro_onboarding_complete', false );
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
