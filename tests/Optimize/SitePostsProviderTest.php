<?php
/**
 * Tests for SitePostsProvider.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\SitePostsProvider;
use WP_Post;

/**
 * Covers the internal-link candidate list and its pillar content priority.
 *
 * @covers \StatuteSeo\Optimize\SitePostsProvider
 */
class SitePostsProviderTest extends TestCase {

    /**
     * Arguments of every get_posts() call, in order.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $queries = array();

    /**
     * Set up Brain\Monkey and WordPress function stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->queries = array();

        Functions\when( 'get_permalink' )->alias(
            static function ( $post ) {
                return 'https://example.test/?p=' . $post->ID;
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Pillar content comes first and is left out of the newest-posts query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lists_pillar_content_first(): void {
        $this->stub_posts( array( $this->post( 3 ) ), array( $this->post( 9 ), $this->post( 8 ) ) );

        $list = ( new SitePostsProvider() )->list( 42 );

        $this->assertSame( array( 3, 9, 8 ), array_column( $list, 'id' ) );
        $this->assertSame( '_statute_seo_pillar_content', $this->queries[0]['meta_key'] );
        $this->assertSame( '1', $this->queries[0]['meta_value'] );
        $this->assertArrayNotHasKey( 'exclude', $this->queries[0] );
        $this->assertSame( SitePostsProvider::MAX + 1, $this->queries[0]['posts_per_page'] );
        $this->assertArrayNotHasKey( 'meta_key', $this->queries[1] );
        $this->assertArrayNotHasKey( 'exclude', $this->queries[1] );
        $this->assertSame( SitePostsProvider::MAX - 1 + 2, $this->queries[1]['posts_per_page'] );
    }

    /**
     * The post being optimized and the pillar posts are dropped in PHP, and the cap still holds.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_excluded_posts_are_dropped_and_cap_holds(): void {
        $newest = array( $this->post( 42 ), $this->post( 3 ) );
        for ( $id = 100; $id < 100 + SitePostsProvider::MAX; $id++ ) {
            $newest[] = $this->post( $id );
        }
        $this->stub_posts( array( $this->post( 42 ), $this->post( 3 ) ), $newest );

        $list = ( new SitePostsProvider() )->list( 42 );
        $ids  = array_column( $list, 'id' );

        $this->assertCount( SitePostsProvider::MAX, $list );
        $this->assertNotContains( 42, $ids );
        $this->assertSame( 1, count( array_keys( $ids, 3, true ) ) );
        $this->assertSame( array( 3, 100, 101 ), array_slice( $ids, 0, 3 ) );
    }

    /**
     * Without pillar content the list is the newest posts up to the cap.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_lists_newest_posts_without_pillar_content(): void {
        $this->stub_posts( array(), array( $this->post( 9 ) ) );

        $list = ( new SitePostsProvider() )->list( 42 );

        $this->assertSame(
            array(
                array(
                    'id'    => 9,
                    'title' => 'Post 9',
                    'url'   => 'https://example.test/?p=9',
                ),
            ),
            $list
        );
        $this->assertSame( SitePostsProvider::MAX + 1, $this->queries[1]['posts_per_page'] );
    }

    /**
     * Pillar content filling the cap skips the newest-posts query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pillar_content_filling_the_cap_skips_newest_posts(): void {
        $pillars = array();
        for ( $id = 1000; $id < 1000 + SitePostsProvider::MAX; $id++ ) {
            $pillars[] = $this->post( $id );
        }
        $this->stub_posts( $pillars, array( $this->post( 999 ) ) );

        $list = ( new SitePostsProvider() )->list( 42 );

        $this->assertCount( SitePostsProvider::MAX, $list );
        $this->assertCount( 1, $this->queries );
        $this->assertNotContains( 999, array_column( $list, 'id' ) );
    }

    /**
     * Stub get_posts(): pillar query and newest-posts query results.
     *
     * @param WP_Post[] $pillars Posts the pillar query returns.
     * @param WP_Post[] $newest  Posts the newest-posts query returns.
     *
     * @return void
     */
    private function stub_posts( array $pillars, array $newest ): void {
        Functions\when( 'get_posts' )->alias(
            function ( $args ) use ( $pillars, $newest ) {
                $this->queries[] = $args;
                return isset( $args['meta_key'] ) ? $pillars : $newest;
            }
        );
    }

    /**
     * A published post.
     *
     * @param int $id Post ID.
     *
     * @return WP_Post Post.
     */
    private function post( int $id ): WP_Post {
        $post             = new WP_Post();
        $post->ID         = $id;
        $post->post_title = 'Post ' . $id;
        return $post;
    }
}
