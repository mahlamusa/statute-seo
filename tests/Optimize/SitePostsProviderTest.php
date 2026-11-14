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
     * @return void
     */
    public function test_lists_pillar_content_first(): void {
        $this->stub_posts( array( $this->post( 3 ) ), array( $this->post( 9 ), $this->post( 8 ) ) );

        $list = ( new SitePostsProvider() )->list( 42 );

        $this->assertSame( array( 3, 9, 8 ), array_column( $list, 'id' ) );
        $this->assertSame( '_statute_seo_pillar_content', $this->queries[0]['meta_key'] );
        $this->assertSame( '1', $this->queries[0]['meta_value'] );
        $this->assertSame( array( 42 ), $this->queries[0]['exclude'] );
        $this->assertArrayNotHasKey( 'meta_key', $this->queries[1] );
        $this->assertSame( array( 42, 3 ), $this->queries[1]['exclude'] );
        $this->assertSame( SitePostsProvider::MAX - 1, $this->queries[1]['posts_per_page'] );
    }

    /**
     * Without pillar content the list is the newest posts up to the cap.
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
        $this->assertSame( SitePostsProvider::MAX, $this->queries[1]['posts_per_page'] );
    }

    /**
     * Pillar content filling the cap skips the newest-posts query.
     *
     * @return void
     */
    public function test_pillar_content_filling_the_cap_skips_newest_posts(): void {
        $pillars = array();
        for ( $id = 1; $id <= SitePostsProvider::MAX; $id++ ) {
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
