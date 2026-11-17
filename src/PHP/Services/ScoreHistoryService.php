<?php
namespace StatuteSeo\Services;

use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\QueryCache;

defined( 'ABSPATH' ) || exit;

/**
 * Records and retrieves daily site-wide SEO score snapshots.
 *
 * Snapshots are stored in a single option as a rolling 90-day window.
 * One snapshot per calendar date — same-day calls overwrite the existing
 * entry so the cron is safely idempotent.
 *
 * Snapshot shape:
 *   [ 'date' => 'YYYY-MM-DD', 'avg_score' => int, 'posts_audited' => int,
 *     'missing_meta' => int, 'low_score' => int ]
 *
 * @since 1.0.0
 */
class ScoreHistoryService {

    const OPTION_KEY = 'statute_seo_score_history';
    const MAX_DAYS   = 90;

    /**
     * Record (or update) today's snapshot.
     *
     * Computes site-wide SEO stats using direct DB queries against tracked
     * post types, then persists the snapshot into the rolling history option.
     * The stats are cached until a post or post meta changes.
     *
     * @since 1.0.0
     *
     * @return array The recorded snapshot.
     */
    public static function record_snapshot(): array {
        $today = current_time( 'Y-m-d' );

        $tracked   = TrackedPostTypes::get();
        $cache_key = QueryCache::key( 'score_history_stats', array( QueryCache::POSTS ), $tracked );
        $stats     = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $stats ) {
            global $wpdb;
            $in_clause = implode( ', ', array_fill( 0, count( $tracked ), '%s' ) );

            // Scores query — Dynamic IN clause: $in_clause holds only %s placeholders, safe to interpolate.
            $query_scores = "SELECT p.ID, m.meta_value AS score
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
                WHERE p.post_type IN ({$in_clause})
                  AND p.post_status = 'publish'
                  AND m.meta_key = '_statute_seo_score'";
            $rows         = $wpdb->get_results( $wpdb->prepare( $query_scores, ...$tracked ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.

            $scores    = array();
            $low_score = 0;
            foreach ( $rows as $row ) {
                $s        = (int) $row->score;
                $scores[] = $s;
                if ( $s < 40 ) {
                    ++$low_score;
                }
            }
            $posts_audited = count( $scores );
            $avg_score     = $posts_audited ? (int) round( array_sum( $scores ) / $posts_audited ) : 0;

            // Missing meta query — Dynamic IN clause: $in_clause holds only %s placeholders, safe to interpolate.
            $query_missing = "SELECT COUNT(*) FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_statute_seo_meta_description'
                WHERE p.post_type IN ({$in_clause})
                  AND p.post_status = 'publish'
                  AND ( m.meta_value IS NULL OR m.meta_value = '' )";
            $missing_meta  = (int) $wpdb->get_var( $wpdb->prepare( $query_missing, ...$tracked ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Dynamic IN; cached in the object cache.

            $stats = array(
                'avg_score'     => $avg_score,
                'posts_audited' => $posts_audited,
                'missing_meta'  => $missing_meta,
                'low_score'     => $low_score,
            );
            wp_cache_set( $cache_key, $stats, QueryCache::GROUP, QueryCache::TTL );
        }

        $snapshot = array( 'date' => $today ) + $stats;

        $history = self::get_raw_history();

        $history   = array_values( array_filter( $history, static fn( $row ) => $row['date'] !== $today ) );
        $history[] = $snapshot;

        usort( $history, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
        if ( count( $history ) > self::MAX_DAYS ) {
            $history = array_slice( $history, -self::MAX_DAYS );
        }

        update_option( self::OPTION_KEY, $history, false );

        return $snapshot;
    }

    /**
     * Return the last N days of snapshots.
     *
     * @since 1.0.0
     *
     * @param int $days Number of days to return (default 7, max 90).
     *
     * @return array<int, array> List of snapshots, oldest first.
     */
    public static function get_series( int $days = 7 ): array {
        $days    = max( 1, min( self::MAX_DAYS, $days ) );
        $history = self::get_raw_history();
        if ( empty( $history ) ) {
            return array();
        }
        return array_slice( $history, -$days );
    }

    /**
     * Get the raw history array from options.
     *
     * @since 1.0.0
     *
     * @return array<int, array>
     */
    private static function get_raw_history(): array {
        $raw = get_option( self::OPTION_KEY, array() );
        return is_array( $raw ) ? $raw : array();
    }
}
