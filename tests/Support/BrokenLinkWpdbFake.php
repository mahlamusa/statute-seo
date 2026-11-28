<?php
/**
 * Test double for wpdb backing the broken links table.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Support;

/**
 * Minimal wpdb stand-in for the broken links table.
 *
 * @since 1.0.0
 */
class BrokenLinkWpdbFake {

    /**
     * Table prefix.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $prefix = 'wp_';

    /**
     * Rows get_results() returns.
     *
     * @since 1.0.0
     *
     * @var array
     */
    public $existing = array();

    /**
     * Write queries run through query().
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public $queries = array();

    /**
     * Rows written through insert().
     *
     * @since 1.0.0
     *
     * @var array[]
     */
    public $inserts = array();

    /**
     * Join the query and its arguments so tests can inspect them.
     *
     * @since 1.0.0
     *
     * @param string $query Query.
     * @param mixed  ...$args Arguments.
     *
     * @return string Query with arguments appended.
     */
    public function prepare( $query, ...$args ) {
        if ( isset( $args[0] ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        return $query . ' | ' . implode( ',', $args );
    }

    /**
     * Report the broken links table as present.
     *
     * @since 1.0.0
     *
     * @param string $query Query.
     *
     * @return string Table name.
     */
    public function get_var( $query ) {
        unset( $query );
        return 'wp_statute_seo_broken_links';
    }

    /**
     * Return the stored rows.
     *
     * @since 1.0.0
     *
     * @param string $query  Query.
     * @param string $output Output type.
     *
     * @return array Rows.
     */
    public function get_results( $query, $output = null ) {
        unset( $query, $output );
        return $this->existing;
    }

    /**
     * Record a write query.
     *
     * @since 1.0.0
     *
     * @param string $query Query.
     *
     * @return int Rows affected.
     */
    public function query( $query ) {
        $this->queries[] = $query;
        return 1;
    }

    /**
     * Record an inserted row.
     *
     * @since 1.0.0
     *
     * @param string $table  Table name.
     * @param array  $data   Row data.
     * @param array  $format Column formats.
     *
     * @return int Rows inserted.
     */
    public function insert( $table, $data, $format = null ) {
        unset( $table, $format );
        $this->inserts[] = $data;
        return 1;
    }
}
