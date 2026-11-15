<?php
/**
 * Tests for the module toggle route.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ModulesController;
use StatuteSeo\Services\ModuleRegistry;
use WP_REST_Request;

/**
 * Checks that Instant Indexing is opt-in and that switching it on creates the IndexNow key.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ModulesController
 */
class ModulesControllerTest extends TestCase {

    /**
     * In-memory statute_seo_settings option, or null when never saved.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null
     */
    private ?array $settings = null;

    /**
     * Set up Brain Monkey and an in-memory settings option.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->settings = null;
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'flush_rewrite_rules' )->justReturn( null );
        Functions\when( 'wp_generate_uuid4' )->justReturn( '11111111-2222-4333-8444-555555555555' );
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                if ( 'statute_seo_settings' === $key ) {
                    return null === $this->settings ? $fallback : $this->settings;
                }
                return $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                if ( 'statute_seo_settings' === $key ) {
                    $this->settings = $value;
                }
                return true;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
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
     * Send a toggle request.
     *
     * @since 1.0.0
     *
     * @param string $slug    Module slug.
     * @param bool   $enabled Whether to switch the module on.
     *
     * @return int Response status.
     */
    private function toggle( string $slug, bool $enabled ): int {
        $request = new WP_REST_Request();
        $request->set_param( 'module', $slug );
        $request->set_param( 'enabled', $enabled );

        return ( new ModulesController() )->toggle_module( $request )->get_status();
    }

    /**
     * A fresh install has Instant Indexing off and no IndexNow key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_instant_indexing_is_off_on_a_fresh_install(): void {
        $this->assertNotContains( 'instant-indexing', ModuleRegistry::DEFAULT_ENABLED );
        $this->assertFalse( ModuleRegistry::is_enabled( 'instant-indexing' ) );
        $this->assertNull( $this->settings );
    }

    /**
     * Switching Instant Indexing on turns the module on and creates the IndexNow key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switching_instant_indexing_on_creates_the_key(): void {
        $this->assertSame( 200, $this->toggle( 'instant-indexing', true ) );

        $this->assertTrue( ModuleRegistry::is_enabled( 'instant-indexing' ) );
        $this->assertSame( '11111111-2222-4333-8444-555555555555', $this->settings['instant_indexing']['api_key'] );
    }

    /**
     * Switching Instant Indexing on keeps a key the site already has.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switching_instant_indexing_on_keeps_an_existing_key(): void {
        $this->settings = array( 'instant_indexing' => array( 'api_key' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee' ) );

        $this->toggle( 'instant-indexing', true );

        $this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $this->settings['instant_indexing']['api_key'] );
    }

    /**
     * Switching another module on, or Instant Indexing off, creates no key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_toggles_create_no_key(): void {
        $this->toggle( 'sitemap', true );
        $this->toggle( 'instant-indexing', false );

        $this->assertArrayNotHasKey( 'instant_indexing', $this->settings );
        $this->assertFalse( ModuleRegistry::is_enabled( 'instant-indexing' ) );
    }
}
