<?php
/**
 * Tests for PostLinks.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\PostLinks;
use WP_Post;

/**
 * The links of a post, split into internal and external links.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\PostLinks
 */
class PostLinksTest extends TestCase {

    /**
     * Set up Brain Monkey and the URL helpers.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'url_to_postid' )->justReturn( 12 );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A post with one internal and one external link.
     *
     * @return WP_Post Post.
     */
    private function post(): WP_Post {
        $post               = new WP_Post();
        $post->post_content = '<p><a href="https://example.test/about/">About <b>us</b></a> and <a href="https://other.test/">Other</a></p>';

        return $post;
    }

    /**
     * With the links listed, each group has its links, anchor text and linked post.
     *
     * @return void
     */
    public function test_lists_the_links(): void {
        $links = ( new PostLinks() )->of( $this->post(), true );

        $this->assertSame( 2, $links['total'] );
        $this->assertSame( 1, $links['internal']['count'] );
        $this->assertSame(
            array(
                'url'            => 'https://example.test/about/',
                'type'           => 'internal',
                'text'           => 'About us',
                'target_post_id' => 12,
            ),
            $links['internal']['urls'][0]
        );
        $this->assertSame( 'https://other.test/', $links['external']['urls'][0]['url'] );
    }

    /**
     * Without the links listed, only the counts are filled, as the REST route answers.
     *
     * @return void
     */
    public function test_counts_only(): void {
        $links = ( new PostLinks() )->of( $this->post(), false );

        $this->assertSame( 1, $links['external']['count'] );
        $this->assertSame( array(), $links['internal']['urls'] );
        $this->assertSame( array(), $links['external']['urls'] );
    }
}
