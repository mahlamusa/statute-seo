<?php
/**
 * Tests for the setup wizard page title.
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
use StatuteSeo\Admin\DrawerAssets;

/**
 * The setup wizard is a hidden admin page, so WordPress finds no title for
 * it on its own; the plugin sets one when the page loads.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin
 */
class OnboardingTitleTest extends TestCase {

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
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        unset( $GLOBALS['title'] );
        parent::tearDown();
    }

    /**
     * Registering the menu hooks the title onto the load of the hidden page.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_menu_hooks_the_onboarding_title(): void {
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }

        $modules = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $modules->shouldReceive( 'is_enabled' )->andReturn( true );

        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'add_menu_page' )->justReturn( 'toplevel_page_statute-seo' );
        Functions\when( 'add_submenu_page' )->alias(
            static function ( $parent_slug, $page_title, $menu_title, $capability, $slug ) {
                return '' === $parent_slug ? 'admin_page_' . $slug : 'statute-seo_page_' . $slug;
            }
        );

        $admin = new Admin( Mockery::mock( DrawerAssets::class ) );
        $admin->register_menu();

        $this->assertNotFalse( has_action( 'load-admin_page_statute-seo-onboarding', array( $admin, 'set_onboarding_title' ) ) );
    }

    /**
     * Loading the page sets the admin title WordPress prints in the header.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sets_the_admin_title(): void {
        ( new Admin( Mockery::mock( DrawerAssets::class ) ) )->set_onboarding_title();

        $this->assertSame( 'Statute SEO Setup', $GLOBALS['title'] );
    }
}
