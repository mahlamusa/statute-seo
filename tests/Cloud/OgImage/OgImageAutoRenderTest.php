<?php
/**
 * Tests for OgImageAutoRender.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OgImage\OgImageAutoRender;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Cloud\OgImage\OgImageService;
use WP_Post;

/**
 * Re-rendering the social image when a published post is saved.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageAutoRender
 * @since 1.0.0
 */
class OgImageAutoRenderTest extends TestCase {

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Whether the post is a revision.
     *
     * @var bool
     */
    private bool $revision = false;

    /**
     * Whether the post is an autosave.
     *
     * @var bool
     */
    private bool $autosave = false;

    /**
     * Whether the site is connected to Statute Cloud.
     *
     * @var bool
     */
    private bool $connected = true;

    /**
     * Scheduled single actions.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $scheduled = array();

    /**
     * Number of unschedule calls.
     *
     * @var int
     */
    private int $unscheduled = 0;

    /**
     * Set up Brain\Monkey, a generated Facebook image and the scheduler stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta        = array(
            5  => array( '_statute_seo_facebook_image_id' => '40' ),
            40 => array( OgImageMediaImporter::SOURCE_META => 'https://api.statuteseo.com/v1/og/a.png' ),
        );
        $this->revision    = false;
        $this->autosave    = false;
        $this->connected   = true;
        $this->scheduled   = array();
        $this->unscheduled = 0;

        $cache = new ReflectionProperty( CredentialStore::class, 'is_connected_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, null );

        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                if ( 'statute_seo_cloud_account' === $name && $this->connected ) {
                    return array( 'connected' => true );
                }
                return $fallback;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_is_post_revision' )->alias(
            function () {
                return $this->revision;
            }
        );
        Functions\when( 'wp_is_post_autosave' )->alias(
            function () {
                return $this->autosave;
            }
        );
        Functions\when( 'as_unschedule_all_actions' )->alias(
            function () {
                ++$this->unscheduled;
            }
        );
        Functions\when( 'as_schedule_single_action' )->alias(
            function ( ...$args ) {
                $this->scheduled[] = $args;
                return 1;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $cache = new ReflectionProperty( CredentialStore::class, 'is_connected_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, null );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A handler whose service says whether the image changed.
     *
     * @since 1.0.0
     *
     * @param bool $changed What the service answers; null when it must not be asked.
     *
     * @return OgImageAutoRender Handler.
     */
    private function handler( ?bool $changed ): OgImageAutoRender {
        $service = Mockery::mock( OgImageService::class );
        if ( null === $changed ) {
            $service->shouldNotReceive( 'changed' );
        } else {
            $service->shouldReceive( 'changed' )->once()->with( 5 )->andReturn( $changed );
        }

        return new class( $service ) extends OgImageAutoRender {

            /**
             * Service mock.
             *
             * @var OgImageService
             */
            private $mock;

            /**
             * Constructor.
             *
             * @param OgImageService $mock Service mock.
             */
            public function __construct( $mock ) {
                $this->mock = $mock;
            }

            /**
             * The service mock.
             *
             * @return OgImageService Service.
             */
            protected function service(): OgImageService {
                return $this->mock;
            }
        };
    }

    /**
     * A post with the given status.
     *
     * @since 1.0.0
     *
     * @param string $status Post status.
     *
     * @return WP_Post Post 5.
     */
    private function post( string $status = 'publish' ): WP_Post {
        return new WP_Post(
            (object) array(
                'ID'          => 5,
                'post_status' => $status,
            )
        );
    }

    /**
     * The hook is registered on wp_after_insert_post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_hook(): void {
        $handler = new OgImageAutoRender();

        $handler->register_hooks();

        $this->assertNotFalse( has_action( 'wp_after_insert_post', array( $handler, 'on_save' ) ) );
    }

    /**
     * A changed generated image is debounced ten seconds out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schedules_a_debounced_render_when_the_image_changed(): void {
        $before = time();

        $this->handler( true )->on_save( 5, $this->post() );

        $this->assertSame( 1, $this->unscheduled );
        $this->assertCount( 1, $this->scheduled );
        $call = $this->scheduled[0];
        $this->assertGreaterThanOrEqual( $before + 10, $call[0] );
        $this->assertLessThanOrEqual( time() + 10, $call[0] );
        $this->assertSame( 'statute_seo_og_image_render', $call[1] );
        $this->assertSame( array( 5, 0 ), $call[2] );
        $this->assertSame( 'statute-seo-ai', $call[3] );
    }

    /**
     * A post that is not published is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_draft(): void {
        $this->handler( null )->on_save( 5, $this->post( 'draft' ) );

        $this->assertSame( array(), $this->scheduled );
        $this->assertSame( 0, $this->unscheduled );
    }

    /**
     * An autosave is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_an_autosave(): void {
        $this->autosave = true;

        $this->handler( null )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A revision is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_revision(): void {
        $this->revision = true;

        $this->handler( null )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * An image the owner set is never replaced, so nothing is queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_manual_image(): void {
        $this->meta[40] = array();

        $this->handler( null )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A post without an image field gets no social image made for it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_post_without_an_image(): void {
        $this->meta[5] = array();

        $this->handler( null )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * Nothing is queued while the site is not connected.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_site_that_is_not_connected(): void {
        $this->connected = false;

        $this->handler( null )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A save that changed nothing the image draws sends nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_a_save_that_changed_nothing(): void {
        $this->handler( false )->on_save( 5, $this->post() );

        $this->assertSame( array(), $this->scheduled );
        $this->assertSame( 0, $this->unscheduled );
    }
}
