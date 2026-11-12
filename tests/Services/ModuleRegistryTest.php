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
}
