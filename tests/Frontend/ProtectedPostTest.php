<?php
/**
 * Tests for ProtectedPost.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\ProtectedPost;
use WP_Post;

/**
 * ProtectedPost test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\ProtectedPost
 */
class ProtectedPostTest extends TestCase {

    /**
     * Set up Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain Monkey.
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
     * Build a post.
     *
     * @since 1.0.0
     *
     * @param string $password Post password, empty for none.
     *
     * @return WP_Post Post.
     */
    private function post( string $password ): WP_Post {
        $post                = new WP_Post();
        $post->ID            = 3;
        $post->post_content  = 'Body text';
        $post->post_excerpt  = 'Excerpt text';
        $post->post_password = $password;

        return $post;
    }

    /**
     * A post without a password gives its body and excerpt.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unprotected_post_gives_body_and_excerpt(): void {
        $post = $this->post( '' );

        $this->assertFalse( ProtectedPost::is_protected( $post ) );
        $this->assertSame( 'Body text', ProtectedPost::content( $post ) );
        $this->assertSame( 'Excerpt text', ProtectedPost::excerpt( $post ) );
    }

    /**
     * A post with a password gives an empty body and excerpt.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_gives_empty_body_and_excerpt(): void {
        $post = $this->post( 'secret' );

        $this->assertTrue( ProtectedPost::is_protected( $post ) );
        $this->assertSame( '', ProtectedPost::content( $post ) );
        $this->assertSame( '', ProtectedPost::excerpt( $post ) );
    }

    /**
     * The ID lookup reports a password only for an existing post that has one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_protected_id(): void {
        $protected = $this->post( 'secret' );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) use ( $protected ) {
                return 3 === $id ? $protected : null;
            }
        );

        $this->assertTrue( ProtectedPost::is_protected_id( 3 ) );
        $this->assertFalse( ProtectedPost::is_protected_id( 4 ) );
        $this->assertFalse( ProtectedPost::is_protected_id( 0 ) );
    }
}
