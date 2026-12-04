<?php
/**
 * In-memory stand-in for $wpdb that holds the AI agent log table.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Closure;
use StatuteSeo\Tests\Writing\InlinesIdentifiers;

/**
 * Implements the `$wpdb` methods the agent log repository and the job
 * registry use, over an array of rows.
 *
 * `prepare()` keeps the SQL and its arguments, and the read and write
 * methods act on the SQL the repository builds: an insert, a filtered and
 * counted page newest first, a user's page oldest first, the distinct users
 * and abilities, and the deletes by age and by user. Option names by prefix
 * come from the test's option store.
 *
 * @since 1.0.0
 */
class FakeAbilityLogDb {

    use InlinesIdentifiers;

    /**
     * Table prefix.
     *
     * @var string
     */
    public string $prefix = 'wp_';

    /**
     * Options table.
     *
     * @var string
     */
    public string $options = 'wp_options';

    /**
     * ID of the last inserted row.
     *
     * @var int
     */
    public int $insert_id = 0;

    /**
     * Saved rows by ID.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $rows = array();

    /**
     * Whether inserts fail.
     *
     * @var bool
     */
    public bool $fail_insert = false;

    /**
     * Names of the stored options.
     *
     * @var Closure
     */
    private Closure $option_names;

    /**
     * Constructor.
     *
     * @param Closure $option_names Returns the names of the stored options.
     */
    public function __construct( Closure $option_names ) {
        $this->option_names = $option_names;
    }

    /**
     * Keep a query and its arguments; a single array of arguments is spread, like core.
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
     * @param string               $table  Table.
     * @param array<string, mixed> $row    Row.
     * @param string[]             $format Formats (unused).
     *
     * @return int|false Rows inserted, or false.
     */
    public function insert( string $table, array $row, array $format = array() ) {
        unset( $table, $format );
        if ( $this->fail_insert ) {
            return false;
        }
        $this->insert_id                = count( $this->rows ) + 1;
        $this->rows[ $this->insert_id ] = array( 'id' => $this->insert_id ) + $row;

        return 1;
    }

    /**
     * Rows of a SELECT.
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     * @param string                                 $output   Output type (unused).
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    public function get_results( $prepared, $output = ARRAY_A ) {
        unset( $output );
        list( $sql, $args ) = $prepared;
        if ( false !== strpos( $sql, 'ORDER BY id ASC' ) ) {
            $rows = $this->by_user( (int) $args[0] );

            return array_slice( $rows, (int) $args[2], (int) $args[1] );
        }

        $rows   = $this->matching( $sql, $args );
        $offset = (int) array_pop( $args );
        $limit  = (int) array_pop( $args );

        return array_slice( $rows, $offset, $limit );
    }

    /**
     * Single value of a SELECT COUNT.
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     *
     * @return int Count.
     */
    public function get_var( $prepared ) {
        list( $sql, $args ) = $prepared;

        return count( $this->matching( $sql, $args ) );
    }

    /**
     * Column of a SELECT.
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     *
     * @return array<int, mixed> Values.
     */
    public function get_col( $prepared ) {
        list( $sql, $args ) = $prepared;
        if ( false !== strpos( $sql, 'option_name LIKE' ) ) {
            $prefix = str_replace( '\\', '', substr( (string) $args[0], 0, -1 ) );
            $names  = array_values(
                array_filter(
                    ( $this->option_names )(),
                    static function ( $name ) use ( $prefix ): bool {
                        return 0 === strpos( (string) $name, $prefix );
                    }
                )
            );

            return isset( $args[1] ) ? array_slice( $names, 0, (int) $args[1] ) : $names;
        }

        $column = false !== strpos( $sql, 'DISTINCT user_id' ) ? 'user_id' : 'ability';
        $values = array_values( array_unique( array_column( $this->rows, $column ) ) );
        sort( $values );

        return array_slice( $values, 0, (int) $args[0] );
    }

    /**
     * Run a DELETE.
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     *
     * @return int Rows deleted.
     */
    public function query( $prepared ) {
        list( $sql, $args ) = $prepared;
        if ( false !== strpos( $sql, 'created_at <' ) ) {
            $old = array_filter(
                $this->rows,
                static function ( array $row ) use ( $args ): bool {
                    return $row['created_at'] < $args[0];
                }
            );
            uasort(
                $old,
                static function ( array $a, array $b ): int {
                    return strcmp( $a['created_at'], $b['created_at'] );
                }
            );
            $ids = array_slice( array_keys( $old ), 0, (int) $args[1] );
        } else {
            $ids = array_slice( array_column( $this->by_user( (int) $args[0] ), 'id' ), 0, (int) $args[1] );
        }

        foreach ( $ids as $id ) {
            unset( $this->rows[ $id ] );
        }

        return count( $ids );
    }

    /**
     * Rows of a user, oldest first.
     *
     * @param int $user_id User.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    private function by_user( int $user_id ): array {
        return array_values(
            array_filter(
                $this->rows,
                static function ( array $row ) use ( $user_id ): bool {
                    return (int) $row['user_id'] === $user_id;
                }
            )
        );
    }

    /**
     * Rows matching the search conditions, newest first.
     *
     * @param string            $sql  SQL.
     * @param array<int, mixed> $args Arguments, the condition values first.
     *
     * @return array<int, array<string, mixed>> Rows.
     */
    private function matching( string $sql, array $args ): array {
        $user_id = false !== strpos( $sql, 'user_id = %d' ) ? (int) array_shift( $args ) : 0;
        $ability = false !== strpos( $sql, 'ability = %s' ) ? (string) array_shift( $args ) : '';

        $rows = array_values(
            array_filter(
                $this->rows,
                static function ( array $row ) use ( $user_id, $ability ): bool {
                    return ( 0 === $user_id || (int) $row['user_id'] === $user_id ) && ( '' === $ability || $row['ability'] === $ability );
                }
            )
        );
        usort(
            $rows,
            static function ( array $a, array $b ): int {
                $order = strcmp( $b['created_at'], $a['created_at'] );

                return 0 !== $order ? $order : $b['id'] <=> $a['id'];
            }
        );

        return $rows;
    }
}
