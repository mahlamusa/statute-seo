<?php
/**
 * Tests for IndexNow auto-submit on post status changes.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\IndexNowAutoSubmit;
use WP_Post;

/**
 * Auto-submit must follow the Instant Indexing module toggle, because the
 * module also serves the key file IndexNow checks submissions against.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\IndexNowAutoSubmit
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class IndexNowAutoSubmitTest extends TestCase {

    /**
     * URLs passed to the IndexNow queue.
     *
     * @var array<int, string>
     */
    private static array $queued = array();

    /**
     * Set up Brain Monkey and the WordPress functions the handler calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        self::$queued = array();
        Functions\when( 'wp_is_post_revision' )->justReturn( false );
        Functions\when( 'wp_is_post_autosave' )->justReturn( false );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/hello/' );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return $default_value;
            }
        );

        $service = Mockery::mock( 'overload:\StatuteSeo\Services\IndexNowService' );
        $service->shouldReceive( 'queue_url_for_submission' )->andReturnUsing(
            static function ( $url ) {
                self::$queued[] = $url;
            }
        );
    }

    /**
     * Tear down Brain Monkey and Mockery.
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
     * Stub the Instant Indexing module state.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the module is on.
     *
     * @return void
     */
    private function stub_module( bool $enabled ): void {
        $registry = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $registry->shouldReceive( 'is_enabled' )->with( 'instant-indexing' )->andReturn( $enabled );
    }

    /**
     * Build a post of the given type.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type.
     *
     * @return WP_Post
     */
    private function post( string $post_type = 'post' ): WP_Post {
        $post            = new WP_Post();
        $post->ID        = 5;
        $post->post_type = $post_type;
        return $post;
    }

    /**
     * Publishing queues nothing while the module is off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_publish_is_not_submitted_when_module_is_off(): void {
        $this->stub_module( false );

        ( new IndexNowAutoSubmit() )->on_post_status_transition( 'publish', 'draft', $this->post() );

        $this->assertSame( array(), self::$queued );
    }

    /**
     * Publishing queues the URL while the module is on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_publish_is_submitted_when_module_is_on(): void {
        $this->stub_module( true );

        ( new IndexNowAutoSubmit() )->on_post_status_transition( 'publish', 'draft', $this->post() );

        $this->assertSame( array( 'https://example.test/hello/' ), self::$queued );
    }

    /**
     * Unpublishing queues the URL so search engines drop it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unpublish_is_submitted_when_module_is_on(): void {
        $this->stub_module( true );

        ( new IndexNowAutoSubmit() )->on_post_status_transition( 'draft', 'publish', $this->post() );

        $this->assertSame( array( 'https://example.test/hello/' ), self::$queued );
    }

    /**
     * Draft-to-draft saves and post types outside the auto-submit list queue nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unpublished_saves_and_other_post_types_are_skipped(): void {
        $this->stub_module( true );
        $handler = new IndexNowAutoSubmit();

        $handler->on_post_status_transition( 'draft', 'draft', $this->post() );
        $handler->on_post_status_transition( 'publish', 'draft', $this->post( 'attachment' ) );

        $this->assertSame( array(), self::$queued );
    }
}
