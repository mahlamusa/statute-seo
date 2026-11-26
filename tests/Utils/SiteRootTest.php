<?php
/**
 * Tests for SiteRoot.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Frontend\RobotsTxtEditor;
use StatuteSeo\Utils\SiteRoot;

/**
 * The site root is the folder the home URL serves, which is not ABSPATH when
 * WordPress is installed in a subdirectory. The test ABSPATH is the plugin
 * folder, so a subdirectory install puts WordPress in a folder of that name.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Utils\SiteRoot
 * @covers \StatuteSeo\Frontend\RobotsTxtEditor::physical_file_exists
 * @covers \StatuteSeo\Frontend\LlmsTxtOutput::is_available
 */
class SiteRootTest extends TestCase {

    /**
     * Temporary site root made by a test, removed afterwards.
     *
     * @var string
     */
    private string $tmp = '';

    /**
     * Set up Brain\Monkey and the URL helpers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'set_url_scheme' )->alias(
            static function ( $url ) {
                return (string) preg_replace( '#^https?://#', 'http://', $url );
            }
        );
        Functions\when( 'wp_normalize_path' )->alias(
            static function ( $path ) {
                return str_replace( '\\', '/', $path );
            }
        );
    }

    /**
     * Remove the temporary site root and tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        if ( '' !== $this->tmp ) {
            array_map( 'unlink', (array) glob( $this->tmp . '*.txt' ) );
            rmdir( $this->tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture.
        }
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Stub the two site addresses and the answer of get_home_path().
     *
     * @since 1.0.0
     *
     * @param string $home      Home URL.
     * @param string $siteurl   WordPress address.
     * @param string $home_path What get_home_path() returns.
     *
     * @return void
     */
    private function site( string $home, string $siteurl, string $home_path ): void {
        Functions\when( 'get_option' )->alias(
            static function ( $name, $fallback = false ) use ( $home, $siteurl ) {
                if ( 'home' === $name ) {
                    return $home;
                }
                if ( 'siteurl' === $name ) {
                    return $siteurl;
                }
                return $fallback;
            }
        );
        Functions\when( 'get_home_path' )->justReturn( $home_path );
    }

    /**
     * Name of the folder the test ABSPATH points at.
     *
     * @since 1.0.0
     *
     * @return string Folder name.
     */
    private function wp_folder(): string {
        return basename( ABSPATH );
    }

    /**
     * Parent folder of the test ABSPATH, with a trailing slash.
     *
     * @since 1.0.0
     *
     * @return string Parent folder path.
     */
    private function parent_folder(): string {
        return str_replace( '\\', '/', dirname( ABSPATH ) ) . '/';
    }

    /**
     * WordPress at the site root: the root is ABSPATH.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_root_install_uses_abspath(): void {
        $this->site( 'https://example.test', 'https://example.test', ABSPATH );

        $this->assertSame( ABSPATH, SiteRoot::path() );
    }

    /**
     * In wp-admin of a subdirectory install core finds the root, and that answer is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_subdirectory_install_keeps_core_answer_in_admin(): void {
        $this->site( 'https://example.test', 'https://example.test/' . $this->wp_folder(), $this->parent_folder() );

        $this->assertSame( $this->parent_folder(), SiteRoot::path() );
    }

    /**
     * On a front-end or REST request of a subdirectory install core returns the filesystem root; the root is ABSPATH without the WordPress folder.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_subdirectory_install_corrects_core_answer_outside_admin(): void {
        $this->site( 'http://example.test/', 'https://example.test/' . $this->wp_folder() . '/', '/' );

        $this->assertSame( $this->parent_folder(), SiteRoot::path() );
    }

    /**
     * A layout where ABSPATH does not end in the WordPress folder keeps the answer of core.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unknown_layout_keeps_core_answer(): void {
        $this->site( 'https://example.test', 'https://example.test/not-the-folder', '/srv/site/' );

        $this->assertSame( '/srv/site/', SiteRoot::path() );
    }

    /**
     * A robots.txt or llms.txt file at the site root of a subdirectory install is found, though ABSPATH has none.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_files_at_site_root_are_found(): void {
        $this->tmp = str_replace( '\\', '/', sys_get_temp_dir() ) . '/statute-seo-site-root-' . uniqid() . '/';
        mkdir( $this->tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
        // ABSPATH does not end in the folder, so the root is what core returns: the temporary folder.
        $this->site( 'https://example.test', 'https://example.test/wordpress', $this->tmp );
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturn( false );

        $this->assertFalse( RobotsTxtEditor::physical_file_exists() );
        $this->assertFalse( LlmsTxtOutput::is_available() );

        file_put_contents( $this->tmp . 'robots.txt', "User-agent: *\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        file_put_contents( $this->tmp . 'llms.txt', "# Site\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

        $this->assertTrue( RobotsTxtEditor::physical_file_exists() );
        $this->assertTrue( LlmsTxtOutput::is_available() );
    }
}
