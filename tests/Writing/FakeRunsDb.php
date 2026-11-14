<?php
/**
 * In-memory stand-in for $wpdb that holds the AI runs table.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use StatuteSeo\Tests\Cloud\FakeClaimDb;

/**
 * Implements the few `$wpdb` methods the history repository uses, over an array of rows.
 *
 * Extends the job claim stand-in, so one `$wpdb` serves a webhook that
 * claims a job and then saves its run. `prepare()` keeps the SQL and its
 * arguments, which the read methods use, so a test sees the same lookups the
 * real queries make: a run by user and cloud run ID, a page of a user's runs
 * and a delete by user.
 *
 * @since 1.0.0
 */
class FakeRunsDb extends FakeClaimDb {

    /**
     * Table prefix.
     *
     * @var string
     */
    public string $prefix = 'wp_';

    /**
     * ID of the last inserted row.
     *
     * @var int
     */
    public int $insert_id = 0;

    /**
     * Saved runs by ID.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $runs = array();

    /**
     * Whether insert() fails.
     *
     * @var bool
     */
    public bool $fail_insert = false;

    /**
     * Insert a row.
     *
     * @param string               $table Table.
     * @param array<string, mixed> $row   Row.
     *
     * @return int|false Rows inserted, or false.
     */
    public function insert( string $table, array $row ) {
        if ( $this->fail_insert ) {
            return false;
        }
        $this->insert_id                = count( $this->runs ) + 1;
        $this->runs[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;

        return 1;
    }

    /**
     * Update rows.
     *
     * @param string               $table Table.
     * @param array<string, mixed> $row   New values.
     * @param array<string, mixed> $where Match.
     *
     * @return int Rows updated.
     */
    public function update( string $table, array $row, array $where ): int {
        $id = (int) $where['id'];
        if ( isset( $this->runs[ $id ] ) ) {
            $this->runs[ $id ] = array_merge( $this->runs[ $id ], $row );
        }

        return 1;
    }

    /**
     * Read one run by user and cloud run ID.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<string, mixed>|null Row.
     */
    public function get_row( $query, $mode = null ): ?array {
        $args = $query[1];
        foreach ( $this->runs as $row ) {
            if ( (int) $row['user_id'] === (int) $args[0] && $row['cloud_run_id'] === $args[1] ) {
                return $this->complete( $row );
            }
        }

        return null;
    }

    /**
     * Read a page of a user's runs.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    public function get_results( $query, $mode = null ): array {
        list( $user_id, $limit, $offset ) = $query[1];
        $mine                             = array_filter(
            $this->runs,
            static function ( array $row ) use ( $user_id ): bool {
                return (int) $row['user_id'] === (int) $user_id;
            }
        );

        return array_map( array( $this, 'complete' ), array_slice( array_values( $mine ), (int) $offset, (int) $limit ) );
    }

    /**
     * Delete up to a limit of a user's runs, or run a job claim query.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     *
     * @return int Rows deleted or inserted.
     */
    public function query( $query ) {
        if ( false === strpos( $query[0], 'ai_runs' ) ) {
            return parent::query( $query );
        }
        list( $user_id, $limit ) = $query[1];
        $deleted                 = 0;
        foreach ( $this->runs as $id => $row ) {
            if ( $deleted < $limit && (int) $row['user_id'] === (int) $user_id ) {
                unset( $this->runs[ $id ] );
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * A row with every column filled, like a database row.
     *
     * @param array<string, mixed> $row Stored row.
     *
     * @return array<string, mixed> Row.
     */
    private function complete( array $row ): array {
        return $row + array(
            'created_at' => '2026-11-14 10:00:00',
            'input'      => '[]',
            'sources'    => '[]',
        );
    }
}
