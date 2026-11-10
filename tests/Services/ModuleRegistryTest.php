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
}
