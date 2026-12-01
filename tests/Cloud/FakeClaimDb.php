<?php
/**
 * In-memory options table for option lock tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use LogicException;

/**
 * Stands in for $wpdb with just the queries {@see \StatuteSeo\Cloud\OptionLock} runs.
 *
 * Rows live in `$rows`, keyed by option name. INSERT IGNORE inserts only a
 * missing name, as the unique option_name key does. Any other query throws,
 * so a test that installs it also fails on an unexpected database query.
 *
 * @since 1.0.0
 */
class FakeClaimDb {

    /**
     * Options table name.
     *
     * @var string
     */
    public $options = 'wp_options';

    /**
     * Option values keyed by option name.
     *
     * @var array<string, string>
     */
    public array $rows = array();

    /**
     * Hook called before each INSERT IGNORE, so a test can let another request act first.
     *
     * @var callable|null
     */
    public $before_insert = null;

    /**
     * Hook called before each DELETE, so a test can let another request act first.
     *
     * @var callable|null
     */
    public $before_delete = null;

    /**
     * Keep the query and its arguments together.
     *
     * @since 1.0.0
     *
     * @param string $query   SQL with placeholders.
     * @param mixed  ...$args Values.
     *
     * @return array{0: string, 1: array<int, mixed>} Query and values.
     */
    public function prepare( $query, ...$args ) {
        return array( $query, $args );
    }

    /**
     * Run an INSERT IGNORE of a lock.
     *
     * @since 1.0.0
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     *
     * @return int Rows inserted.
     * @throws LogicException When the query is not a lock insert.
     */
    public function query( $prepared ) {
        if ( ! is_array( $prepared ) || 0 !== strpos( $prepared[0], 'INSERT IGNORE' ) ) {
            throw new LogicException( 'Unexpected database query.' );
        }
        if ( null !== $this->before_insert ) {
            ( $this->before_insert )();
        }
        list( $name, $value ) = $prepared[1];
        if ( isset( $this->rows[ $name ] ) ) {
            return 0;
        }
        $this->rows[ $name ] = $value;
        return 1;
    }

    /**
     * Read a lock's value.
     *
     * @since 1.0.0
     *
     * @param array{0: string, 1: array<int, mixed>} $prepared Prepared query.
     *
     * @return string|null Value, or null when there is no row.
     * @throws LogicException When the query is not a lock read.
     */
    public function get_var( $prepared ) {
        if ( ! is_array( $prepared ) || 0 !== strpos( $prepared[0], 'SELECT option_value' ) ) {
            throw new LogicException( 'Unexpected database query.' );
        }
        return $this->rows[ $prepared[1][0] ] ?? null;
    }

    /**
     * Delete the row matching every condition.
     *
     * @since 1.0.0
     *
     * @param string                $table Table name.
     * @param array<string, string> $where Column conditions (option_name, optionally option_value).
     *
     * @return int Rows deleted.
     * @throws LogicException When the delete is not a lock release.
     */
    public function delete( $table, $where ) {
        if ( $this->options !== $table || ! isset( $where['option_name'] ) ) {
            throw new LogicException( 'Unexpected database query.' );
        }
        if ( null !== $this->before_delete ) {
            ( $this->before_delete )();
        }
        $name = $where['option_name'];
        if ( ! isset( $this->rows[ $name ] ) || ( isset( $where['option_value'] ) && $this->rows[ $name ] !== $where['option_value'] ) ) {
            return 0;
        }
        unset( $this->rows[ $name ] );
        return 1;
    }
}
