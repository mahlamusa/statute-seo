<?php
/**
 * Tests for GenerateMetaOnPublish.
 *
 * @package StatuteSeo\Tests\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\BulkMeta;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\BulkMeta\GenerateMetaOnPublish;
use StatuteSeo\Cloud\CredentialStore;
use WP_Post;

/**
 * Covers when publishing a post queues a titles and descriptions run, and as which user.
 *
 * @covers \StatuteSeo\BulkMeta\GenerateMetaOnPublish
 */
class GenerateMetaOnPublishTest extends TestCase {

    /**
     * Stored content_ai settings.
     *
     * @var array<string, mixed>
     */
    private array $content_ai = array();

    /**
     * Arguments of each queued async action, keyed by hook.
     *
     * @var array<int, array{0: string, 1: array<int, int>}>
     */
    private array $queued = array();

    /**
     * Current user ID.
     *
     * @var int
     */
    private int $user_id = 0;

    /**
     * Set up Brain Monkey with settings, connection and scheduler stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubTranslationFunctions();

        $this->content_ai = array( GenerateMetaOnPublish::SETTING => true );
        $this->queued     = array();
        $this->user_id    = 3;

        $cache = new ReflectionProperty( CredentialStore::class, 'is_connected_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, null );

        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                if ( 'statute_seo_settings' === $name ) {
                    return array( 'content_ai' => $this->content_ai );
                }
                if ( 'statute_seo_cloud_account' === $name ) {
                    return array( 'connected' => true );
                }
                return $fallback;
            }
        );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        Functions\when( 'wp_is_post_revision' )->justReturn( false );
        Functions\when( 'wp_is_post_autosave' )->justReturn( false );
        Functions\when( 'get_current_user_id' )->alias(
            function () {
                return $this->user_id;
            }
        );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            function ( $hook, $args ) {
                $this->queued[] = array( $hook, $args );
                return 1;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * A post by author 8.
     *
     * @return WP_Post Post.
     */
    private function post(): WP_Post {
        return new WP_Post(
            (object) array(
                'ID'          => 12,
                'post_type'   => 'post',
                'post_author' => 8,
            )
        );
    }

    /**
     * Publishing queues one run as the user who published.
     *
     * @return void
     */
    public function test_queues_a_run_as_the_publisher(): void {
        ( new GenerateMetaOnPublish() )->on_transition( 'publish', 'draft', $this->post() );

        $this->assertSame( array( array( 'statute_seo_generate_meta_on_publish', array( 12, 3 ) ) ), $this->queued );
    }

    /**
     * A scheduled post published by cron runs as its author.
     *
     * @return void
     */
    public function test_scheduled_post_runs_as_the_author(): void {
        $this->user_id = 0;

        ( new GenerateMetaOnPublish() )->on_transition( 'publish', 'future', $this->post() );

        $this->assertSame( array( array( 'statute_seo_generate_meta_on_publish', array( 12, 8 ) ) ), $this->queued );
    }

    /**
     * Updating a published post, unpublishing or the setting being off queue nothing.
     *
     * @return void
     */
    public function test_skips_updates_and_the_setting_off(): void {
        $hook = new GenerateMetaOnPublish();
        $hook->on_transition( 'publish', 'publish', $this->post() );
        $hook->on_transition( 'draft', 'publish', $this->post() );

        $this->content_ai = array();
        $hook->on_transition( 'publish', 'draft', $this->post() );

        $this->assertSame( array(), $this->queued );
    }
}
