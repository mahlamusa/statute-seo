<?php
/**
 * Tests for ExcludedIds.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\ExcludedIds;
use WP_Post;

/**
 * Covers dropping excluded IDs from query results in PHP.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\ExcludedIds
 */
class ExcludedIdsTest extends TestCase {

    /**
     * Run a simulated query over ordered IDs the way the callers do: read the window, then cut the page.
     *
     * @since 1.0.0
     *
     * @param int[] $all      Matching IDs in query order.
     * @param int[] $exclude  IDs to leave out.
     * @param int   $page     Page number.
     * @param int   $per_page Rows per page.
     *
     * @return int[] IDs of the page.
     */
    private function run_page( array $all, array $exclude, int $page, int $per_page ): array {
        $window = ExcludedIds::window( $page, $per_page, $exclude );
        $rows   = -1 === $window['limit'] ? $all : array_slice( $all, $window['offset'], $window['limit'] );

        return ExcludedIds::page( $rows, $exclude, $page, $per_page );
    }

    /**
     * Without excluded IDs the window is the page itself.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_window_without_exclusions_is_the_page(): void {
        $this->assertSame(
            array(
                'offset' => 10,
                'limit'  => 5,
            ),
            ExcludedIds::window( 3, 5, array() )
        );
    }

    /**
     * With excluded IDs the window starts at the first row and covers the page plus every excluded ID.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_window_with_exclusions_reads_from_the_start(): void {
        $this->assertSame(
            array(
                'offset' => 0,
                'limit'  => 17,
            ),
            ExcludedIds::window( 3, 5, array( 4, 9 ) )
        );
    }

    /**
     * A per page value below 1 reads every row.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_window_without_cap_reads_every_row(): void {
        $this->assertSame(
            array(
                'offset' => 0,
                'limit'  => -1,
            ),
            ExcludedIds::window( 2, -1, array( 4 ) )
        );
    }

    /**
     * Pages hold the same IDs as a query that excluded them in SQL: no excluded ID, no duplicate, no gap.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pages_match_sql_exclusion(): void {
        $all      = range( 1, 23 );
        $exclude  = array( 2, 3, 11, 40 );
        $expected = array_values( array_diff( $all, $exclude ) );
        $per_page = 5;

        $seen = array();
        for ( $page = 1; $page <= 5; $page++ ) {
            $ids = $this->run_page( $all, $exclude, $page, $per_page );
            $this->assertSame( array_slice( $expected, ( $page - 1 ) * $per_page, $per_page ), $ids, 'Page ' . $page );
            $seen = array_merge( $seen, $ids );
        }

        $this->assertSame( $expected, $seen );
        $this->assertSame( array(), $this->run_page( $all, $exclude, 6, $per_page ) );
    }

    /**
     * Pages without excluded IDs are passed through untouched.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pages_without_exclusions_pass_through(): void {
        $this->assertSame( array( 6, 7, 8, 9, 10 ), $this->run_page( range( 1, 12 ), array(), 2, 5 ) );
    }

    /**
     * Posts and terms are matched on their ID property.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_remove_matches_posts_and_terms(): void {
        $post_a     = new WP_Post();
        $post_a->ID = 4;
        $post_b     = new WP_Post();
        $post_b->ID = 5;
        $term_a     = (object) array( 'term_id' => 4 );
        $term_b     = (object) array( 'term_id' => 6 );

        $this->assertSame( array( $post_b ), ExcludedIds::remove( array( $post_a, $post_b ), array( '4' ) ) );
        $this->assertSame( array( $term_b ), ExcludedIds::remove( array( $term_a, $term_b ), array( 4 ) ) );
    }
}
