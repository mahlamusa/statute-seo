<?php
/**
 * Tests for loading the universal SEO drawer.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin;
use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\DrawerAssets;
use StatuteSeo\Admin\ViteManifest;

/**
 * The core admin screens gate the drawer and DrawerAssets loads it once.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin
 * @covers \StatuteSeo\Admin\DrawerAssets
 */
class DrawerAssetsTest extends TestCase {

    /**
     * Built drawer entry the test created, removed afterwards.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $created = '';

    /**
     * Set up Brain\Monkey and the plugin constants.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }
        if ( ! defined( 'STATUTE_SEO_URL' ) ) {
            define( 'STATUTE_SEO_URL', 'https://example.test/wp-content/plugins/statute-seo/' );
        }
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'wp_unslash' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey, Mockery, the globals and the fixture.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        if ( '' !== $this->created ) {
            unlink( $this->created ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
        }
        unset( $GLOBALS['pagenow'], $_GET['page'] );
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Run Admin::enqueue_drawer() on a screen and report whether it loaded the drawer.
     *
     * @since 1.0.0
     *
     * @param string $pagenow Admin file of the screen.
     * @param string $page    Value of the page query argument, empty for none.
     *
     * @return bool Whether the drawer was loaded.
     */
    private function drawer_loads_on( string $pagenow, string $page = '' ): bool {
        $GLOBALS['pagenow'] = $pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test fixture.
        if ( '' !== $page ) {
            $_GET['page'] = $page;
        }

        $loaded = false;
        $drawer = Mockery::mock( DrawerAssets::class );
        $drawer->shouldReceive( 'enqueue' )->andReturnUsing(
            static function () use ( &$loaded ) {
                $loaded = true;
            }
        );

        ( new Admin( $drawer ) )->enqueue_drawer();

        return $loaded;
    }

    /**
     * The core list, edit and profile screens and the Dashboard load the drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_core_screens_load_the_drawer(): void {
        foreach ( array( 'post.php', 'post-new.php', 'edit.php', 'edit-tags.php', 'term.php', 'users.php', 'user-edit.php', 'profile.php' ) as $screen ) {
            $this->assertTrue( $this->drawer_loads_on( $screen ), $screen );
        }

        $this->assertTrue( $this->drawer_loads_on( 'admin.php', 'statute-seo' ) );
    }

    /**
     * Other screens and the other Statute SEO app pages do not load the drawer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_screens_do_not_load_the_drawer(): void {
        $this->assertFalse( $this->drawer_loads_on( 'index.php' ) );
        $this->assertFalse( $this->drawer_loads_on( 'admin.php', 'licensio-kb-articles' ) );
        $this->assertFalse( $this->drawer_loads_on( 'admin.php', 'statute-seo-settings' ) );
    }

    /**
     * A drawer already enqueued on the screen is not enqueued again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_enqueues_once(): void {
        $file = STATUTE_SEO_DIR . '/assets/dist/js/statute-seo-drawer.min.js';
        if ( ! file_exists( $file ) ) {
            if ( ! is_dir( dirname( $file ) ) ) {
                mkdir( dirname( $file ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
            }
            file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
            $this->created = $file;
        }

        Functions\expect( 'wp_script_is' )->once()->with( 'statute-seo-drawer', 'enqueued' )->andReturn( true );
        Functions\expect( 'wp_enqueue_script' )->never();
        Functions\expect( 'wp_localize_script' )->never();

        $styles = new AdminStyles( new ViteManifest( STATUTE_SEO_DIR . '/tests/missing-manifest.json' ), STATUTE_SEO_DIR, STATUTE_SEO_URL );
        ( new DrawerAssets( $styles ) )->enqueue();

        $this->addToAssertionCount( 1 );
    }
}
