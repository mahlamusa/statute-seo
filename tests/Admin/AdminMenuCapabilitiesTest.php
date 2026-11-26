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
use StatuteSeo\Admin\DrawerAssets;
use StatuteSeo\RoleManager\AiActionsCapability;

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
     * @param string[] $user_caps  Capabilities the current user has.
     * @param bool     $modules_on Whether every module is on.
     *
     * @return array<string, string|int|null> Capability keyed by page slug, top-level menu under "menu" and its position under "menu_position".
     */
    private function register_menu( array $user_caps, bool $modules_on = true ): array {
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }

        $modules = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $modules->shouldReceive( 'is_enabled' )->andReturn( $modules_on );

        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( $user_caps ) {
                return in_array( $cap, $user_caps, true );
            }
        );

        $caps = array();
        Functions\when( 'add_menu_page' )->alias(
            static function ( $page_title, $menu_title, $capability, $slug = '', $callback = '', $icon = '', $position = null ) use ( &$caps ) {
                $caps['menu']          = $capability;
                $caps['menu_position'] = $position;
            }
        );
        Functions\when( 'add_submenu_page' )->alias(
            static function ( $parent_slug, $page_title, $menu_title, $capability, $slug ) use ( &$caps ) {
                $caps[ $slug ] = $capability;
            }
        );

        ( new Admin( Mockery::mock( DrawerAssets::class ) ) )->register_menu();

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
     * The top-level menu passes no position, so WordPress places it below the core menu items.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_top_level_menu_has_no_position(): void {
        $caps = $this->register_menu( array( 'manage_options' ) );

        $this->assertNull( $caps['menu_position'] );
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

    /**
     * The AI page needs the settings capability from users who have it.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_page_uses_the_settings_capability(): void {
        $caps = $this->register_menu( array( 'statute_seo_settings', 'statute_seo_optimizer' ) );

        $this->assertSame( 'statute_seo_settings', $caps['statute-seo-ai'] );
    }

    /**
     * Editors and authors who write with Content AI open the AI page for their history.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_page_opens_for_content_ai_writers(): void {
        $caps = $this->register_menu( array( 'statute_seo_dashboard', 'statute_seo_optimizer' ) );

        $this->assertSame( AiActionsCapability::NAME, $caps['statute-seo-ai'] );
    }

    /**
     * Without the Content AI writer module, users who may run the AI actions still open the AI page for its AI tools.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_page_opens_for_ai_tools_when_the_writer_module_is_off(): void {
        $caps = $this->register_menu( array( 'statute_seo_dashboard', 'statute_seo_optimizer' ), false );

        $this->assertSame( AiActionsCapability::NAME, $caps['statute-seo-ai'] );
    }
}
