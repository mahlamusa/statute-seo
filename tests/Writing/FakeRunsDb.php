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
 * Implements the `$wpdb` methods the history repository uses, over an array of rows.
 *
 * Extends the job claim stand-in, so one `$wpdb` serves a webhook that
 * claims a job and then saves its run. `prepare()` keeps the SQL and its
 * arguments, and the read and write methods act on the SQL the repository
 * builds: the upsert of a run (unique per user and cloud run ID, like the
 * real unique key), a run by ID or by user and cloud run ID, a filtered and
 * counted page newest first, the distinct users and tools, and the deletes
 * by user and by age. Every query is kept in `$queries`.
 *
 * @since 1.0.0
 */
class FakeRunsDb extends FakeClaimDb {

    use InlinesIdentifiers;

    /**
     * Table prefix.
     *
     * @var string
     */
    public string $prefix = 'wp_';

    /**
     * ID of the last inserted or upserted row.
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
     * Whether writes fail.
     *
     * @var bool
     */
    public bool $fail_insert = false;

    /**
     * Every AI runs query run, as `[sql, args]`.
     *
     * @var array<int, array{0: string, 1: array<int, mixed>}>
     */
    public array $queries = array();

    /**
     * Next row ID.
     *
     * @var int
     */
    private int $next_id = 1;

    /**
     * Keep a query and its arguments; a single array of arguments is spread, like core.
     *
     * Table names passed as `%i` arguments are written into the SQL.
     *
     * @since 1.0.0
     *
     * @param string $query   SQL.
     * @param mixed  ...$args Arguments.
     *
     * @return array{0: string, 1: array<int, mixed>} Prepared query.
     */
    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = array_values( $args[0] );
        }

        return $this->inline_identifiers( $query, $args );
    }

    /**
     * Escape LIKE wildcards.
     *
     * @param string $text Text.
     *
     * @return string Escaped text.
     */
    public function esc_like( $text ) {
        return addcslashes( (string) $text, '_%\\' );
    }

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
        $this->insert_id                = $this->next_id++;
        $this->runs[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;

        return 1;
    }

    /**
     * Read one run by ID, or by user and cloud run ID.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<string, mixed>|null Row.
     */
    public function get_row( $query, $mode = null ): ?array {
        $this->queries[] = $query;
        $args            = $query[1];
        foreach ( $this->runs as $row ) {
            $match = false !== strpos( $query[0], 'WHERE id =' )
                ? (int) $row['id'] === (int) $args[0]
                : (int) $row['user_id'] === (int) $args[0] && $row['cloud_run_id'] === $args[1];
            if ( $match ) {
                return $this->complete( $row );
            }
        }

        return null;
    }

    /**
     * Read a page of runs: a user's oldest first, or a filtered page newest first.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     * @param string                                 $mode  Output mode.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    public function get_results( $query, $mode = null ): array {
        $this->queries[] = $query;
        $args            = $query[1];
        if ( false === strpos( $query[0], 'excerpt' ) ) {
            list( $user_id, $limit, $offset ) = $args;
            $rows                             = $this->matching( 'WHERE user_id = %d', array( $user_id ) );

            return array_map( array( $this, 'complete' ), array_slice( $rows, (int) $offset, (int) $limit ) );
        }

        $offset = (int) array_pop( $args );
        $limit  = (int) array_pop( $args );
        $rows   = array_reverse( $this->matching( $query[0], $args ) );
        usort(
            $rows,
            static function ( array $a, array $b ): int {
                return array( $b['created_at'], $b['id'] ) <=> array( $a['created_at'], $a['id'] );
            }
        );
        $page = array();
        foreach ( array_slice( $rows, $offset, $limit ) as $row ) {
            $row['excerpt'] = mb_substr( (string) $row['output'], 0, 1000 );
            unset( $row['output'], $row['input'], $row['sources'] );
            $page[] = $row;
        }

        return $page;
    }

    /**
     * Count matching runs, or read a job claim.
     *
     * @param array{0: string, 1: array<int, mixed>}|string $query Prepared query, or SQL without placeholders.
     *
     * @return mixed Count, or the claim value.
     */
    public function get_var( $query ) {
        if ( is_string( $query ) ) {
            $query = array( $query, array() );
        }
        if ( false === strpos( $query[0], 'ai_runs' ) ) {
            return parent::get_var( $query );
        }
        $this->queries[] = $query;

        return (string) count( $this->matching( $query[0], $query[1] ) );
    }

    /**
     * Read the distinct users or tools.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     *
     * @return array<int, string> Values.
     */
    public function get_col( $query ): array {
        $this->queries[] = $query;
        $column          = false !== strpos( $query[0], 'DISTINCT user_id' ) ? 'user_id' : 'tool';
        $rows            = false !== strpos( $query[0], 'WHERE user_id' ) ? $this->matching( 'WHERE user_id = %d', array( $query[1][0] ) ) : $this->runs;
        $values          = array();
        foreach ( $rows as $row ) {
            if ( '' !== (string) $row[ $column ] ) {
                $values[] = (string) $row[ $column ];
            }
        }
        $values = array_values( array_unique( $values ) );
        sort( $values );

        return $values;
    }

    /**
     * Upsert a run, delete runs, or run a job claim query.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared query.
     *
     * @return int|false Rows changed, or false.
     */
    public function query( $query ) {
        if ( false === strpos( $query[0], 'ai_runs' ) ) {
            return parent::query( $query );
        }
        $this->queries[] = $query;

        if ( 0 === strpos( $query[0], 'INSERT INTO' ) ) {
            return $this->upsert( $query );
        }

        if ( false !== strpos( $query[0], 'created_at <' ) ) {
            list( $before, $limit ) = $query[1];
            $old                    = array_filter(
                $this->runs,
                static function ( array $row ) use ( $before ): bool {
                    return $row['created_at'] < $before;
                }
            );
            uasort(
                $old,
                static function ( array $a, array $b ): int {
                    return $a['created_at'] <=> $b['created_at'];
                }
            );
            $deleted = 0;
            foreach ( array_slice( array_keys( $old ), 0, (int) $limit ) as $id ) {
                unset( $this->runs[ $id ] );
                ++$deleted;
            }

            return $deleted;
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
     * Insert a run, or update the user's row with the same cloud run ID.
     *
     * @param array{0: string, 1: array<int, mixed>} $query Prepared upsert.
     *
     * @return int|false 1 for an insert, 2 for an update, or false.
     */
    private function upsert( array $query ) {
        if ( $this->fail_insert ) {
            return false;
        }
        preg_match( '/\(([^)]*)\) VALUES/', $query[0], $match );
        $row = array_combine( array_map( 'trim', explode( ',', $match[1] ) ), $query[1] );

        foreach ( $this->runs as $id => $existing ) {
            if ( (int) $existing['user_id'] === (int) $row['user_id'] && $existing['cloud_run_id'] === $row['cloud_run_id'] ) {
                unset( $row['user_id'], $row['cloud_run_id'], $row['created_at'] );
                $this->runs[ $id ] = array_merge( $existing, $row );
                $this->insert_id   = $id;

                return 2;
            }
        }

        $this->insert_id                = $this->next_id++;
        $this->runs[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;

        return 1;
    }

    /**
     * The runs that match a WHERE clause the history filter built, oldest first.
     *
     * @param string            $sql  SQL holding the clause.
     * @param array<int, mixed> $args Values of its placeholders.
     *
     * @return array<int, array<string, mixed>> Matching rows.
     */
    private function matching( string $sql, array $args ): array {
        $clauses = preg_match( '/WHERE (.*?)( ORDER BY| LIMIT|$)/', $sql, $match ) ? explode( ' AND ', $match[1] ) : array();
        $tests   = array();
        foreach ( $clauses as $clause ) {
            $column = (string) strtok( trim( $clause, '(' ), ' ' );
            if ( 0 === strpos( $clause, '(output LIKE' ) ) {
                $needle = str_replace( array( '\\%', '\\_' ), array( '%', '_' ), trim( (string) array_shift( $args ), '%' ) );
                array_shift( $args );
                $tests[] = static function ( array $row ) use ( $needle ): bool {
                    return false !== stripos( (string) $row['output'], $needle ) || false !== stripos( (string) $row['tool'], $needle );
                };
                continue;
            }
            $value = array_shift( $args );
            if ( false !== strpos( $clause, '>=' ) ) {
                $tests[] = static function ( array $row ) use ( $column, $value ): bool {
                    return (string) $row[ $column ] >= (string) $value;
                };
            } elseif ( false !== strpos( $clause, '<' ) ) {
                $tests[] = static function ( array $row ) use ( $column, $value ): bool {
                    return (string) $row[ $column ] < (string) $value;
                };
            } else {
                $tests[] = static function ( array $row ) use ( $column, $value ): bool {
                    return (string) $row[ $column ] === (string) $value;
                };
            }
        }

        $rows = array();
        foreach ( $this->runs as $row ) {
            $row = $this->complete( $row );
            foreach ( $tests as $test ) {
                if ( ! $test( $row ) ) {
                    continue 2;
                }
            }
            $rows[] = $row;
        }

        return $rows;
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
            'output'     => '',
            'tool'       => '',
        );
    }
}
