<?php
/**
 * Tests for the capabilities the admin menu pages require.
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

/**
 * The Role Manager assigns the Dashboard and Site Auditor capabilities, so the
 * pages must open for roles with those capabilities, and always for users with
 * manage_options, as the REST endpoints allow.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin
 */
class AdminMenuCapabilitiesTest extends TestCase {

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
        parent::tearDown();
    }

    /**
     * Register the menu and return the capability of each page keyed by slug.
     *
     * @since 1.0.0
     *
     * @param string[] $user_caps Capabilities the current user has.
     *
     * @return array<string, string> Capability keyed by page slug, top-level menu under "menu".
     */
    private function register_menu( array $user_caps ): array {
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }

        $modules = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $modules->shouldReceive( 'is_enabled' )->andReturn( true );

        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( $user_caps ) {
                return in_array( $cap, $user_caps, true );
            }
        );

        $caps = array();
        Functions\when( 'add_menu_page' )->alias(
            static function ( $page_title, $menu_title, $capability ) use ( &$caps ) {
                $caps['menu'] = $capability;
            }
        );
        Functions\when( 'add_submenu_page' )->alias(
            static function ( $parent_slug, $page_title, $menu_title, $capability, $slug ) use ( &$caps ) {
                $caps[ $slug ] = $capability;
            }
        );

        ( new Admin() )->register_menu();

        return $caps;
    }

    /**
     * For users without manage_options the Dashboard and Site Auditor pages require their Role Manager capabilities.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dashboard_and_site_auditor_use_role_manager_capabilities(): void {
        $caps = $this->register_menu( array( 'statute_seo_dashboard', 'statute_seo_site_auditor' ) );

        $this->assertSame( 'statute_seo_dashboard', $caps['menu'] );
        $this->assertSame( 'statute_seo_dashboard', $caps['statute-seo'] );
        $this->assertSame( 'statute_seo_site_auditor', $caps['statute-seo-site-auditor'] );
        $this->assertSame( 'manage_options', $caps['statute-seo-settings'] );
    }

    /**
     * Users with manage_options open both pages even when their role lost the mapped capabilities.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_manage_options_always_opens_dashboard_and_site_auditor(): void {
        $caps = $this->register_menu( array( 'manage_options' ) );

        $this->assertSame( 'manage_options', $caps['menu'] );
        $this->assertSame( 'manage_options', $caps['statute-seo'] );
        $this->assertSame( 'manage_options', $caps['statute-seo-site-auditor'] );
    }
}
