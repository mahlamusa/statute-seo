<?php
/**
 * Tests for LicensioKbAssets.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use StatuteSeo\Admin;
use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\ViteManifest;
use StatuteSeo\Integrations\LicensioKb\LicensioKbAssets;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;

/**
 * The KB app screens get the SEO drawer and the extension script only while
 * the integration is active.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\LicensioKbAssets
 */
class LicensioKbAssetsTest extends LicensioKbTestCase {

    /**
     * Built entry the test created, removed afterwards.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $created = '';

    /**
     * Admin assets double.
     *
     * @since 1.0.0
     *
     * @var Admin&MockInterface
     */
    private $admin;

    /**
     * Define the plugin constants and the Admin double.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 3 ) );
        }
        if ( ! defined( 'STATUTE_SEO_URL' ) ) {
            define( 'STATUTE_SEO_URL', 'https://example.test/wp-content/plugins/statute-seo/' );
        }
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        $this->admin = Mockery::mock( Admin::class );
    }

    /**
     * Remove the built entry the test created.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        if ( '' !== $this->created ) {
            unlink( $this->created ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
        }
        parent::tearDown();
    }

    /**
     * The loader under test, with a manifest that lists no stylesheets.
     *
     * @since 1.0.0
     *
     * @return LicensioKbAssets Loader.
     */
    private function assets(): LicensioKbAssets {
        $styles = new AdminStyles( new ViteManifest( STATUTE_SEO_DIR . '/tests/missing-manifest.json' ), STATUTE_SEO_DIR, STATUTE_SEO_URL );

        return new LicensioKbAssets( $this->admin, $styles );
    }

    /**
     * Make sure the built entry exists.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function built(): void {
        $file = STATUTE_SEO_DIR . '/assets/dist/js/licensio-kb.min.js';
        if ( file_exists( $file ) ) {
            return;
        }
        if ( ! is_dir( dirname( $file ) ) ) {
            mkdir( dirname( $file ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
        }
        file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        $this->created = $file;
    }

    /**
     * The KB enqueue action and the module type filter are hooked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_hooks(): void {
        $assets = $this->assets();
        Actions\expectAdded( 'licensio_kb_enqueue_app_extensions' )->once()->with( array( $assets, 'enqueue' ) );
        Filters\expectAdded( 'script_loader_tag' )->once()->with( array( $assets, 'module_type' ), 10, 2 );

        $assets->register_hooks();
    }

    /**
     * Without the KB extension API nothing loads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_nothing_loads_when_inactive(): void {
        $this->built();
        $this->track( array( LicensioKbIntegration::POST_TYPE ) );
        $this->admin->shouldNotReceive( 'enqueue_drawer_bundle' );
        Functions\expect( 'wp_enqueue_script' )->never();

        $this->assets()->enqueue();
    }

    /**
     * With KB articles untracked nothing loads.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_nothing_loads_when_articles_are_not_tracked(): void {
        $this->define_api();
        $this->built();
        $this->track( array( 'post', 'page' ) );
        $this->admin->shouldNotReceive( 'enqueue_drawer_bundle' );
        Functions\expect( 'wp_enqueue_script' )->never();

        $this->assets()->enqueue();
    }

    /**
     * When active, the drawer and the extension script load.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_loads_drawer_and_script_when_active(): void {
        $this->define_api();
        $this->built();
        $this->track( array( 'post', LicensioKbIntegration::POST_TYPE ) );
        $this->admin->shouldReceive( 'enqueue_drawer_bundle' )->once();
        Functions\expect( 'wp_enqueue_script' )
            ->once()
            ->with( LicensioKbAssets::HANDLE, STATUTE_SEO_URL . 'assets/dist/js/licensio-kb.min.js', array( 'wp-i18n' ), Mockery::type( 'string' ), true );
        Functions\expect( 'wp_set_script_translations' )->once()->with( LicensioKbAssets::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );

        $this->assets()->enqueue();
    }

    /**
     * Only the extension script tag gets type="module", once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_type(): void {
        $assets = $this->assets();
        $tag    = '<script src="x.js"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A tag the filter receives.
        $module = '<script type="module" src="x.js"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A tag the filter returns.

        $this->assertSame( $module, $assets->module_type( $tag, LicensioKbAssets::HANDLE ) );
        $this->assertSame( $module, $assets->module_type( $module, LicensioKbAssets::HANDLE ) );
        $this->assertSame( $tag, $assets->module_type( $tag, 'other' ) );
    }
}
