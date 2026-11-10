<?php
/**
 * Tests for AssetVersion.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\AssetVersion;

/**
 * Covers asset versioning by file modification time.
 *
 * @covers \StatuteSeo\Utils\AssetVersion
 */
class AssetVersionTest extends TestCase {

    /**
     * Define the plugin constants the helper reads.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }
    }

    /**
     * An existing file gets the plugin version plus its modification time.
     *
     * @return void
     */
    public function test_existing_file_includes_mtime(): void {
        $relative = 'statute-seo.php';
        $expected = STATUTE_SEO_VERSION . '.' . filemtime( STATUTE_SEO_DIR . '/' . $relative );

        $this->assertSame( $expected, AssetVersion::of( $relative ) );
        $this->assertSame( $expected, AssetVersion::of( '/' . $relative ) );
    }

    /**
     * A missing file falls back to the plugin version.
     *
     * @return void
     */
    public function test_missing_file_uses_plugin_version(): void {
        $this->assertSame( STATUTE_SEO_VERSION, AssetVersion::of( 'assets/dist/js/does-not-exist.min.js' ) );
    }
}
