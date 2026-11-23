<?php
/**
 * Tests for translation plugin detection.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Multilingual;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Multilingual\ProviderRegistry;

/**
 * Checks that MultilingualPress is left to print its own hreflang.
 *
 * MultilingualPress prints its own hreflang links, so Statute SEO does not
 * detect it and adds no hreflang links or sitemap alternates on its sites.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Multilingual\ProviderRegistry
 */
class ProviderRegistryTest extends TestCase {

    /**
     * Set up Brain Monkey and clear the memoised provider.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        ProviderRegistry::reset();
    }

    /**
     * Tear down Brain Monkey and clear the memoised provider.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ProviderRegistry::reset();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * MultilingualPress is not in the detection order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_default_priority_leaves_out_multilingualpress(): void {
        $this->assertNotContains( 'multilingualpress', ProviderRegistry::DEFAULT_PRIORITY );
    }

    /**
     * A multisite running only MultilingualPress has no active provider, so Statute SEO prints no hreflang.
     *
     * Runs in its own process so that translation plugin functions other tests
     * define cannot make another provider look active.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_multilingualpress_site_has_no_active_provider(): void {
        Functions\when( 'is_multisite' )->justReturn( true );
        Functions\when( 'mlp_get_available_languages' )->justReturn( array( 'en_US', 'de_DE' ) );

        $this->assertNull( ProviderRegistry::get_active() );
    }
}
