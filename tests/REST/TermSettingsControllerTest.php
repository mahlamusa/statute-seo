<?php
/**
 * Tests for TermSettingsController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Sitemap\SitemapCache;
use StatuteSeo\REST\TermSettingsController;
use WP_REST_Request;

/**
 * Covers how the drawer's robots directives are read and saved for a term.
 *
 * @covers \StatuteSeo\REST\TermSettingsController
 */
class TermSettingsControllerTest extends TestCase {

    /**
     * Stored meta keyed by meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Number of sitemap cache lookups, one per invalidation.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $sitemap_flushes = 0;

    /**
     * Set up Brain\Monkey, meta stubs and a wpdb double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta            = array();
        $this->sitemap_flushes = 0;

        Functions\when( 'get_term_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
        Functions\when( 'update_term_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );

        $wpdb          = Mockery::mock();
        $wpdb->options = 'wp_options';
        $wpdb->shouldReceive( 'esc_like' )->andReturnUsing( 'strval' );
        $wpdb->shouldReceive( 'prepare' )->andReturnUsing(
            static function ( $sql ) {
                return $sql;
            }
        );
        $wpdb->shouldReceive( 'get_col' )->andReturnUsing(
            function () {
                ++$this->sitemap_flushes;
                return array();
            }
        );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        Functions\when( 'get_term' )->justReturn( (object) array( 'name' => 'News' ) );
        Functions\when( 'is_wp_error' )->justReturn( false );
        Functions\when( 'get_term_link' )->justReturn( 'https://example.test/news/' );

        $flag = new ReflectionProperty( SitemapCache::class, 'invalidated' );
        $flag->setAccessible( true );
        $flag->setValue( null, false );
    }

    /**
     * Tear down Brain\Monkey and the wpdb double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] );
        Mockery::close();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Build a save request for term 5.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Drawer fields.
     *
     * @return WP_REST_Request The request.
     */
    private function save_request( array $fields ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $request->set_param( 'fields', $fields );
        return $request;
    }

    /**
     * Saving the drawer's robots list stores it as the robots meta and clears the sitemap cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_stores_robots_list_and_clears_sitemap_cache(): void {
        $response = ( new TermSettingsController() )->save_settings(
            $this->save_request( array( '_statute_seo_robots' => array( 'noarchive', 'noindex', '' ) ) )
        );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( array( 'noarchive', 'noindex' ), $this->meta['_statute_seo_robots'] );
        $this->assertSame( 1, $this->sitemap_flushes );
    }

    /**
     * Unticking every directive stores an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_with_empty_robots_list_clears_directives(): void {
        $this->meta['_statute_seo_robots'] = array( 'noindex' );

        ( new TermSettingsController() )->save_settings( $this->save_request( array( '_statute_seo_robots' => array() ) ) );

        $this->assertSame( array(), $this->meta['_statute_seo_robots'] );
    }

    /**
     * Saving other fields leaves the sitemap cache alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_without_robots_keeps_sitemap_cache(): void {
        ( new TermSettingsController() )->save_settings( $this->save_request( array( '_statute_seo_title' => 'Hello' ) ) );

        $this->assertArrayNotHasKey( '_statute_seo_robots', $this->meta );
        $this->assertSame( 0, $this->sitemap_flushes );
    }

    /**
     * The drawer reads the stored robots list, and an empty list when none is stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_get_returns_robots_list(): void {
        $request = new WP_REST_Request();
        $request->set_param( 'id', 5 );
        $controller = new TermSettingsController();

        $this->assertSame( array(), $controller->get_settings( $request )->get_data()['fields']['_statute_seo_robots'] );

        $this->meta['_statute_seo_robots'] = array( 'nofollow' );
        $this->assertSame( array( 'nofollow' ), $controller->get_settings( $request )->get_data()['fields']['_statute_seo_robots'] );
    }
}
