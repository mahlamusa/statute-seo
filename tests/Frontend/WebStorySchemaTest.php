<?php
/**
 * Tests that the Web Stories schema switch alone controls story Article markup.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\SchemaOutput;
use WP_Post;

/**
 * The Web Stories module turns off the Article markup Web Stories prints, so
 * its own schema switch must decide whether a story gets Article markup,
 * whatever the Rich Snippet module would pick for the post.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\SchemaOutput
 */
class WebStorySchemaTest extends TestCase {

    /**
     * Set up Brain\Monkey and a singular web story request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubEscapeFunctions();
        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'wp_json_encode' )->alias(
            static function ( $data, $flags = 0 ) {
                return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stands in for wp_json_encode() itself.
            }
        );

        $post            = new WP_Post();
        $post->ID        = 9;
        $post->post_type = 'web-story';

        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 9 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/web-stories/tour/' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/web-stories/tour/' );
        Functions\when( 'get_the_title' )->justReturn( 'Tour' );
        Functions\when( 'get_the_date' )->justReturn( '2026-11-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-11-02T00:00:00+00:00' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ann' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ann/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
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
     * Stub the plugin collaborators for a web story with Rich Snippet on.
     *
     * @since 1.0.0
     *
     * @param bool $schema_on Value of the Web Stories schema switch.
     *
     * @return void
     */
    private function stub_plugin( bool $schema_on ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $schema_on ) {
                if ( 'web_stories' === $group && 'enable_schema' === $key ) {
                    return $schema_on;
                }
                return $default_value;
            }
        );

        $breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $breadcrumbs->shouldReceive( 'build_items' )->andReturn( array() );

        // Rich Snippet would give every post Article markup.
        $rich_snippet = Mockery::mock( 'alias:\StatuteSeo\Frontend\RichSnippet' );
        $rich_snippet->shouldReceive( 'is_module_enabled' )->andReturn( true );
        $rich_snippet->shouldReceive( 'get_schema_type' )->andReturn( 'Article' );
        $rich_snippet->shouldReceive( 'is_article_type' )->andReturn( true );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( true );
        $web_stories->shouldReceive( 'get_poster_url' )->andReturn( '' );
    }

    /**
     * Render the schema block and return the @type of every graph entity.
     *
     * @since 1.0.0
     *
     * @return string[] Entity types.
     */
    private function rendered_types(): array {
        ob_start();
        ( new SchemaOutput() )->output_schema();
        $html = (string) ob_get_clean();

        $this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $html, $match ) );
        $data = json_decode( $match[1], true );

        return array_column( $data['@graph'], '@type' );
    }

    /**
     * A story gets Article markup while the switch is on.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_story_gets_article_when_switch_is_on(): void {
        $this->stub_plugin( true );

        $this->assertContains( 'Article', $this->rendered_types() );
    }

    /**
     * A story gets no Article markup when the switch is off, even with Rich Snippet on.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_story_gets_no_article_when_switch_is_off(): void {
        $this->stub_plugin( false );

        $this->assertNotContains( 'Article', $this->rendered_types() );
    }
}
