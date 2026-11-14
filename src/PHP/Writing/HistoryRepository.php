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
 *
 * @since 1.0.0
 */
class HistoryRepository {

    /**
     * Save a run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $row Clean row from {@see RunSanitizer::clean()}.
     *
     * @return int ID of the saved row, or 0 when it could not be saved.
     */
    public function save( array $row ): int {
        global $wpdb;

        $existing = '' === $row['cloud_run_id'] ? null : $this->find_by_cloud_run_id( (int) $row['user_id'], (string) $row['cloud_run_id'] );
        if ( null !== $existing ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
            $wpdb->update( Database::get_ai_runs_table(), $row, array( 'id' => $existing['id'] ) );

            return (int) $existing['id'];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; written, never cached.
        $inserted = $wpdb->insert( Database::get_ai_runs_table(), $row + array( 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );

        return false === $inserted ? 0 : (int) $wpdb->insert_id;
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
