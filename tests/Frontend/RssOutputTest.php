<?php
/**
 * Tests for the RSS before and after content snippets.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\RssOutput;
use StatuteSeo\Settings;

/**
 * The snippets are escaped with wp_kses_post() when they are added to the feed.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\RssOutput
 */
class RssOutputTest extends TestCase {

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

        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_title' )->justReturn( 'Post' );
        Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'esc_html' )->returnArg();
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
     * Both snippets pass through wp_kses_post() around the content.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_snippets_are_escaped_on_output(): void {
        $settings = Mockery::mock( 'alias:' . Settings::class );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key ) {
                return 'rss_before_content' === $key ? 'Before %BLOGLINK%<script>x</script>' : 'After';
            }
        );
        Functions\expect( 'wp_kses_post' )->twice()->andReturnUsing(
            static function ( $html ) {
                return '[kses]' . str_replace( '<script>x</script>', '', $html );
            }
        );

        $out = ( new RssOutput() )->filter_feed_content( '<p>Body</p>' );

        $this->assertSame( '[kses]Before <a href="https://example.test/">Site</a><p>Body</p>[kses]After', $out );
    }
}
