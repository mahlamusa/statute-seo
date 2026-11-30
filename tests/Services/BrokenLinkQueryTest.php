<?php
/**
 * Tests for BrokenLinkQuery.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\BrokenLinkQuery;
use WP_Post;

/**
 * One page of the broken links, with the post and status filters, leaving
 * out the links of posts the user may not read.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\BrokenLinkQuery
 */
class BrokenLinkQueryTest extends TestCase {

    /**
     * The database before the test.
     *
     * @var mixed
     */
    private $previous_wpdb;

    /**
     * Database stand-in recording the queries.
     *
     * @var object
     */
    private $wpdb;

    /**
     * Set up Brain Monkey and the database stand-in.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $this->wpdb          = new class() {
            /**
             * Table prefix.
             *
             * @var string
             */
            public $prefix = 'wp_';

            /**
             * Prepared queries, with their arguments.
             *
             * @var array<int, array{0: string, 1: array<int, mixed>}>
             */
            public $prepared = array();

            /**
             * Record a query.
             *
             * @param string $query Query.
             * @param mixed  ...$args Arguments.
             *
             * @return string The query.
             */
            public function prepare( $query, ...$args ) {
                $this->prepared[] = array( $query, is_array( $args[0] ) ? $args[0] : $args );
                return $query;
            }

            /**
             * Answer the table check and the count.
             *
             * @param string $query Query.
             *
             * @return string|int Answer.
             */
            public function get_var( $query ) {
                return 0 === strpos( $query, 'SHOW TABLES' ) ? 'wp_statute_seo_broken_links' : 3;
            }

            /**
             * Answer the posts with matching links: 4 is published, 5 is
             * another user's draft and 6 is the user's own draft.
             *
             * @return array<int, string> Post IDs.
             */
            public function get_col() {
                return array( '4', '5', '6' );
            }

            /**
             * Answer one row.
             *
             * @return array<int, array<string, mixed>> Rows.
             */
            public function get_results() {
                return array(
                    array(
                        'id'             => '8',
                        'post_id'        => '4',
                        'url'            => 'https://gone.test/',
                        'status_code'    => null,
                        'error_message'  => 'timeout',
                        'first_detected' => '2026-11-01 00:00:00',
                        'last_checked'   => '2026-11-02 00:00:00',
                    ),
                );
            }
        };
        $GLOBALS['wpdb']     = $this->wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in.

        $posts = array(
            4 => 'publish',
            5 => 'draft',
            6 => 'draft',
        );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) use ( $posts ) {
                if ( ! isset( $posts[ (int) $id ] ) ) {
                    return null;
                }
                $post                = new WP_Post();
                $post->ID            = (int) $id;
                $post->post_type     = 'post';
                $post->post_status   = $posts[ (int) $id ];
                $post->post_password = '';
                return $post;
            }
        );
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $post_id ): bool {
                return 'read_post' === $cap || 6 === (int) $post_id;
            }
        );
        Functions\when( '_prime_post_caches' )->justReturn( null );
    }

    /**
     * Restore the database and tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        $GLOBALS['wpdb'] = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the global.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Rows come back typed, with the total, and the page sets the offset.
     *
     * @return void
     */
    public function test_page(): void {
        $result = ( new BrokenLinkQuery() )->page( 4, 404, 3, 10 );

        $this->assertSame( 3, $result['total'] );
        $this->assertSame( 8, $result['links'][0]['id'] );
        $this->assertNull( $result['links'][0]['status_code'] );

        $list = end( $this->wpdb->prepared );
        $this->assertStringContainsString( 'is_resolved = 0 AND status_code = %d AND post_id IN (%d)', $list[0] );
        $this->assertSame( array( 'wp_statute_seo_broken_links', 404, 4, 10, 20 ), $list[1] );
    }

    /**
     * Status 0 asks for the links that gave no answer, and no filter lists all.
     *
     * @return void
     */
    public function test_status_filters(): void {
        ( new BrokenLinkQuery() )->page( 0, 0, 1, 20 );
        $this->assertStringContainsString( 'WHERE is_resolved = 0 AND status_code IS NULL AND post_id IN (%d,%d) ORDER', end( $this->wpdb->prepared )[0] );

        ( new BrokenLinkQuery() )->page( 0, null, 1, 20 );
        $this->assertStringContainsString( 'WHERE is_resolved = 0 AND post_id IN (%d,%d) ORDER', end( $this->wpdb->prepared )[0] );
    }

    /**
     * Links of another user's draft are left out of the count and the page.
     *
     * @return void
     */
    public function test_leaves_out_posts_the_user_may_not_read(): void {
        ( new BrokenLinkQuery() )->page( 0, null, 1, 20 );

        list( , $distinct, $count, $list ) = $this->wpdb->prepared;
        $this->assertStringContainsString( 'SELECT DISTINCT post_id', $distinct[0] );
        $this->assertStringContainsString( 'SELECT COUNT(*)', $count[0] );
        $this->assertSame( array( 'wp_statute_seo_broken_links', 4, 6 ), $count[1] );
        $this->assertSame( array( 'wp_statute_seo_broken_links', 4, 6, 20, 0 ), $list[1] );
    }

    /**
     * A post filter on a post the user may not read finds nothing, without a links query.
     *
     * @return void
     */
    public function test_unreadable_post_finds_nothing(): void {
        $result = ( new BrokenLinkQuery() )->page( 5, null, 1, 20 );

        $this->assertSame(
            array(
                'total' => 0,
                'links' => array(),
            ),
            $result
        );
        $this->assertCount( 1, $this->wpdb->prepared );
        $this->assertStringStartsWith( 'SHOW TABLES', $this->wpdb->prepared[0][0] );
    }
}
