<?php
/**
 * Tests for the Web Stories integration hooks and poster lookup.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\WebStories;

/**
 * Web Stories adds the core canonical to its story head on `init`, after
 * Statute SEO registers its hooks, and stores the poster as an object under
 * the `web_stories_poster` meta key.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WebStories
 */
class WebStoriesTest extends TestCase {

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
     * The core canonical Web Stories adds on init is removed once WordPress has loaded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_core_canonical_is_removed_after_web_stories_adds_it(): void {
        $module = new WebStories();
        $module->register_hooks();

        $this->assertNotFalse( has_action( 'wp_loaded', array( $module, 'remove_core_canonical' ) ) );

        // Web Stories registers its story head callbacks on init.
        add_action( 'web_stories_story_head', 'rel_canonical' );

        $module->remove_core_canonical();

        $this->assertFalse( has_action( 'web_stories_story_head', 'rel_canonical' ) );
    }

    /**
     * The poster URL comes from the poster object Web Stories stores.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_poster_url_is_read_from_the_web_stories_poster_object(): void {
        Functions\expect( 'get_post_meta' )
            ->once()
            ->with( 5, 'web_stories_poster', true )
            ->andReturn(
                array(
                    'url'    => 'https://cdn.example.com/poster.jpg',
                    'width'  => 640,
                    'height' => 853,
                )
            );
        Functions\expect( 'get_the_post_thumbnail_url' )->never();

        $this->assertSame( 'https://cdn.example.com/poster.jpg', WebStories::get_poster_url( 5 ) );
    }

    /**
     * The featured image is used when the story has no stored poster.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_poster_url_falls_back_to_featured_image(): void {
        Functions\when( 'get_post_meta' )->justReturn( array() );
        Functions\when( 'get_the_post_thumbnail_url' )->justReturn( 'https://example.com/featured.jpg' );

        $this->assertSame( 'https://example.com/featured.jpg', WebStories::get_poster_url( 5 ) );
    }
}
