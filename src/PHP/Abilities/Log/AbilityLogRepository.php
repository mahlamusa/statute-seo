<?php
/**
 * AI agent log repository.
 *
 * @package StatuteSeo\Abilities\Log
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Log;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the AI agent log table.
 *
 * The ability runner records one row per run of an
 * ability that writes, on success or failure. The Logs > AI agent tab lists
 * rows newest first through {@see self::search()}, the daily prune deletes
 * old rows through {@see self::delete_older_than()}, and the personal data
 * exporter and eraser read and delete a user's rows.
 *
 * @since 1.0.0
 */
class AbilityLogRepository {

    /**
     * Most object IDs kept per row.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_OBJECT_IDS = 500;

    /**
     * Results a row can record.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const RESULTS = array( 'success', 'error', 'partial' );

    /**
     * Most users or abilities offered as filter options.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const FACET_MAX = 200;

    /**
     * Record a run.
     *
     * @since 1.0.0
     *
     * @param array{user_id: int, ability: string, object_type: string, object_ids: array<int, int|string>, credits: int, credit_estimate: int|null, result: string, error_code: string, job_id: string} $run Run; `credit_estimate` is the credit guard's estimate, or null when the run spent no credits.
     *
     * @return bool Whether the row was saved.
     */
    public function record( array $run ): bool {
        global $wpdb;

        $ids = array_slice( array_values( $run['object_ids'] ), 0, self::MAX_OBJECT_IDS );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
        $inserted = $wpdb->insert(
            Database::get_ability_log_table(),
            array(
                'created_at'      => gmdate( 'Y-m-d H:i:s' ),
                'user_id'         => max( 0, $run['user_id'] ),
                'ability'         => substr( $run['ability'], 0, 100 ),
                'object_type'     => in_array( $run['object_type'], AbilityDefinition::OBJECT_TYPES, true ) ? $run['object_type'] : 'none',
                'object_ids'      => (string) wp_json_encode( $ids ),
                'credits'         => max( 0, $run['credits'] ),
                'credit_estimate' => null === $run['credit_estimate'] ? null : max( 0, $run['credit_estimate'] ),
                'result'          => in_array( $run['result'], self::RESULTS, true ) ? $run['result'] : 'error',
                'error_code'      => '' !== $run['error_code'] ? substr( $run['error_code'], 0, 50 ) : null,
                'job_id'          => '' !== $run['job_id'] ? substr( $run['job_id'], 0, 36 ) : null,
            ),
            array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
        );

        return false !== $inserted;
    }

    /**
     * A page of rows, newest first, and how many match.
     *
     * @since 1.0.0
     *
     * @param int    $user_id  User to show, or 0 for every user.
     * @param string $ability  Ability to show, or an empty string for every ability.
     * @param int    $page     Page number, from 1.
     * @param int    $per_page Rows per page.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Rows and the number of matching rows.
     */
    public function search( int $user_id, string $ability, int $page, int $per_page ): array {
        global $wpdb;

        $where = array();
        $args  = array();
        if ( $user_id > 0 ) {
            $where[] = 'user_id = %d';
            $args[]  = $user_id;
        }
        if ( '' !== $ability ) {
            $where[] = 'ability = %s';
            $args[]  = $ability;
        }
        $condition = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
        $table     = Database::get_ability_log_table();

        $sql = "SELECT * FROM %i {$condition} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; the condition is fixed text with every value a placeholder.
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( $table ), $args, array( $per_page, max( 0, $page - 1 ) * $per_page ) ) ), ARRAY_A );

        $count_sql = "SELECT COUNT(*) FROM %i {$condition}";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; the condition is fixed text with every value a placeholder.
        $total = $wpdb->get_var( $wpdb->prepare( $count_sql, array_merge( array( $table ), $args ) ) );

        return array(
            'items' => array_map( array( $this, 'present' ), is_array( $rows ) ? $rows : array() ),
            'total' => (int) $total,
        );
    }

    /**
     * The users who have rows.
     *
     * @since 1.0.0
     *
     * @return int[] User IDs, at most {@see self::FACET_MAX}.
     */
    public function user_ids(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
        $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i ORDER BY user_id ASC LIMIT %d', Database::get_ability_log_table(), self::FACET_MAX ) );

        return array_map( 'intval', is_array( $ids ) ? $ids : array() );
    }

    /**
     * The abilities that have rows.
     *
     * @since 1.0.0
     *
     * @return string[] Ability names, at most {@see self::FACET_MAX}.
     */
    public function abilities(): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
        $names = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ability FROM %i ORDER BY ability ASC LIMIT %d', Database::get_ability_log_table(), self::FACET_MAX ) );

        return array_map( 'strval', is_array( $names ) ? $names : array() );
    }

    /**
     * Delete up to a number of the rows saved before a time, oldest first.
     *
     * @since 1.0.0
     *
     * @param string $before Time, `Y-m-d H:i:s` in UTC.
     * @param int    $limit  Most rows to delete.
     *
     * @return int Rows deleted.
     */
    public function delete_older_than( string $before, int $limit ): int {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
        $deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s ORDER BY created_at ASC LIMIT %d', Database::get_ability_log_table(), $before, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * A page of a user's rows, oldest first.
     *
     * @since 1.0.0
     *
     * @param int $user_id  User.
     * @param int $page     Page number, from 1.
     * @param int $per_page Rows per page.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    public function page_for_user( int $user_id, int $page, int $per_page ): array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', Database::get_ability_log_table(), $user_id, $per_page, max( 0, $page - 1 ) * $per_page ), ARRAY_A );

        return array_map( array( $this, 'present' ), is_array( $rows ) ? $rows : array() );
    }

    /**
     * Delete up to a number of a user's rows.
     *
     * @since 1.0.0
     *
     * @param int $user_id User.
     * @param int $limit   Most rows to delete.
     *
     * @return int Rows deleted.
     */
    public function delete_for_user( int $user_id, int $limit ): int {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
        $deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d', Database::get_ability_log_table(), $user_id, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * A database row with typed fields and the object IDs decoded.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Database row.
     *
     * @return array{id: int, created_at: string, user_id: int, ability: string, object_type: string, object_ids: array<int, int|string>, credits: int, credit_estimate: int|null, result: string, error_code: string, job_id: string} Row.
     */
    private function present( array $row ): array {
        $ids = json_decode( (string) ( $row['object_ids'] ?? '' ), true );

        return array(
            'id'              => (int) $row['id'],
            'created_at'      => (string) $row['created_at'],
            'user_id'         => (int) $row['user_id'],
            'ability'         => (string) $row['ability'],
            'object_type'     => (string) $row['object_type'],
            'object_ids'      => is_array( $ids ) ? array_values( $ids ) : array(),
            'credits'         => (int) $row['credits'],
            'credit_estimate' => isset( $row['credit_estimate'] ) ? (int) $row['credit_estimate'] : null,
            'result'          => (string) $row['result'],
            'error_code'      => (string) $row['error_code'],
            'job_id'          => (string) $row['job_id'],
        );
    }
}
