<?php
namespace SeoMaestro\Jobs;

use Exception;

use SeoMaestro\Services\MigrationService;
use SeoMaestro\Services\RankMathMigrationService;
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
            if ( $plugin_key === 'rankmath' ) {
                self::execute_rank_math();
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
        $posts          = RankMathMigrationService::migrate_content_meta();
        $terms          = RankMathMigrationService::migrate_term_meta();
        $users          = RankMathMigrationService::migrate_user_meta();
        $total_migrated = $posts['migrated'] + $terms['migrated'] + $users['migrated'];
        self::record_history(
            'rankmath',
            $total_migrated,
            array(
                'total'          => $posts['total'] + $terms['total'] + $users['total'],
                'posts_migrated' => $posts['migrated'],
                'posts_total'    => $posts['total'],
                'terms_migrated' => $terms['migrated'],
                'terms_total'    => $terms['total'],
                'users_migrated' => $users['migrated'],
                'users_total'    => $users['total'],
            )
        );
        Logger::log(
            'migrate',
            'success',
            array(
                'plugin_key' => 'rankmath',
                'settings'   => true,
                'posts'      => $posts['migrated'] . '/' . $posts['total'],
                'terms'      => $terms['migrated'] . '/' . $terms['total'],
                'users'      => $users['migrated'] . '/' . $users['total'],
            )
        );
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
