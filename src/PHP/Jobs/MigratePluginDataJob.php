<?php
namespace SeoMaestro\Jobs;

use Exception;

use SeoMaestro\Services\MigrationService;
use SeoMaestro\Services\RankMathMigrationService;
use SeoMaestro\Services\SureRankMigrationService;
use SeoMaestro\Utils\Logger;

/**
 * Background job: migrate SEO data from another plugin.
 *
 * For Rank Math: runs settings migration first, then content meta (posts, pages, products, etc.).
 */
class MigratePluginDataJob {

    /**
     * Run migration from the given plugin key (yoast, rankmath, aio).
     *
     * @param string $plugin_key Source plugin key.
     */
    public static function execute( $plugin_key ): void {
        try {
            if ( 'rankmath' === $plugin_key ) {
                self::execute_rank_math();
                return;
            }
            if ( 'surerank' === $plugin_key ) {
                self::execute_surerank();
                return;
            }
            $count = MigrationService::migrate_from( $plugin_key );
            self::record_history( $plugin_key, $count );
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
     */
    private static function execute_rank_math(): void {
        RankMathMigrationService::migrate_settings();
        RankMathMigrationService::migrate_role_capabilities();
        self::finalize_phased_migration(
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
     * Multi-phase SureRank migration: settings, robots.txt, posts, terms, users,
     * redirections.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function execute_surerank(): void {
        SureRankMigrationService::migrate_settings();
        SureRankMigrationService::migrate_robots_txt();
        self::finalize_phased_migration(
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
    private static function finalize_phased_migration( string $plugin_key, array $phases ): void {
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
        self::record_history( $plugin_key, $total_migrated, $extra );
        Logger::log( 'migrate', 'success', $log_summary );
    }

    /**
     * Append an entry to migration history.
     *
     * @param string $plugin_key Plugin key.
     * @param int    $count      Number of items migrated.
     * @param array  $extra      Optional extra data (e.g. total).
     */
    private static function record_history( string $plugin_key, int $count, array $extra = array() ): void {
        $history   = get_option( 'seo_maestro_migration_history', array() );
        $entry     = array_merge(
            array(
                'plugin_key' => $plugin_key,
                'date'       => current_time( 'mysql' ),
                'count'      => $count,
            ),
            $extra
        );
        $history[] = $entry;
        update_option( 'seo_maestro_migration_history', array_slice( $history, -50 ) );
    }
}
