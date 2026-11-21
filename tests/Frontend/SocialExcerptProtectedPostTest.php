<?php
/**
 * Tests for the excerpt fallback of the Open Graph and Twitter descriptions.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\OpenGraphOutput;
use StatuteSeo\Frontend\TwitterCardOutput;
use WP_Post;

/**
 * Without a social or SEO description, the share description falls back to
 * the post excerpt, except for a password protected post.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\OpenGraphOutput
 * @covers \StatuteSeo\Frontend\TwitterCardOutput
 */
class SocialExcerptProtectedPostTest extends TestCase {

    /**
     * Set up Brain\Monkey with no stored descriptions.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The Open Graph and Twitter fallback descriptions for a post.
     *
     * @since 1.0.0
     *
     * @param string $password Post password.
     *
     * @return string[] Open Graph description, then the Twitter one.
     */
    private function descriptions( string $password ): array {
        $post                = new WP_Post();
        $post->ID            = 3;
        $post->post_excerpt  = 'Hand-written excerpt';
        $post->post_password = $password;
        Functions\when( 'get_post' )->justReturn( $post );

        $og = new ReflectionMethod( OpenGraphOutput::class, 'get_og_description' );
        $og->setAccessible( true );
        $twitter = new ReflectionMethod( TwitterCardOutput::class, 'get_facebook_description' );
        $twitter->setAccessible( true );

        return array( $og->invoke( new OpenGraphOutput(), 3 ), $twitter->invoke( new TwitterCardOutput(), 3 ) );
    }

    /**
     * An open post falls back to its excerpt.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_open_post_uses_its_excerpt(): void {
        $this->assertSame( array( 'Hand-written excerpt', 'Hand-written excerpt' ), $this->descriptions( '' ) );
    }

    /**
     * A password protected post gives no excerpt description.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_gives_no_excerpt(): void {
        $this->assertSame( array( '', '' ), $this->descriptions( 'secret' ) );
    }
}
