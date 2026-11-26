<?php
/**
 * Tests for the link counts stored when a post is saved.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LinkCounter;
use StatuteSeo\TrackedPostTypes;
use WP_Post;

/**
 * The counts come from the content WordPress saved, never from the request body.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\LinkCounter
 */
class LinkCounterTest extends TestCase {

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

        Functions\when( 'wp_is_post_revision' )->justReturn( false );
        Functions\when( 'wp_is_post_autosave' )->justReturn( false );
        Functions\when( 'home_url' )->justReturn( 'https://example.test' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'url_to_postid' )->justReturn( 0 );
        Functions\when( 'current_user_can' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey, Mockery and the request body.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $_POST['post_content'] );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A post_content field in the request is ignored; the saved content is counted.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_counts_the_saved_content_not_the_request_body(): void {
        $types = Mockery::mock( 'alias:' . TrackedPostTypes::class );
        $types->shouldReceive( 'get' )->andReturn( array( 'post' ) );

        $_POST['post_content'] = '<a href="https://other.example.org/a">a</a><a href="https://other.example.org/b">b</a>';

        $post               = new WP_Post();
        $post->post_type    = 'post';
        $post->post_content = '<a href="https://example.test/about/">About</a> <a href="https://other.example.org/">Other</a>';

        $stored = array();
        Functions\when( 'update_post_meta' )->alias(
            static function ( $post_id, $key, $value ) use ( &$stored ) {
                $stored[ $key ] = $value;
                return true;
            }
        );

        ( new LinkCounter() )->on_save_post( 5, $post );

        $this->assertSame( 1, $stored[ LinkCounter::META_INTERNAL_LINKS ] );
        $this->assertSame( 1, $stored[ LinkCounter::META_EXTERNAL_LINKS ] );
    }

    /**
     * Revisions and autosaves are not counted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_revisions_and_autosaves(): void {
        $post               = new WP_Post();
        $post->post_type    = 'post';
        $post->post_content = '<a href="https://other.example.org/">Other</a>';

        Functions\expect( 'update_post_meta' )->never();

        Functions\when( 'wp_is_post_revision' )->justReturn( 4 );
        ( new LinkCounter() )->on_save_post( 5, $post );

        Functions\when( 'wp_is_post_revision' )->justReturn( false );
        Functions\when( 'wp_is_post_autosave' )->justReturn( 4 );
        ( new LinkCounter() )->on_save_post( 6, $post );

        $this->addToAssertionCount( 1 );
    }
}
