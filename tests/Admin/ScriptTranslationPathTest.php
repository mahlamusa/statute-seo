<?php
/**
 * Tests for the script translation path filter.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\ScriptTranslationPath;

/**
 * ScriptTranslationPath test suite.
 *
 * @covers \StatuteSeo\Admin\ScriptTranslationPath
 */
class ScriptTranslationPathTest extends TestCase {

    /**
     * Plugin URL used by every test.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const URL = 'https://example.test/wp-content/plugins/statute-seo/';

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
     * The filter is registered with both arguments it reads.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_relative_path_filter(): void {
        $paths = new ScriptTranslationPath( self::URL );
        $paths->register_hooks();

        $this->assertSame( 10, has_filter( 'load_script_textdomain_relative_path', array( $paths, 'relative_path' ) ) );
    }

    /**
     * Entry scripts and shared chunks of the build all resolve to the one bundle.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_maps_every_built_script_to_the_bundle(): void {
        $paths = new ScriptTranslationPath( self::URL );

        $this->assertSame(
            ScriptTranslationPath::BUNDLE,
            $paths->relative_path( 'assets/dist/js/ai.min.js', self::URL . 'assets/dist/js/ai.min.js?ver=1' )
        );
        $this->assertSame(
            ScriptTranslationPath::BUNDLE,
            $paths->relative_path( 'assets/dist/js/statute-seo-drawer.min.js', self::URL . 'assets/dist/js/statute-seo-drawer.min.js' )
        );
    }

    /**
     * Scripts of other plugins, core and this plugin outside the build keep their path.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_other_scripts_alone(): void {
        $paths = new ScriptTranslationPath( self::URL );

        $this->assertSame(
            'build/index.js',
            $paths->relative_path( 'build/index.js', 'https://example.test/wp-content/plugins/other/build/index.js' )
        );
        $this->assertSame(
            'wp-includes/js/dist/i18n.min.js',
            $paths->relative_path( 'wp-includes/js/dist/i18n.min.js', 'https://example.test/wp-includes/js/dist/i18n.min.js' )
        );
        $this->assertSame(
            'assets/js/legacy.js',
            $paths->relative_path( 'assets/js/legacy.js', self::URL . 'assets/js/legacy.js' )
        );
        $this->assertFalse( $paths->relative_path( false, 'https://cdn.example.test/lib.js' ) );
    }
}
