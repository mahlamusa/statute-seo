<?php
/**
 * Tests for the plugin text domain loader.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\TextDomain;

/**
 * TextDomain test suite.
 *
 * @covers \StatuteSeo\TextDomain
 */
class TextDomainTest extends TestCase {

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
    }

    /**
     * Tear down Brain\Monkey.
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
     * The loader runs on init, before callbacks at the default priority translate strings.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_loads_on_init_before_default_priority(): void {
        $text_domain = new TextDomain( 'statute-seo/languages' );
        $text_domain->register_hooks();

        $this->assertSame( 0, has_action( 'init', array( $text_domain, 'load' ) ) );
    }

    /**
     * The plugin domain is loaded from the plugin languages directory.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_loads_the_domain_from_the_plugin_languages_directory(): void {
        Functions\expect( 'load_plugin_textdomain' )
            ->once()
            ->with( 'statute-seo', false, 'statute-seo/languages' )
            ->andReturn( true );

        ( new TextDomain( 'statute-seo/languages' ) )->load();

        $this->addToAssertionCount( 1 );
    }
}
