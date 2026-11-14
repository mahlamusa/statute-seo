<?php
/**
 * AI run history repository.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the AI runs table.
 *
 * Every finished or stopped Content AI run is one row, stored on this site
 * for the user who ran it. A run that Statute Cloud identified (`cloud_run_id`)
 * is saved once: saving it again, for example when the browser retries or the
 * webhook of a background job repeats, updates the row instead of adding one.
 * The History tab lists runs newest first through {@see self::search()}, and
 * the daily pruning deletes old runs through {@see self::delete_older_than()}.
 *
 * @since 1.0.0
 */
class HistoryRepository {

    /**
     * Columns written as numbers; every other column is text.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const INT_COLUMNS = array( 'user_id', 'post_id', 'words', 'credits' );

    /**
     * Columns a second save of the same run leaves as they are.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const KEPT_COLUMNS = array( 'user_id', 'cloud_run_id', 'created_at' );

    /**
     * Characters of the output read for the excerpt of a run in a list.
     *
     * More than the excerpt shows, because the HTML tags are removed first.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const EXCERPT_SOURCE = 1000;

    /**
     * Characters of plain text in the excerpt of a run in a list.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const EXCERPT_LENGTH = 200;

    /**
     * Most users or tools offered as filter options.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const FACET_MAX = 200;

    /**
     * Save a run.
     *
     * A run with a cloud run ID is written in one statement that inserts it
     * or, when the user already has a row for that ID, updates that row. The
     * unique key on (user_id, cloud_run_id) makes this hold even when two
     * saves of the run arrive at the same time. A run without a cloud run ID
     * is always a new row.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Clean row from {@see RunSanitizer::clean()}.
     *
     * @return int ID of the saved row, or 0 when it could not be saved.
     */
    public function save( array $row ): int {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        $row  += array( 'created_at' => gmdate( 'Y-m-d H:i:s' ) );

        if ( '' === $row['cloud_run_id'] ) {
            $row['cloud_run_id'] = null;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
            $inserted = $wpdb->insert( $table, $row );

            return false === $inserted ? 0 : (int) $wpdb->insert_id;
        }

        $columns = array_keys( $row );
        $values  = array();
        $updates = array( 'id = LAST_INSERT_ID(id)' );
        foreach ( $columns as $column ) {
            $values[] = in_array( $column, self::INT_COLUMNS, true ) ? '%d' : '%s';
            if ( ! in_array( $column, self::KEPT_COLUMNS, true ) ) {
                $updates[] = "{$column} = VALUES({$column})";
            }
        }

        // VALUES() is what MariaDB supports; MySQL 8 deprecates it but still runs it.
        $sql = "INSERT INTO {$table} (" . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $values ) . ') ON DUPLICATE KEY UPDATE ' . implode( ', ', $updates );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; column names are the sanitizer's fixed keys and every value is a placeholder.
        $saved = $wpdb->query( $wpdb->prepare( $sql, array_values( $row ) ) );

        return false === $saved ? 0 : (int) $wpdb->insert_id;
    }

    /**
     * A user's run that Statute Cloud identified.
     *
     * @since 1.0.0
     *
     * @param int    $user_id      User.
     * @param string $cloud_run_id Statute Cloud run ID, or the job ID of a background run.
     *
     * @return array<string, mixed>|null The run, or null when the user has none with that ID.
     */
    public function find_by_cloud_run_id( int $user_id, string $cloud_run_id ): ?array {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND cloud_run_id = %s LIMIT 1", $user_id, $cloud_run_id ), ARRAY_A );

        return is_array( $row ) ? $this->present( $row ) : null;
    }

    /**
     * A run by its ID.
     *
     * @since 1.0.0
     *
     * @param int $id Run ID.
     *
     * @return array<string, mixed>|null The run, or null when there is none.
     */
    public function find( int $id ): ?array {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

        return is_array( $row ) ? $this->present( $row ) : null;
    }

    /**
     * A page of the runs that match a filter, newest first, and how many match.
     *
     * The page holds a summary of each run: every column except the input
     * and the sources, and the start of the output instead of all of it, so
     * a page of long articles stays small.
     *
     * @since 1.0.0
     *
     * @param HistoryFilter $filter   Filter.
     * @param int           $page     Page number, from 1.
     * @param int           $per_page Runs per page.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int} Runs and the number of matching runs.
     */
    public function search( HistoryFilter $filter, int $page, int $per_page ): array {
        global $wpdb;

        $table                = Database::get_ai_runs_table();
        list( $where, $args ) = $filter->where();

        $columns = 'id, user_id, post_id, kind, tool, voice_id, language, tier, words, credits, status, cloud_run_id, created_at, SUBSTRING(output, 1, ' . self::EXCERPT_SOURCE . ') AS excerpt';
        $sql     = "SELECT {$columns} FROM {$table} {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; the condition comes from HistoryFilter with every value a placeholder.
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $per_page, max( 0, $page - 1 ) * $per_page ) ) ), ARRAY_A );

        $count_sql = "SELECT COUNT(*) FROM {$table} {$where}";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; the condition comes from HistoryFilter with every value a placeholder.
        $total = array() === $args ? $wpdb->get_var( $count_sql ) : $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) );

        return array(
            'items' => array_map( array( $this, 'summary' ), is_array( $rows ) ? $rows : array() ),
            'total' => (int) $total,
        );
    }

    /**
     * The users who have runs.
     *
     * @since 1.0.0
     *
     * @return int[] User IDs, at most {@see self::FACET_MAX}.
     */
    public function user_ids(): array {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$table} ORDER BY user_id ASC LIMIT %d", self::FACET_MAX ) );

        return array_map( 'intval', is_array( $ids ) ? $ids : array() );
    }

    /**
     * The tools a user's runs used, or every user's.
     *
     * @since 1.0.0
     *
     * @param int $user_id User, or 0 for every user.
     *
     * @return string[] Tool slugs, at most {@see self::FACET_MAX}.
     */
    public function tools( int $user_id ): array {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        if ( $user_id > 0 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
            $tools = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tool FROM {$table} WHERE user_id = %d AND tool <> '' ORDER BY tool ASC LIMIT %d", $user_id, self::FACET_MAX ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
            $tools = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT tool FROM {$table} WHERE tool <> '' ORDER BY tool ASC LIMIT %d", self::FACET_MAX ) );
        }

        return array_map( 'strval', is_array( $tools ) ? $tools : array() );
    }

    /**
     * Delete up to a number of the runs saved before a time, oldest first.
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

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s ORDER BY created_at ASC LIMIT %d", $before, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * A page of a user's runs, oldest first.
     *
     * @since 1.0.0
     *
     * @param int $user_id  User.
     * @param int $page     Page number, from 1.
     * @param int $per_page Runs per page.
     *
     * @return array<int, array<string, mixed>> Runs.
     */
    public function page_for_user( int $user_id, int $page, int $per_page ): array {
        global $wpdb;

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", $user_id, $per_page, max( 0, $page - 1 ) * $per_page ), ARRAY_A );

        return array_map( array( $this, 'present' ), is_array( $rows ) ? $rows : array() );
    }

    /**
     * Delete up to a number of a user's runs.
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

        $table = Database::get_ai_runs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; name from an internal helper.
        $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d", $user_id, $limit ) );

        return is_numeric( $deleted ) ? (int) $deleted : 0;
    }

    /**
     * A row as a list shows it: its fields and a plain text excerpt of the output.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Database row with an `excerpt` column instead of `output`, `input` and `sources`.
     *
     * @return array<string, mixed> Run summary.
     */
    private function summary( array $row ): array {
        $text = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', (string) ( $row['excerpt'] ?? '' ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );

        return array(
            'id'           => (int) $row['id'],
            'user_id'      => (int) $row['user_id'],
            'post_id'      => (int) $row['post_id'],
            'kind'         => (string) $row['kind'],
            'tool'         => (string) $row['tool'],
            'voice_id'     => (string) $row['voice_id'],
            'language'     => (string) $row['language'],
            'tier'         => (string) $row['tier'],
            'words'        => (int) $row['words'],
            'credits'      => (int) $row['credits'],
            'status'       => (string) $row['status'],
            'cloud_run_id' => (string) $row['cloud_run_id'],
            'created_at'   => (string) $row['created_at'],
            'excerpt'      => mb_strlen( $text ) > self::EXCERPT_LENGTH ? rtrim( mb_substr( $text, 0, self::EXCERPT_LENGTH ) ) . '…' : $text,
        );
    }

    /**
     * A row as the API and the exporter show it.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Database row.
     *
     * @return array<string, mixed> Run with numbers as integers and `input` and `sources` decoded.
     */
    private function present( array $row ): array {
        $input   = json_decode( (string) ( $row['input'] ?? '' ), true );
        $sources = json_decode( (string) ( $row['sources'] ?? '' ), true );

        return array(
            'id'           => (int) $row['id'],
            'user_id'      => (int) $row['user_id'],
            'post_id'      => (int) $row['post_id'],
            'kind'         => (string) $row['kind'],
            'tool'         => (string) $row['tool'],
            'voice_id'     => (string) $row['voice_id'],
            'language'     => (string) $row['language'],
            'tier'         => (string) $row['tier'],
            'input'        => is_array( $input ) ? $input : array(),
            'output'       => (string) $row['output'],
            'sources'      => is_array( $sources ) ? $sources : array(),
            'words'        => (int) $row['words'],
            'credits'      => (int) $row['credits'],
            'status'       => (string) $row['status'],
            'cloud_run_id' => (string) $row['cloud_run_id'],
            'created_at'   => (string) $row['created_at'],
        );
    }
}
