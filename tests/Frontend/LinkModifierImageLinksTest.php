<?php
/**
 * Tests for the Nofollow image links setting.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LinkModifier;
use StatuteSeo\Settings;

/**
 * Nofollow image links adds rel="nofollow" to links whose address is an image
 * file, internal or external. A link that wraps an image but points to a page
 * is left alone. The setting help text describes this behaviour.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LinkModifier
 */
class LinkModifierImageLinksTest extends TestCase {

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

        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'esc_attr' )->returnArg();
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
     * Run the content filter with only Nofollow image links on.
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
            static function ( $group, $key ) {
                return 'nofollow_image_links' === $key;
            }
        );

        return ( new LinkModifier() )->modify_links( $content );
    }

    /**
     * Links to image files get nofollow, whether internal or external.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_links_to_image_files_get_nofollow(): void {
        $out = $this->filter( '<a href="https://example.test/photo.jpg">a</a> <a href="https://cdn.example.org/b.webp?x=1">b</a>' );

        $this->assertSame( 2, substr_count( $out, 'rel="nofollow"' ) );
    }

    /**
     * A link that wraps an image but points to a page is left alone.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_link_wrapping_an_image_to_a_page_is_unchanged(): void {
        $content = '<a href="https://example.test/about/"><img src="https://example.test/photo.jpg" alt="x" /></a>';

        $this->assertSame( $content, $this->filter( $content ) );
    }

    /**
     * The help text describes the image file check, not links that wrap images.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_help_text_matches_the_behaviour(): void {
        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html__' )->returnArg();
        Functions\when( 'apply_filters' )->returnArg( 2 );

        $schema = Settings::get_schema();
        $help   = $schema['general']['fields']['nofollow_image_links']['help'];

        $this->assertStringContainsString( 'point to an image file', $help );
        $this->assertStringNotContainsString( 'wrap images', $help );
    }
}
