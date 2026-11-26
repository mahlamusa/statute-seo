<?php
/**
 * Tests for the Image SEO Add missing alt text setting.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\ImageSeo;
use StatuteSeo\Settings;

/**
 * The block editor saves alt="" when no alt text was written, so an empty alt
 * counts as missing and is filled in. Images explicitly marked decorative keep
 * their empty alt, and written alt text is never replaced.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\ImageSeo
 */
class ImageSeoAltTest extends TestCase {

    /**
     * Set up Brain\Monkey and the post context.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'get_the_ID' )->justReturn( 7 );
        Functions\when( 'get_the_title' )->justReturn( 'Sourdough' );
        Functions\when( 'get_the_category' )->justReturn( array() );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Run the content filter with Add missing alt text on and the %title% format.
     *
     * @since 1.0.0
     *
     * @param string $content Post content.
     *
     * @return string Filtered content.
     */
    private function filter( string $content ): string {
        $settings = Mockery::mock( 'alias:' . Settings::class );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return 'add_title' === $key ? false : $default_value;
            }
        );

        return ( new ImageSeo() )->filter_content( $content );
    }

    /**
     * Empty, absent, decorative and written alts are each handled as described.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fills_empty_and_absent_alts_and_keeps_decorative_ones(): void {
        $out = $this->filter(
            '<img src="/a.jpg" alt="" class="wp-image-1" />'
            . '<img src="/b.jpg" />'
            . '<img src="/c.jpg" alt="" role="presentation" />'
            . '<img src="/d.jpg" alt="" aria-hidden="true" />'
            . '<img src="/e.jpg" alt="Written" />'
        );

        $this->assertSame(
            '<img alt="Sourdough" src="/a.jpg" class="wp-image-1" />'
            . '<img alt="Sourdough" src="/b.jpg" />'
            . '<img src="/c.jpg" alt="" role="presentation" />'
            . '<img src="/d.jpg" alt="" aria-hidden="true" />'
            . '<img src="/e.jpg" alt="Written" />',
            $out
        );
    }

    /**
     * A $0 or backslash in the post title stays literal text in the alt.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_back_references_in_the_title_are_kept_as_text(): void {
        Functions\when( 'get_the_title' )->justReturn( 'Price $0 \\1' );

        $out = $this->filter( '<img src="/a.jpg" />' );

        $this->assertSame( '<img alt="Price $0 \\1" src="/a.jpg" />', $out );
    }
}
