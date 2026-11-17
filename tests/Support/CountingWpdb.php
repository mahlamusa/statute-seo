<?php
/**
 * Test double for wpdb that counts reads and writes.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Support;

/**
 * Stands in for the global wpdb in tests of cached reads.
 *
 * Reads return the values a test sets on the public properties, so a test
 * can change the "database" between calls and see whether the code read it
 * again or served the cached result.
 *
 * @since 1.0.0
 */
class CountingWpdb {

    /**
     * Table prefix.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $prefix = 'wp_';

    /**
     * Posts table.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $posts = 'wp_posts';

    /**
     * Post meta table.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $postmeta = 'wp_postmeta';

    /**
     * Options table.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $options = 'wp_options';

    /**
     * Value get_var() returns.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    public $var = 0;

    /**
     * Value get_row() returns.
     *
     * @since 1.0.0
     *
     * @var mixed
     */
    public $row = null;

    /**
     * Value get_results() returns.
     *
     * @since 1.0.0
     *
     * @var array
     */
    public $results = array();

    /**
     * Number of read queries run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public $reads = 0;

    /**
     * SQL or table of every write run.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public $writes = array();

    /**
     * Return the SQL with its arguments appended, enough to tell queries apart.
     *
     * @since 1.0.0
     *
     * @param string $sql     SQL with placeholders.
     * @param mixed  ...$args Values.
     *
     * @return string
     */
    public function prepare( $sql, ...$args ) {
        return $sql . ' ' . wp_json_encode( $args );
    }

    /**
     * Return the text unchanged.
     *
     * @since 1.0.0
     *
     * @param string $text Text.
     *
     * @return string
     */
    public function esc_like( $text ) {
        return $text;
    }

    /**
     * Count a read and return the set value.
     *
     * @since 1.0.0
     *
     * @return mixed
     */
    public function get_var() {
        ++$this->reads;
        return $this->var;
    }

    /**
     * Count a read and return the set row.
     *
     * @since 1.0.0
     *
     * @return mixed
     */
    public function get_row() {
        ++$this->reads;
        return $this->row;
    }

    /**
     * Count a read and return the set results.
     *
     * @since 1.0.0
     *
     * @return array
     */
    public function get_results() {
        ++$this->reads;
        return $this->results;
    }

    /**
     * Record a write query.
     *
     * @since 1.0.0
     *
     * @param string $sql SQL.
     *
     * @return int
     */
    public function query( $sql ) {
        $this->writes[] = $sql;
        return 1;
    }

    /**
     * Record an update.
     *
     * @since 1.0.0
     *
     * @param string $table Table.
     *
     * @return int
     */
    public function update( $table ) {
        $this->writes[] = 'update ' . $table;
        return 1;
    }

    /**
     * Record a delete.
     *
     * @since 1.0.0
     *
     * @param string $table Table.
     *
     * @return int
     */
    public function delete( $table ) {
        $this->writes[] = 'delete ' . $table;
        return 1;
    }

    /**
     * Record an insert.
     *
     * @since 1.0.0
     *
     * @param string $table Table.
     *
     * @return int
     */
    public function insert( $table ) {
        $this->writes[] = 'insert ' . $table;
        return 1;
    }
}
