<?php
/**
 * Tests for leaving excluded posts out of llms.txt.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\LlmsTxtOutput;
use WP_Post;
use WP_Query;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * Checks that excluded posts never appear and the per type cap still fills.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LlmsTxtOutput
 * @covers \StatuteSeo\Utils\ExcludedIds
 */
class LlmsTxtOutputExcludedPostsTest extends TestCase {

    /**
     * Stub the WordPress functions and a site of ten posts, newest first.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();
        Functions\stubEscapeFunctions();

        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'wp_reset_postdata' )->justReturn( null );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post_id ) {
                return 'https://example.test/?p=' . $post_id;
            }
        );

        WP_Query::$handler = function ( array $args ): array {
            $this->assertArrayNotHasKey( 'post__not_in', $args );

            $posts = array();
            foreach ( range( 1, 10 ) as $id ) {
                $post             = new WP_Post();
                $post->ID         = $id;
                $post->post_title = 'Post ' . $id;
                $posts[]          = $post;
            }
            $limit = (int) $args['posts_per_page'];
            return $limit > 0 ? array_slice( $posts, 0, $limit ) : $posts;
        };
    }

    /**
     * Tear down Brain Monkey and the query handler.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Entries for a post type through the private builder.
     *
     * @since 1.0.0
     *
     * @param int   $max_posts Per type cap.
     * @param int[] $excluded  Excluded post IDs.
     *
     * @return string[] Entries.
     */
    private function entries( int $max_posts, array $excluded ): array {
        $method = new ReflectionMethod( LlmsTxtOutput::class, 'get_entries_for_post_type' );
        $method->setAccessible( true );
        return $method->invoke( new LlmsTxtOutput(), 'post', $max_posts, $excluded, false );
    }

    /**
     * Excluded posts are left out and the cap is still filled from later posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_excluded_posts_are_left_out_and_cap_fills(): void {
        $entries = $this->entries( 4, array( 1, 3, 99 ) );

        $this->assertSame(
            array(
                '- [Post 2](https://example.test/?p=2)',
                '- [Post 4](https://example.test/?p=4)',
                '- [Post 5](https://example.test/?p=5)',
                '- [Post 6](https://example.test/?p=6)',
            ),
            $entries
        );
        $this->assertSame( 7, WP_Query::$last_args['posts_per_page'] );
    }

    /**
     * A cap of 0 uses the WordPress posts per page setting, with or without excluded posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_zero_cap_uses_posts_per_page_setting(): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) {
                return 'posts_per_page' === $name ? '3' : $fallback;
            }
        );

        $this->assertCount( 3, $this->entries( 0, array() ) );
        $this->assertSame( 3, WP_Query::$last_args['posts_per_page'] );

        $entries = $this->entries( 0, array( 2 ) );
        $this->assertSame(
            array(
                '- [Post 1](https://example.test/?p=1)',
                '- [Post 3](https://example.test/?p=3)',
                '- [Post 4](https://example.test/?p=4)',
            ),
            $entries
        );
    }

    /**
     * A negative cap lists every post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_negative_cap_lists_every_post(): void {
        $this->assertCount( 9, $this->entries( -1, array( 2 ) ) );
        $this->assertSame( -1, WP_Query::$last_args['posts_per_page'] );
    }

    /**
     * Without excluded posts the query reads exactly the cap.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_without_exclusions_reads_the_cap(): void {
        $this->assertCount( 4, $this->entries( 4, array() ) );
        $this->assertSame( 4, WP_Query::$last_args['posts_per_page'] );
    }
}
