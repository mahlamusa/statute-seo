<?php
/**
 * Tests for OgImageRequestBuilder.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageRequestBuilder;
use WP_Post;

/**
 * The render request is built from the saved post, the site defaults and the background image.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageRequestBuilder
 * @since 1.0.0
 */
class OgImageRequestBuilderTest extends TestCase {

    /**
     * Image sizes by attachment ID and size name: URL, width, height.
     *
     * @var array<int, array<string, array{0: string, 1: int, 2: int}>>
     */
    private array $sizes = array();

    /**
     * Set up Brain\Monkey and the WordPress helpers the builder calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_bloginfo' )->justReturn( 'Garden &amp; Home' );
        Functions\when( 'get_the_title' )->alias(
            function ( $post ) {
                return 'Private: ' . $post->post_title;
            }
        );
        Functions\when( 'get_theme_mod' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        $this->sizes = array(
            9  => array(
                'large'        => array( 'https://example.com/featured-1024x576.jpg', 1024, 576 ),
                'medium_large' => array( 'https://example.com/featured-768x432.jpg', 768, 432 ),
            ),
            12 => array(
                'medium' => array( 'https://example.com/logo-300x80.png', 300, 80 ),
            ),
        );
        Functions\when( 'wp_get_attachment_image_src' )->alias(
            function ( $id, $size ) {
                return $this->sizes[ $id ][ $size ] ?? false;
            }
        );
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
     * A post with the given title.
     *
     * @since 1.0.0
     *
     * @param string $title Title.
     *
     * @return WP_Post Post.
     */
    private function post( string $title ): WP_Post {
        return new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => $title,
                'post_excerpt' => 'An excerpt that is not drawn.',
                'post_content' => '',
            )
        );
    }

    /**
     * Defaults with the given template and brand values.
     *
     * @since 1.0.0
     *
     * @param string $template    Template.
     * @param string $primary     Primary colour.
     * @param string $logo_source Logo source: theme, custom or none.
     * @param string $logo        Custom logo URL.
     *
     * @return array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} Defaults.
     */
    private function defaults( string $template = 'gradient', string $primary = '', string $logo_source = 'theme', string $logo = '' ): array {
        return array(
            'template'        => $template,
            'primary_color'   => $primary,
            'secondary_color' => '',
            'logo_source'     => $logo_source,
            'logo_url'        => $logo,
        );
    }

    /**
     * A plain background sends the plain title, the site template, the post ID and the site name, and no excerpt.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plain_background_uses_site_template_without_excerpt(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( '<b>Fish &amp; chips</b>' ), $this->defaults( 'minimal' ), 0, 'minimal' );

        $this->assertSame(
            array(
                'title'     => 'Fish & chips',
                'template'  => 'minimal',
                'post_id'   => 5,
                'site_name' => 'Garden & Home',
            ),
            $body
        );
    }

    /**
     * A background image uses the overlay template and is sent at the large size.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_background_image_uses_overlay_and_large_size(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient' ), 9, 'overlay' );

        $this->assertSame( 'overlay', $body['template'] );
        $this->assertSame( 'https://example.com/featured-1024x576.jpg', $body['featured_image_url'] );
    }

    /**
     * A plain template chosen over a background image does not send the image, which only overlay draws.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_plain_template_over_background_image_sends_no_image(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient' ), 9, 'minimal' );

        $this->assertSame( 'minimal', $body['template'] );
        $this->assertArrayNotHasKey( 'featured_image_url', $body );
    }

    /**
     * An original too large for Statute Cloud, returned because no large size was made, falls back to a smaller size.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_too_large_original_falls_back_to_smaller_size(): void {
        $this->sizes[9]['large'] = array( 'https://example.com/featured.jpg', 4000, 2250 );

        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults(), 9, 'overlay' );

        $this->assertSame( 'https://example.com/featured-768x432.jpg', $body['featured_image_url'] );
    }

    /**
     * An overlay whose background image has no usable URL falls back to the site template.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_background_image_leaves_plain_background(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient' ), 404, 'overlay' );

        $this->assertSame( 'gradient', $body['template'] );
        $this->assertArrayNotHasKey( 'featured_image_url', $body );
    }

    /**
     * A long title is clipped to what the cloud accepts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_clips_long_title(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( str_repeat( 'a', 300 ) ), $this->defaults(), 0, 'gradient' );

        $this->assertSame( 255, mb_strlen( $body['title'] ) );
    }

    /**
     * The raw title is sent, without the Private or Protected prefix.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_uses_raw_title_without_display_prefix(): void {
        $this->assertSame( 'Secret plans', ( new OgImageRequestBuilder() )->build( $this->post( 'Secret plans' ), $this->defaults(), 0, 'gradient' )['title'] );
    }

    /**
     * Brand colours are sent when set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sends_set_brand_values(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient', '#112233', 'none' ), 0, 'gradient' );

        $this->assertSame( array( 'primary_color' => '#112233' ), $body['brand'] );
    }

    /**
     * The theme logo is sent at the medium size.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_theme_logo_is_sent_at_medium_size(): void {
        Functions\when( 'get_theme_mod' )->justReturn( 12 );

        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults(), 0, 'gradient' );

        $this->assertSame( array( 'logo_url' => 'https://example.com/logo-300x80.png' ), $body['brand'] );
    }

    /**
     * Without a theme logo no brand is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_theme_logo_source_without_theme_logo_sends_no_brand(): void {
        $this->assertArrayNotHasKey( 'brand', ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults(), 0, 'gradient' ) );
    }

    /**
     * The custom logo source sends the custom URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_logo_source_sends_custom_url(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient', '', 'custom', 'https://cdn.example/logo.png' ), 0, 'gradient' );

        $this->assertSame( 'https://cdn.example/logo.png', $body['brand']['logo_url'] );
    }

    /**
     * The none logo source sends no logo even when the theme has one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_none_logo_source_sends_no_logo(): void {
        Functions\when( 'get_theme_mod' )->justReturn( 12 );

        $this->assertArrayNotHasKey( 'brand', ( new OgImageRequestBuilder() )->build( $this->post( 'T' ), $this->defaults( 'gradient', '', 'none' ), 0, 'gradient' ) );
    }
}
