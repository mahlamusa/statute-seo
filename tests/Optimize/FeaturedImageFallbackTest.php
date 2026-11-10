<?php
/**
 * Tests for FeaturedImageFallback.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\FeaturedImageFallback;
use WP_Post;

/**
 * Covers setting a missing featured image from the content.
 *
 * @covers \StatuteSeo\Optimize\FeaturedImageFallback
 */
class FeaturedImageFallbackTest extends TestCase {

    /**
     * Set up Brain\Monkey with a media library of image attachments 20 and 30.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'wp_attachment_is_image' )->alias(
            static function ( $id ) {
                return in_array( $id, array( 20, 30 ), true );
            }
        );
        Functions\when( 'attachment_url_to_postid' )->alias(
            static function ( $url ) {
                return 'https://example.test/uploads/photo.jpg' === $url ? 30 : 0;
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
     * A post with the given content.
     *
     * @param string $content Content.
     *
     * @return WP_Post Post.
     */
    private function post( string $content ): WP_Post {
        $post               = new WP_Post();
        $post->ID           = 5;
        $post->post_type    = 'post';
        $post->post_content = $content;
        return $post;
    }

    /**
     * The first content image that is an attachment becomes the featured image.
     *
     * @return void
     */
    public function test_sets_first_attachment_image(): void {
        Functions\when( 'has_post_thumbnail' )->justReturn( false );
        Functions\when( 'post_type_supports' )->justReturn( true );
        $post = $this->post( '<p><img src="https://cdn.test/external.jpg"></p><!-- wp:image {"id":20} --><figure><img src="a.jpg" class="wp-image-20"/></figure><!-- /wp:image -->' );
        Functions\expect( 'set_post_thumbnail' )->once()->with( $post, 20 )->andReturn( true );

        $this->assertTrue( ( new FeaturedImageFallback() )->apply( $post ) );
    }

    /**
     * Images without the class are looked up by URL, also without a size suffix.
     *
     * @return void
     */
    public function test_finds_attachment_by_url(): void {
        $fallback = new FeaturedImageFallback();
        $this->assertSame( 30, $fallback->first_attachment_id( '<img src="https://example.test/uploads/photo-300x200.jpg">' ) );
        $this->assertSame( 30, $fallback->first_attachment_id( '<img src="https://example.test/uploads/photo.jpg">' ) );
        $this->assertSame( 0, $fallback->first_attachment_id( '<img src="https://cdn.test/x.jpg"><img class="wp-image-99" src="y.jpg">' ) );
        $this->assertSame( 0, $fallback->first_attachment_id( '' ) );
    }

    /**
     * Posts that already have one, or whose type has none, are left alone.
     *
     * @return void
     */
    public function test_skips_when_set_or_unsupported(): void {
        Functions\expect( 'set_post_thumbnail' )->never();
        $post = $this->post( '<img class="wp-image-20" src="a.jpg">' );

        Functions\when( 'has_post_thumbnail' )->justReturn( true );
        Functions\when( 'post_type_supports' )->justReturn( true );
        $this->assertFalse( ( new FeaturedImageFallback() )->apply( $post ) );

        Functions\when( 'has_post_thumbnail' )->justReturn( false );
        Functions\when( 'post_type_supports' )->justReturn( false );
        $this->assertFalse( ( new FeaturedImageFallback() )->apply( $post ) );
    }
}
