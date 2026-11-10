<?php
/**
 * Tests for filling image alt text in post content.
 *
 * @package StatuteSeo\Tests\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\ImageAlt;

use PHPUnit\Framework\TestCase;
use StatuteSeo\ImageAlt\ImageAltContentUpdater;

/**
 * ImageAltContentUpdater::fill_alt() test suite.
 *
 * @covers \StatuteSeo\ImageAlt\ImageAltContentUpdater
 */
class ImageAltContentUpdaterTest extends TestCase {

    /**
     * An image block with an empty alt gets the alt text; the block comment is untouched.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_empty_alt_in_image_block(): void {
        $content = '<!-- wp:image {"id":12,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="" class="wp-image-12"/></figure><!-- /wp:image -->';

        $this->assertSame(
            '<!-- wp:image {"id":12,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.com/a.jpg" alt="Red &quot;running&quot; shoes" class="wp-image-12"/></figure><!-- /wp:image -->',
            ImageAltContentUpdater::fill_alt( $content, 12, 'Red "running" shoes' )
        );
    }

    /**
     * A classic image without an alt attribute gets one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adds_missing_alt(): void {
        $content = '<p>Hi</p><img class="alignnone size-full wp-image-12" src="a.jpg" width="10" />';

        $this->assertSame(
            '<p>Hi</p><img alt="Shoes" class="alignnone size-full wp-image-12" src="a.jpg" width="10" />',
            ImageAltContentUpdater::fill_alt( $content, 12, 'Shoes' )
        );
    }

    /**
     * Alt text someone wrote, and other images, are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_written_alt_and_other_images(): void {
        $content = '<img src="a.jpg" alt="Written by hand" class="wp-image-12"/>'
            . '<img src="b.jpg" alt="" class="wp-image-123"/>'
            . '<img src="c.jpg" alt="" data-alt="x" class="photo"/>';

        $this->assertSame( $content, ImageAltContentUpdater::fill_alt( $content, 12, 'Shoes' ) );
    }

    /**
     * Every use of the image in a post is filled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_every_use(): void {
        $content = '<img alt="" class="wp-image-7"/><img alt=" " class="wp-image-7"/>';

        $this->assertSame(
            '<img alt="Dog" class="wp-image-7"/><img alt="Dog" class="wp-image-7"/>',
            ImageAltContentUpdater::fill_alt( $content, 7, 'Dog' )
        );
    }
}
