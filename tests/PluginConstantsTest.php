<?php
/**
 * Tests for the constants the main plugin file defines.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The Statute Cloud base URL constants can be set in wp-config.php, so the
 * main plugin file only defines them when they are not defined yet. The file
 * boots the whole plugin, so the test reads it instead of including it.
 *
 * @since 1.0.0
 *
 * @coversNothing
 */
class PluginConstantsTest extends TestCase {

    /**
     * Each base URL constant is guarded with defined().
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_base_url_constants_are_defined_only_when_missing(): void {
        $source = (string) file_get_contents( dirname( __DIR__ ) . '/statute-seo.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file in a test.

        foreach ( array( 'STATUTE_SEO_API_BASE_URL', 'STATUTE_SEO_OAUTH_BASE_URL', 'STATUTE_SEO_HUB_BASE_URL' ) as $constant ) {
            $this->assertSame( 1, preg_match_all( "/define\\( '{$constant}'/", $source ), $constant . ' is defined once.' );
            $this->assertMatchesRegularExpression(
                "/defined\\( '{$constant}' \\) \\|\\| define\\( '{$constant}'/",
                $source,
                $constant . ' is guarded with defined().'
            );
        }
    }
}
