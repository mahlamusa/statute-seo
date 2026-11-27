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
use StatuteSeo\Admin\DrawerAssets;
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
     * Drawer loader double.
     *
     * @since 1.0.0
     *
     * @var DrawerAssets&MockInterface
     */
    private $drawer;

    /**
     * Define the plugin constants and the drawer double.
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
        $this->drawer = Mockery::mock( DrawerAssets::class );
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
     * The loader under test.
     *
     * @since 1.0.0
     *
     * @return LicensioKbAssets Loader.
     */
    private function assets(): LicensioKbAssets {
        return new LicensioKbAssets( $this->drawer );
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
     * The KB enqueue action is hooked, and no filter turns the extension
     * script into a module: KB runs extension scripts as classic scripts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_hooks(): void {
        $assets = $this->assets();
        Actions\expectAdded( 'licensio_kb_enqueue_app_extensions' )->once()->with( array( $assets, 'enqueue' ) );
        Filters\expectAdded( 'script_loader_tag' )->never();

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
        $this->drawer->shouldNotReceive( 'enqueue' );
        Functions\expect( 'wp_enqueue_script' )->never();

        $this->assets()->enqueue( 'articles' );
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
        $this->drawer->shouldNotReceive( 'enqueue' );
        Functions\expect( 'wp_enqueue_script' )->never();

        $this->assets()->enqueue( 'articles' );
    }

    /**
     * When active, the drawer and the extension script load, the script after
     * the KB extension registry.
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
        $this->drawer->shouldReceive( 'enqueue' )->once();
        Functions\expect( 'wp_enqueue_script' )
            ->once()
            ->with( LicensioKbAssets::HANDLE, STATUTE_SEO_URL . 'assets/dist/js/licensio-kb.min.js', array( 'licensio-kb-extensions', 'wp-i18n' ), Mockery::type( 'string' ), true );
        Functions\expect( 'wp_set_script_translations' )->once()->with( LicensioKbAssets::HANDLE, 'statute-seo', STATUTE_SEO_DIR . '/languages' );
        Functions\expect( 'wp_localize_script' )->never();

        $this->assets()->enqueue( 'tags' );
    }

    /**
     * The Articles app also gets the bulk progress banner data: the REST
     * root, a nonce, whether the user has a bulk run recorded and whether
     * suggestions wait for their review.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_articles_app_gets_bulk_banner_data(): void {
        $this->define_api();
        $this->built();
        $this->track( array( 'post', LicensioKbIntegration::POST_TYPE ) );
        $this->drawer->shouldReceive( 'enqueue' )->once();
        Functions\when( 'wp_enqueue_script' )->justReturn( true );
        Functions\when( 'wp_set_script_translations' )->justReturn( true );
        Functions\when( 'rest_url' )->alias(
            static function ( $path ) {
                return 'https://example.test/wp-json/' . $path;
            }
        );
        Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-1' );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\expect( 'get_transient' )->once()->with( 'statute_seo_bulk_3' )->andReturn( array( 'b-1' => array() ) );
        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\expect( 'wp_localize_script' )
            ->once()
            ->with(
                LicensioKbAssets::HANDLE,
                LicensioKbAssets::BULK_OBJECT,
                array(
                    'restUrl'       => 'https://example.test/wp-json/statute-seo/v1/',
                    'nonce'         => 'nonce-1',
                    'bulkActive'    => true,
                    'reviewWaiting' => false,
                )
            );
        Functions\expect( 'wp_localize_script' )->once()->with( LicensioKbAssets::HANDLE, LicensioKbAssets::LABELS_OBJECT, Mockery::any() );
        Functions\when( 'get_post_type_object' )->justReturn( null );

        $this->assets()->enqueue( 'articles' );
    }

    /**
     * The Articles app gets the article post type's labels, which its bulk
     * action notices name the articles by.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_articles_app_gets_the_article_labels(): void {
        $this->define_api();
        $this->built();
        $this->track( array( 'post', LicensioKbIntegration::POST_TYPE ) );
        $this->drawer->shouldReceive( 'enqueue' )->once();
        Functions\when( 'wp_enqueue_script' )->justReturn( true );
        Functions\when( 'wp_set_script_translations' )->justReturn( true );
        Functions\when( 'rest_url' )->returnArg();
        Functions\when( 'wp_create_nonce' )->justReturn( 'nonce-1' );
        Functions\when( 'get_current_user_id' )->justReturn( 3 );
        Functions\when( 'get_transient' )->justReturn( array() );
        Functions\when( 'current_user_can' )->justReturn( false );
        Functions\expect( 'get_post_type_object' )->with( LicensioKbIntegration::POST_TYPE )->andReturn(
            (object) array(
                'labels' => (object) array(
                    'singular_name' => 'Article',
                    'name'          => 'Articles',
                ),
            )
        );
        Functions\expect( 'wp_localize_script' )->once()->with( LicensioKbAssets::HANDLE, LicensioKbAssets::BULK_OBJECT, Mockery::any() );
        Functions\expect( 'wp_localize_script' )
            ->once()
            ->with(
                LicensioKbAssets::HANDLE,
                LicensioKbAssets::LABELS_OBJECT,
                array(
                    'singular' => 'Article',
                    'plural'   => 'Articles',
                )
            );

        $this->assets()->enqueue( 'articles' );
    }
}
