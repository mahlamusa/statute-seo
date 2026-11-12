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
 * The render request is built from the saved post and the site defaults.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageRequestBuilder
 * @since 1.0.0
 */
class OgImageRequestBuilderTest extends TestCase {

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
        Functions\when( 'get_the_title' )->alias(
            function ( $post ) {
                return 'Private: ' . $post->post_title;
            }
        );
        Functions\when( 'get_theme_mod' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->alias(
            function ( $text, $words, $more ) {
                $parts = preg_split( '/\s+/', trim( wp_strip_all_tags( $text ) ) );
                return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : implode( ' ', $parts );
            }
        );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 9 );
        Functions\when( 'wp_get_attachment_url' )->alias(
            function ( $id ) {
                return 9 === $id ? 'https://example.com/featured.jpg' : 'https://example.com/custom-logo.png';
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
     * A post with the given fields.
     *
     * @since 1.0.0
     *
     * @param string $title   Title.
     * @param string $excerpt Excerpt.
     * @param string $content Content.
     *
     * @return WP_Post Post.
     */
    private function post( string $title, string $excerpt = '', string $content = '' ): WP_Post {
        return new WP_Post(
            (object) array(
                'ID'           => 5,
                'post_title'   => $title,
                'post_excerpt' => $excerpt,
                'post_content' => $content,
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
    private function defaults( string $template, string $primary = '', string $logo_source = 'theme', string $logo = '' ): array {
        return array(
            'template'        => $template,
            'primary_color'   => $primary,
            'secondary_color' => '',
            'logo_source'     => $logo_source,
            'logo_url'        => $logo,
        );
    }

    /**
     * Title and excerpt are plain text; empty brand values are not sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_builds_plain_title_and_excerpt_without_empty_brand(): void {
        $body = ( new OgImageRequestBuilder() )->build(
            $this->post( 'Tom &amp; <b>Jerry</b>', '  A short   excerpt. ' ),
            $this->defaults( 'gradient' )
        );

        $this->assertSame(
            array(
                'title'    => 'Tom & Jerry',
                'excerpt'  => 'A short excerpt.',
                'template' => 'gradient',
            ),
            $body
        );
    }

    /**
     * Without an excerpt the first words of the content are used.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_falls_back_to_trimmed_content(): void {
        $content = '<p>' . implode( ' ', array_fill( 0, 40, 'word' ) ) . '</p>';

        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T', '', $content ), $this->defaults( 'minimal' ) );

        $this->assertSame( implode( ' ', array_fill( 0, 30, 'word' ) ) . '…', $body['excerpt'] );
    }

    /**
     * Title and excerpt are cut to the lengths the cloud accepts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_clips_long_title_and_excerpt(): void {
        $body = ( new OgImageRequestBuilder() )->build(
            $this->post( str_repeat( 'é', 300 ), str_repeat( 'a', 600 ) ),
            $this->defaults( 'gradient' )
        );

        $this->assertSame( 255, mb_strlen( $body['title'] ) );
        $this->assertSame( 500, mb_strlen( $body['excerpt'] ) );
    }

    /**
     * Brand values are sent when set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sends_set_brand_values(): void {
        $body = ( new OgImageRequestBuilder() )->build(
            $this->post( 'T', 'E' ),
            $this->defaults( 'gradient', '#112233', 'custom', 'https://example.com/logo.png' )
        );

        $this->assertSame(
            array(
                'primary_color' => '#112233',
                'logo_url'      => 'https://example.com/logo.png',
            ),
            $body['brand']
        );
    }

    /**
     * Only the overlay template gets the featured image.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sends_featured_image_only_for_overlay(): void {
        $builder = new OgImageRequestBuilder();

        $this->assertSame( 'https://example.com/featured.jpg', $builder->build( $this->post( 'T', 'E' ), $this->defaults( 'overlay' ) )['featured_image_url'] );
        $this->assertArrayNotHasKey( 'featured_image_url', $builder->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient' ) ) );
        $this->assertArrayNotHasKey( 'featured_image_url', $builder->build( $this->post( 'T', 'E' ), $this->defaults( 'minimal' ) ) );
    }

    /**
     * The raw post title is sent, never the display title with its Private or Protected prefix.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_uses_raw_title_without_display_prefix(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'Members news' ), $this->defaults( 'gradient' ) );

        $this->assertSame( 'Members news', $body['title'] );
    }

    /**
     * The theme logo source sends the theme custom logo, not the saved custom URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_theme_logo_source_sends_theme_custom_logo(): void {
        Functions\when( 'get_theme_mod' )->justReturn( 12 );

        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient', '', 'theme', 'https://example.com/logo.png' ) );

        $this->assertSame( 'https://example.com/custom-logo.png', $body['brand']['logo_url'] );
    }

    /**
     * The theme logo source sends no logo when the theme has none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_theme_logo_source_without_theme_logo_sends_no_brand(): void {
        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient' ) );

        $this->assertArrayNotHasKey( 'brand', $body );
    }

    /**
     * The custom logo source sends the saved URL, never the theme custom logo.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_logo_source_sends_custom_url(): void {
        Functions\when( 'get_theme_mod' )->justReturn( 12 );

        $builder = new OgImageRequestBuilder();

        $this->assertSame( 'https://example.com/logo.png', $builder->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient', '', 'custom', 'https://example.com/logo.png' ) )['brand']['logo_url'] );
        $this->assertArrayNotHasKey( 'brand', $builder->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient', '', 'custom' ) ) );
    }

    /**
     * The none logo source sends no logo, even with a theme logo and a saved URL.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_none_logo_source_sends_no_logo(): void {
        Functions\when( 'get_theme_mod' )->justReturn( 12 );

        $body = ( new OgImageRequestBuilder() )->build( $this->post( 'T', 'E' ), $this->defaults( 'gradient', '#112233', 'none', 'https://example.com/logo.png' ) );

        $this->assertSame( array( 'primary_color' => '#112233' ), $body['brand'] );
    }
}
