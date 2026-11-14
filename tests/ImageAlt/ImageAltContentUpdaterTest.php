<?php
/**
 * Tests for filling image alt text in post content.
 *
 * @package StatuteSeo\Tests\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\ImageAlt;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\ImageAlt\ImageAltContentUpdater;
use StatuteSeo\Optimize\PostContentWriter;

/**
 * ImageAltContentUpdater test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\ImageAlt\ImageAltContentUpdater
 */
class ImageAltContentUpdaterTest extends TestCase {

    /**
     * Set up Brain\Monkey.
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
     * Tear down Brain\Monkey and the database stand-in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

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
     * Images explicitly marked decorative keep their empty alt; a plain empty alt is still filled.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_images_marked_decorative(): void {
        $content = '<img src="a.jpg" alt="" role="presentation" class="wp-image-12"/>'
            . '<img src="a.jpg" alt="" aria-hidden="true" class="wp-image-12"/>'
            . '<img src="a.jpg" alt="" class="wp-image-12"/>';

        $this->assertSame(
            '<img src="a.jpg" alt="" role="presentation" class="wp-image-12"/>'
            . '<img src="a.jpg" alt="" aria-hidden="true" class="wp-image-12"/>'
            . '<img src="a.jpg" alt="Shoes" class="wp-image-12"/>',
            ImageAltContentUpdater::fill_alt( $content, 12, 'Shoes' )
        );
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
    /**
     * Tricky markup: attribute order, single quotes, srcset, captions and uppercase tags.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_tricky_markup_changes_only_the_image_alt(): void {
        $cases = array(
            'alt after class'        => array(
                '<img class="wp-image-5" src="a.jpg" alt="">',
                '<img class="wp-image-5" src="a.jpg" alt="Dog">',
            ),
            'single quotes'          => array(
                "<img src='a.jpg' alt='' class='size-large wp-image-5'>",
                "<img src='a.jpg' alt=\"Dog\" class='size-large wp-image-5'>",
            ),
            'srcset and sizes'       => array(
                '<img src="a.jpg" srcset="a-300.jpg 300w, a-1024.jpg 1024w" sizes="(max-width: 300px) 100vw, 300px" class="wp-image-5"/>',
                '<img alt="Dog" src="a.jpg" srcset="a-300.jpg 300w, a-1024.jpg 1024w" sizes="(max-width: 300px) 100vw, 300px" class="wp-image-5"/>',
            ),
            'figure with caption'    => array(
                '<figure class="wp-block-image"><img src="a.jpg" alt="" class="wp-image-5"/><figcaption class="wp-element-caption">A <em>dog</em> alt=""</figcaption></figure>',
                '<figure class="wp-block-image"><img src="a.jpg" alt="Dog" class="wp-image-5"/><figcaption class="wp-element-caption">A <em>dog</em> alt=""</figcaption></figure>',
            ),
            'classic caption'        => array(
                '[caption id="attachment_5" align="alignnone" width="300"]<img class="size-medium wp-image-5" src="a.jpg" alt="" width="300" /> A dog[/caption]',
                '[caption id="attachment_5" align="alignnone" width="300"]<img class="size-medium wp-image-5" src="a.jpg" alt="Dog" width="300" /> A dog[/caption]',
            ),
            'uppercase tag'          => array(
                '<IMG SRC="a.jpg" CLASS="wp-image-5">',
                '<img alt="Dog" SRC="a.jpg" CLASS="wp-image-5">',
            ),
            'greater-than in value'  => array(
                '<img title="a > b" alt="" class="wp-image-5">',
                '<img title="a > b" alt="Dog" class="wp-image-5">',
            ),
            'unquoted class'         => array(
                '<img src="a.jpg" class=wp-image-5>',
                '<img src="a.jpg" class=wp-image-5>',
            ),
            'alt inside other value' => array(
                '<img title="x alt=y" class="wp-image-5">',
                '<img title="x alt=y" class="wp-image-5">',
            ),
        );

        foreach ( $cases as $name => $case ) {
            $this->assertSame( $case[1], ImageAltContentUpdater::fill_alt( $case[0], 5, 'Dog' ), $name );
        }
    }

    /**
     * Posts are found by the exact image class, and only posts the user who started the run may edit are written.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_apply_matches_exact_class_and_writes_only_posts_the_user_may_edit(): void {
        $wpdb        = Mockery::mock();
        $wpdb->posts = 'wp_posts';
        $wpdb->shouldReceive( 'esc_like' )->andReturnArg( 0 );
        $wpdb->shouldReceive( 'prepare' )
            ->once()
            ->with( Mockery::pattern( '/post_content LIKE %s AND post_content REGEXP %s/' ), '%wp-image-7%', 'wp-image-7([^0-9]|$)', 100 )
            ->andReturn( 'SQL' );
        $wpdb->shouldReceive( 'get_col' )->andReturn( array( '30', '31' ) );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.

        Functions\when( 'user_can' )->alias(
            function ( $user_id, $capability, $post_id ) {
                return 5 === $user_id && 'edit_post' === $capability && 31 === $post_id;
            }
        );
        Functions\when( 'get_post_field' )->justReturn( '<img alt="" class="wp-image-7"/>' );
        Functions\when( 'has_filter' )->justReturn( false );
        Functions\when( 'wp_slash' )->returnArg();
        $written = array();
        Functions\when( 'wp_update_post' )->alias(
            function ( $post ) use ( &$written ) {
                $written[ $post['ID'] ] = $post['post_content'];
                return $post['ID'];
            }
        );

        $updated = ( new ImageAltContentUpdater( new PostContentWriter() ) )->apply( 7, 'Dog', 5 );

        $this->assertSame( 1, $updated );
        $this->assertSame( array( 31 => '<img alt="Dog" class="wp-image-7"/>' ), $written );
    }
}
