<?php
/**
 * MigratePluginDataJob — imports SEO data from another plugin.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use Exception;
use StatuteSeo\Services\AioseoMigrationService;
use StatuteSeo\Services\ImportedRedirectWriter;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Services\SEOPressMigrationService;
use StatuteSeo\Services\SureRankMigrationService;
use StatuteSeo\Services\YoastMigrationService;
use StatuteSeo\Utils\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Background job: migrate SEO data from another plugin.
 *
 * Every competitor flows through this job. The job has three phases:
 *
 *   1. Plugin-level settings (title separator, social defaults, webmaster verification
 *      codes, sitemap config, SureRank robots.txt). Skipped when the caller passes
 *      `$migrate_settings = false`.
 *   2. Per-post / per-term / per-user meta and any extras (Rank Math and SureRank
 *      redirects, which go to the Redirections table, and Rank Math 404 logs).
 *      Skipped when the caller passes `$migrate_data = false`.
 *   3. History recording — always runs, with per-phase counters in the entry so the
 *      UI can show "150 posts, 25 terms, 18 settings migrated".
 *
 * Every phase only fills Statute SEO values that are still empty and never
 * changes which modules are enabled.
 *
 * Failures are caught and logged rather than thrown, because migrations are
 * non-idempotent — auto-retry by Action Scheduler could double-write meta or leave a
 * half-finished migration in an inconsistent state.
 *
 * @since 1.0.0
 */
class MigratePluginDataJob extends AbstractJob {

    /**
     * Source plugin key for this job instance.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $plugin_key = '';

    /**
     * Whether to migrate per-post / per-term content meta.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $migrate_data = true;

    /**
     * Whether to migrate plugin-level settings.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $migrate_settings = true;

    /**
     * Construct a job instance for dispatch.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key       Source plugin key (yoast, rankmath, surerank, aio, seopress).
     * @param bool   $migrate_data     Whether to migrate per-post / per-term meta.
     * @param bool   $migrate_settings Whether to migrate plugin-wide settings.
     */
    public function __construct( string $plugin_key = '', bool $migrate_data = true, bool $migrate_settings = true ) {
        $this->plugin_key       = $plugin_key;
        $this->migrate_data     = $migrate_data;
        $this->migrate_settings = $migrate_settings;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_migrate_plugin';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-maintenance';
    }

    /**
     * Arguments for this job instance.
     *
     * @since 1.0.0
     *
     * @return array<int, mixed>
     */
    public function get_args(): array {
        return array( $this->plugin_key, $this->migrate_data, $this->migrate_settings );
    }

    /**
     * Run migration from the given plugin key.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Variadic [plugin_key, migrate_data, migrate_settings] from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $plugin_key             = isset( $args[0] ) ? (string) $args[0] : '';
        $this->migrate_data     = isset( $args[1] ) ? (bool) $args[1] : true;
        $this->migrate_settings = isset( $args[2] ) ? (bool) $args[2] : true;

        try {
            switch ( $plugin_key ) {
                case 'yoast':
                    $this->run_yoast();
                    return;
                case 'aio':
                    $this->run_aioseo();
                    return;
                case 'seopress':
                    $this->run_seopress();
                    return;
                case 'rankmath':
                    $this->run_rank_math();
                    return;
                case 'surerank':
                    $this->run_surerank();
                    return;
                default:
                    Logger::log(
                        'migrate',
                        'error',
                        array(
                            'plugin_key' => $plugin_key,
                            'message'    => 'Unknown plugin key',
                        )
                    );
            }
        } catch ( Exception $e ) {
            Logger::log(
                'migrate',
                'error',
                array(
                    'plugin_key' => $plugin_key,
                    'message'    => $e->getMessage(),
                )
            );
        }
    }

    /**
     * Yoast migration: settings → posts → terms.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_yoast(): void {
        $settings_count = $this->migrate_settings ? YoastMigrationService::migrate_settings() : 0;
        $phases         = array();
        if ( $this->migrate_data ) {
            $phases['posts'] = YoastMigrationService::migrate_content_meta();
            $phases['terms'] = YoastMigrationService::migrate_term_meta();
        }
        $this->finalize_phased_migration( 'yoast', $phases, $settings_count );
    }

    /**
     * AIOSEO migration: settings → posts (postmeta + aioseo_posts table) → terms.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_aioseo(): void {
        $settings_count = $this->migrate_settings ? AioseoMigrationService::migrate_settings() : 0;
        $phases         = array();
        if ( $this->migrate_data ) {
            $phases['posts'] = AioseoMigrationService::migrate_content_meta();
            $phases['terms'] = AioseoMigrationService::migrate_term_meta();
        }
        $this->finalize_phased_migration( 'aio', $phases, $settings_count );
    }

    /**
     * SEOPress migration: settings → posts → terms.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_seopress(): void {
        $settings_count = $this->migrate_settings ? SEOPressMigrationService::migrate_settings() : 0;
        $phases         = array();
        if ( $this->migrate_data ) {
            $phases['posts'] = SEOPressMigrationService::migrate_content_meta();
            $phases['terms'] = SEOPressMigrationService::migrate_term_meta();
        }
        $this->finalize_phased_migration( 'seopress', $phases, $settings_count );
    }

    /**
     * Rank Math migration: settings first, then post, term and user meta, redirects and 404 logs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_rank_math(): void {
        $settings_count = 0;
        if ( $this->migrate_settings ) {
            $settings_count = RankMathMigrationService::migrate_settings();
            RankMathMigrationService::migrate_role_capabilities();
        }
        $phases = array();
        if ( $this->migrate_data ) {
            $phases = array(
                'posts'     => RankMathMigrationService::migrate_content_meta(),
                'terms'     => RankMathMigrationService::migrate_term_meta(),
                'users'     => RankMathMigrationService::migrate_user_meta(),
                'redirects' => RankMathMigrationService::migrate_redirections( self::redirect_writer() ),
                'logs_404'  => RankMathMigrationService::migrate_404_logs(),
            );
        }
        $this->finalize_phased_migration( 'rankmath', $phases, $settings_count );
    }

    /**
     * Multi-phase SureRank migration: settings, robots.txt, posts, terms, users, redirections.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_surerank(): void {
        $settings_count = 0;
        if ( $this->migrate_settings ) {
            $settings_count = SureRankMigrationService::migrate_settings();
            if ( SureRankMigrationService::migrate_robots_txt() ) {
                ++$settings_count;
            }
        }
        $phases = array();
        if ( $this->migrate_data ) {
            $phases = array(
                'posts'     => SureRankMigrationService::migrate_content_meta(),
                'terms'     => SureRankMigrationService::migrate_term_meta(),
                'users'     => SureRankMigrationService::migrate_user_meta(),
                'redirects' => SureRankMigrationService::migrate_redirections( self::redirect_writer() ),
            );
        }
        $this->finalize_phased_migration( 'surerank', $phases, $settings_count );
    }

    /**
     * Build the writer that saves imported redirects to the Redirections table.
     *
     * @since 1.0.0
     *
     * @return ImportedRedirectWriter
     */
    private static function redirect_writer(): ImportedRedirectWriter {
        return new ImportedRedirectWriter( new RedirectionService() );
    }

    /**
     * Record history and emit a success log entry for a multi-phase migration.
     *
     * @since 1.0.0
     *
     * @param string                                          $plugin_key     Source plugin key.
     * @param array<string, array{migrated: int, total: int}> $phases         Per-phase counters keyed by phase name (posts/terms/users/redirects/logs_404).
     * @param int                                             $settings_count Number of plugin-level settings written.
     *
     * @return void
     */
    private function finalize_phased_migration( string $plugin_key, array $phases, int $settings_count = 0 ): void {
        $total_migrated = 0;
        $total_items    = 0;
        $extra          = array();
        $log_summary    = array(
            'plugin_key' => $plugin_key,
            'settings'   => $settings_count,
        );
        foreach ( $phases as $name => $result ) {
            $migrated = (int) ( $result['migrated'] ?? 0 );
            $total    = (int) ( $result['total'] ?? 0 );

            $total_migrated              += $migrated;
            $total_items                 += $total;
            $extra[ $name . '_migrated' ] = $migrated;
            $extra[ $name . '_total' ]    = $total;
            $log_summary[ $name ]         = $migrated . '/' . $total;
        }
        $extra                      = array( 'total' => $total_items ) + $extra;
        $extra['settings_migrated'] = $settings_count;
        $this->record_history( $plugin_key, $total_migrated, $extra );
        // Post-counts in the detection cache are now stale — drop it so the next
        // Status & Tools page load reflects the fresh state.
        delete_transient( 'statute_seo_migration_detection' );
        Logger::log( 'migrate', 'success', $log_summary );
    }

    /**
     * Append an entry to migration history.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Plugin key.
     * @param int    $count      Number of items migrated.
     * @param array  $extra      Optional extra data (e.g. total).
     *
     * @return void
     */
    private function record_history( string $plugin_key, int $count, array $extra = array() ): void {
        $history   = get_option( 'statute_seo_migration_history', array() );
        $entry     = array_merge(
            array(
                'plugin_key' => $plugin_key,
                'date'       => current_time( 'mysql' ),
                'count'      => $count,
            ),
            $extra
        );
        $history[] = $entry;
        update_option( 'statute_seo_migration_history', array_slice( $history, -50 ) );
    }
}
