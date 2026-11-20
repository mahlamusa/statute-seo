<?php
/**
 * Tests for ModuleRegistry.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionProperty;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Settings;

/**
 * Pins the module definitions now that AI features are gated by the Statute
 * Cloud connection alone and no module is sold as Pro.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Services\ModuleRegistry
 */
class ModuleRegistryTest extends TestCase {

    /**
     * In-memory statute_seo_settings option, or null when never saved.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null
     */
    private ?array $settings = null;

    /**
     * Set up Brain Monkey and the translation stub.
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
     * There is no Content AI module any more.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_content_ai_is_not_a_module(): void {
        $this->assertArrayNotHasKey( 'content-ai', ModuleRegistry::get_definitions() );
    }

    /**
     * No module carries a Pro flag or a Statute Cloud requirement.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_module_is_featured_or_requires_cloud(): void {
        foreach ( ModuleRegistry::get_definitions() as $slug => $definition ) {
            $this->assertArrayNotHasKey( 'is_featured', $definition, $slug );
            $this->assertArrayNotHasKey( 'requires_cloud', $definition, $slug );
        }
    }

    /**
     * Checking whether a module is on translates nothing, since it runs on
     * plugins_loaded, before translations may load.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_is_enabled_translates_nothing(): void {
        // Start without cached definitions, as a request does.
        ( new ReflectionProperty( ModuleRegistry::class, 'definitions_cache' ) )->setValue( null, null );
        $translated = 0;
        Functions\when( '__' )->alias(
            static function ( $text ) use ( &$translated ) {
                ++$translated;
                return $text;
            }
        );
        Functions\when( 'get_option' )->justReturn( array( 'modules' => array( 'enabled' => array( 'sitemap', 'woocommerce' ) ) ) );

        $this->assertTrue( ModuleRegistry::is_enabled( 'sitemap' ) );
        $this->assertFalse( ModuleRegistry::is_enabled( 'woocommerce' ), 'WooCommerce is not active.' );
        $this->assertFalse( ModuleRegistry::is_enabled( 'acf' ), 'ACF is not enabled.' );
        $this->assertFalse( ModuleRegistry::dependencies_met( 'unknown' ) );
        $this->assertSame( 0, $translated );
    }

    /**
     * Integration modules still list the plugins they need, and built-in
     * modules list none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_definitions_keep_the_requires_of_integrations(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        $definitions = ModuleRegistry::get_definitions();

        $requires = ( new ReflectionClassConstant( ModuleRegistry::class, 'REQUIRES' ) )->getValue();
        $this->assertSame( array_keys( $requires ), array_keys( $definitions ), 'Every module lists its requires, and only modules do.' );
        $this->assertSame( array( 'WooCommerce' => 'class:WooCommerce' ), $definitions['woocommerce']['requires'] );
        $this->assertArrayNotHasKey( 'requires', $definitions['sitemap'] );

        $all = ModuleRegistry::get_all();
        $this->assertSame( array( 'WooCommerce' ), $all['woocommerce']['missing_requires'] );
        $this->assertTrue( $all['woocommerce']['is_integration'] );
        $this->assertTrue( $all['sitemap']['dependencies_met'] );
        $this->assertFalse( $all['sitemap']['is_integration'] );
    }

    /**
     * Point get_option and update_option at an in-memory settings option.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|null $settings Stored settings, or null when the option was never saved.
     *
     * @return void
     */
    private function use_settings_store( ?array $settings ): void {
        $this->settings = $settings;
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'delete_transient' )->justReturn( true );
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
     * A site that never saved a module list starts with the core modules on, and Instant Indexing off until the owner opts in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fresh_install_enables_core_modules(): void {
        $this->use_settings_store( null );

        foreach ( array( 'sitemap', 'rich-snippet', 'redirections', '404-monitor', 'seo-analysis', 'link-counter' ) as $slug ) {
            $this->assertTrue( ModuleRegistry::is_enabled( $slug ), $slug );
        }
        foreach ( array( 'local-seo', 'image-seo', 'role-manager', 'instant-indexing' ) as $slug ) {
            $this->assertFalse( ModuleRegistry::is_enabled( $slug ), $slug );
        }
    }

    /**
     * The settings schema seeds the same core list, so saving any other
     * settings group on a fresh site keeps the core modules on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_settings_defaults_match_core_modules(): void {
        $defaults = Settings::get_defaults();

        $this->assertSame( ModuleRegistry::DEFAULT_ENABLED, $defaults['modules']['enabled'] );
        $this->assertSame( array(), $defaults['modules']['disabled'] );
    }

    /**
     * A saved module list is kept as it is, even when it is empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_module_list_is_kept(): void {
        $this->use_settings_store( array( 'modules' => array( 'enabled' => array() ) ) );

        $this->assertFalse( ModuleRegistry::is_enabled( 'sitemap' ) );
    }

    /**
     * An integration module is on while its partner plugin is active, even
     * when it is not in the enabled list, and off while the partner is not.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_integration_follows_partner_plugin(): void {
        $this->use_settings_store( array( 'modules' => array( 'enabled' => array( 'sitemap' ) ) ) );
        Functions\when( 'bbpress' )->justReturn( true );

        $this->assertTrue( ModuleRegistry::is_enabled( 'bbpress' ), 'bbPress is active.' );
        $this->assertFalse( ModuleRegistry::is_enabled( 'buddypress' ), 'BuddyPress is not active.' );

        $all = ModuleRegistry::get_all();
        $this->assertTrue( $all['bbpress']['user_enabled'] );
        $this->assertTrue( $all['bbpress']['enabled'] );
        $this->assertTrue( $all['buddypress']['user_enabled'] );
        $this->assertFalse( $all['buddypress']['enabled'] );
    }

    /**
     * The Licensio KB module is detected by the function Licensio KB 1.0.0
     * defines, and its settings link opens the Licensio KB section.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_licensio_kb_module_definition(): void {
        $this->use_settings_store( null );
        $definitions = ModuleRegistry::get_definitions();

        $this->assertSame( array( 'Licensio Knowledge Base' => 'function:licensio_kb' ), $definitions['licensio-kb']['requires'] );
        $this->assertTrue( $definitions['licensio-kb']['has_settings'] );
        $this->assertSame( 'admin.php?page=statute-seo-settings#licensio_kb', $definitions['licensio-kb']['settings_url'] );
        $this->assertTrue( ModuleRegistry::get_all()['licensio-kb']['is_integration'] );
    }

    /**
     * Switching an integration module off is remembered, so it stays off
     * while the partner plugin is active, and switching it on clears that.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_integration_opt_out_is_remembered(): void {
        $this->use_settings_store( null );
        Functions\when( 'bbpress' )->justReturn( true );

        $this->assertTrue( ModuleRegistry::toggle( 'bbpress', false ) );
        $this->assertSame( array( 'bbpress' ), $this->settings['modules']['disabled'] );
        $this->assertArrayNotHasKey( 'enabled', $this->settings['modules'], 'Turning one module off keeps the core module list at its default.' );
        $this->assertTrue( ModuleRegistry::is_enabled( 'sitemap' ), 'Turning one module off keeps the core modules on.' );
        $this->assertFalse( ModuleRegistry::is_enabled( 'bbpress' ) );
        $this->assertFalse( ModuleRegistry::get_all()['bbpress']['user_enabled'] );

        $this->assertTrue( ModuleRegistry::toggle( 'bbpress', true ) );
        $this->assertArrayNotHasKey( 'disabled', $this->settings['modules'], 'An empty switched-off list is the default, so it is not stored.' );
        $this->assertTrue( ModuleRegistry::is_enabled( 'bbpress' ) );
    }

    /**
     * Switching a core module off and on again updates the enabled list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_core_module_toggle(): void {
        $this->use_settings_store( null );

        $this->assertTrue( ModuleRegistry::toggle( 'sitemap', false ) );
        $this->assertFalse( ModuleRegistry::is_enabled( 'sitemap' ) );
        $this->assertNotContains( 'sitemap', $this->settings['modules']['enabled'] );

        $this->assertTrue( ModuleRegistry::toggle( 'sitemap', true ) );
        $this->assertTrue( ModuleRegistry::is_enabled( 'sitemap' ) );
        $this->assertArrayNotHasKey( 'disabled', $this->settings['modules'], 'An empty switched-off list is the default, so it is not stored.' );
        $this->assertFalse( ModuleRegistry::toggle( 'unknown', true ) );
    }
}
