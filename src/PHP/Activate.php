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

        self::cleanup_legacy_audit_data();
        self::cleanup_legacy_ai_options();
    }

    /**
     * Remove legacy OpenAI, Ahrefs, SEMrush, Moz, and audit-service options.
     *
     * Idempotent — safe to re-run on every activation. Deletes the encrypted
     * OpenAI key option, strips legacy API key fields from the settings option,
     * and cancels any pending OptimizeContentJob Action Scheduler actions.
     *
     * @since 1.0.0 Added as part of Phase B cloud connector (spec 039 section 4.2).
     *
     * @return void
     */
    public static function cleanup_legacy_ai_options(): void {
        // 1. Remove the standalone encrypted OpenAI key option.
        delete_option( 'statute_seo_openai_key_encrypted' );

        // 2. Strip legacy keys from the statute_seo_settings nested option.
        $settings = get_option( 'statute_seo_settings', array() );
        if ( is_array( $settings ) ) {
            $changed = false;

            $api_keys_to_remove = array( 'openai_api_key', 'openai_model', 'rate_limit', 'ahrefs_api_key', 'semrush_api_key', 'moz_api_key' );
            if ( isset( $settings['api'] ) && is_array( $settings['api'] ) ) {
                foreach ( $api_keys_to_remove as $key ) {
                    if ( array_key_exists( $key, $settings['api'] ) ) {
                        unset( $settings['api'][ $key ] );
                        $changed = true;
                    }
                }
            }

            if ( isset( $settings['audit'] ) && is_array( $settings['audit'] ) && array_key_exists( 'audit_service', $settings['audit'] ) ) {
                unset( $settings['audit']['audit_service'] );
                $changed = true;
            }

            if ( $changed ) {
                update_option( 'statute_seo_settings', $settings );
            }
        }

        // 3. Cancel pending OptimizeContentJob Action Scheduler actions.
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'statute_seo_optimize_content' );
            as_unschedule_all_actions( 'statute_seo_optimize_post' );
        }
    }

    /**
     * Delete pre-redesign audit-related post meta so the new AuditEngine
     * doesn't read stale or wrong-shape data left over from earlier dev
     * builds. Idempotent — safe to re-run on every activation.
     *
     * Per spec 039 section 4.2 and 4.4: there are no public users to
     * migrate, so the cleanest path is to wipe legacy rows and force a
     * fresh audit on first access.
     *
     * @since 1.0.0 Added as part of audit engine redesign.
     *
     * @return void
     */
    public static function cleanup_legacy_audit_data(): void {
        global $wpdb;

        // Delete every audit-related post meta key the pre-redesign code wrote.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s)",
                '_statute_seo_audit_data',
                '_statute_seo_last_audit',
                '_statute_seo_score'
            )
        );
    }
}
