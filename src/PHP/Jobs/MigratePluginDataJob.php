<?php
/**
 * MigratePluginDataJob — imports SEO data from another plugin.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use Exception;
use StatuteSeo\Services\MigrationService;
use StatuteSeo\Services\RankMathMigrationService;
use StatuteSeo\Services\SureRankMigrationService;
use StatuteSeo\Utils\Logger;

/**
 * Background job: migrate SEO data from another plugin.
 *
 * For Rank Math and SureRank: runs settings migration first, then content meta
 * (posts, terms, users, redirects). Other source plugins use the simple
 * MigrationService::migrate_from path.
 *
 * Failures are caught and logged rather than thrown, because migrations are
 * non-idempotent — auto-retry by Action Scheduler could double-write meta or
 * leave a half-finished migration in an inconsistent state.
 *
 * @since 1.0.0 Refactored onto JobInterface/AbstractJob.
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
     * Construct a job instance for dispatch.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Source plugin key (yoast, rankmath, surerank, aio, ...).
     */
    public function __construct( string $plugin_key = '' ) {
        $this->plugin_key = $plugin_key;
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
     * @return array<int, string>
     */
    public function get_args(): array {
        return array( $this->plugin_key );
    }

    /**
     * Run migration from the given plugin key.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Variadic [plugin_key] from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $plugin_key = isset( $args[0] ) ? (string) $args[0] : '';

        try {
            if ( 'rankmath' === $plugin_key ) {
                $this->run_rank_math();
                return;
            }
            if ( 'surerank' === $plugin_key ) {
                $this->run_surerank();
                return;
            }
            // MigrationService::migrate_from() writes its own history entry —
            // do not record again here or every Yoast/AIOSEO migration ends up
            // with two duplicate rows in statute_seo_migration_history.
            $count = MigrationService::migrate_from( $plugin_key );
            Logger::log(
                'migrate',
                'success',
                array(
                    'plugin_key' => $plugin_key,
                    'count'      => $count,
                )
            );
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
     * Two-phase Rank Math migration: settings first, then post meta, term meta, user meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_rank_math(): void {
        RankMathMigrationService::migrate_settings();
        RankMathMigrationService::migrate_role_capabilities();
        $this->finalize_phased_migration(
            'rankmath',
            array(
                'posts'     => RankMathMigrationService::migrate_content_meta(),
                'terms'     => RankMathMigrationService::migrate_term_meta(),
                'users'     => RankMathMigrationService::migrate_user_meta(),
                'redirects' => RankMathMigrationService::migrate_redirections_and_404s(),
            )
        );
    }

    /**
     * Multi-phase SureRank migration: settings, robots.txt, posts, terms, users, redirections.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function run_surerank(): void {
        SureRankMigrationService::migrate_settings();
        SureRankMigrationService::migrate_robots_txt();
        $this->finalize_phased_migration(
            'surerank',
            array(
                'posts'     => SureRankMigrationService::migrate_content_meta(),
                'terms'     => SureRankMigrationService::migrate_term_meta(),
                'users'     => SureRankMigrationService::migrate_user_meta(),
                'redirects' => SureRankMigrationService::migrate_redirections(),
            )
        );
    }

    /**
     * Record history and emit a success log entry for a multi-phase migration.
     *
     * @since 1.0.0
     *
     * @param string                                          $plugin_key Source plugin key.
     * @param array<string, array{migrated: int, total: int}> $phases     Per-phase counters keyed by phase name (posts/terms/users/redirects).
     *
     * @return void
     */
    private function finalize_phased_migration( string $plugin_key, array $phases ): void {
        $total_migrated = 0;
        $total_items    = 0;
        $extra          = array();
        $log_summary    = array(
            'plugin_key' => $plugin_key,
            'settings'   => true,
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
        $extra = array( 'total' => $total_items ) + $extra;
        $this->record_history( $plugin_key, $total_migrated, $extra );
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
