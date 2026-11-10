<?php
/**
 * Tests for OptimizePreview.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Optimize\OptimizePreview;
use WP_Post;

/**
 * Covers the featured image and batch limit parts of the scope preview.
 *
 * @covers \StatuteSeo\Optimize\OptimizePreview
 */
class OptimizePreviewTest extends TestCase {

    /**
     * Set up Brain\Monkey: every post is editable.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );
        Functions\when( 'current_user_can' )->justReturn( true );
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
     * Only posts whose type supports a featured image, that have none and that
     * have a media library image in their content are listed.
     *
     * @return void
     */
    public function test_missing_featured_image(): void {
        Functions\when( 'get_post_field' )->alias(
            static function ( $field, $id ) {
                return 4 === $id ? '<p>No image.</p>' : '<img class="wp-image-9" src="a.jpg" alt="">';
            }
        );
        Functions\when( 'wp_attachment_is_image' )->justReturn( true );
        Functions\when( 'has_post_thumbnail' )->alias(
            static function ( $id ) {
                return 1 === $id;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                return 3 === $id ? 'no-thumbs' : 'post';
            }
        );
        Functions\when( 'post_type_supports' )->alias(
            static function ( $type ) {
                return 'post' === $type;
            }
        );

        $this->assertSame( array( 2 ), ( new OptimizePreview() )->missing_featured_image( array( 1, 2, 3, 4 ) ) );
    }

    /**
     * More unique posts than one batch takes are flagged.
     *
     * @return void
     */
    public function test_is_limited(): void {
        $this->assertFalse( OptimizePreview::is_limited( range( 1, OptimizePreview::MAX_POSTS ) ) );
        $this->assertFalse( OptimizePreview::is_limited( array_merge( range( 1, OptimizePreview::MAX_POSTS ), array( 1 ) ) ) );
        $this->assertTrue( OptimizePreview::is_limited( range( 1, OptimizePreview::MAX_POSTS + 1 ) ) );
    }
}
