<?php
/**
 * Tests for AdminStyles.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\AdminStyles;
use StatuteSeo\Admin\ViteManifest;

/**
 * Covers enqueueing an entry's stylesheets from the Vite build manifest.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\AdminStyles
 */
class AdminStylesTest extends TestCase {

    /**
     * Temporary plugin directory holding the fixture build.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $dir;

    /**
     * Calls made to wp_enqueue_style, as argument lists.
     *
     * @since 1.0.0
     *
     * @var array<int, array<int, mixed>>
     */
    private $enqueued = array();

    /**
     * Write a fixture build and stub the WordPress functions the enqueuer uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }

        $this->dir = sys_get_temp_dir() . '/statute-seo-styles-' . uniqid();
        mkdir( $this->dir . '/assets/dist/css', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- WordPress is not loaded in unit tests.
        foreach ( array( 'page.min.css', 'Dialog.min.css', 'reset.min.css', 'evil.css' ) as $file ) {
            touch( $this->dir . '/assets/dist/css/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Test fixture.
        }
        touch( $this->dir . '/assets/evil.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Test fixture.

        $manifest = array(
            'src/page.js' => array(
                'file'    => 'js/page.min.js',
                'isEntry' => true,
                'css'     => array( 'css/page.min.css' ),
                'imports' => array( '_Dialog.js', '_reset.js', '_bad.js' ),
            ),
            '_Dialog.js'  => array(
                'file' => 'js/Dialog-1.min.js',
                'css'  => array( 'css/Dialog.min.css', 'css/Missing.min.css' ),
            ),
            '_reset.js'   => array(
                'file' => 'js/reset-1.min.js',
                'css'  => array( 'css/reset.min.css' ),
            ),
            '_bad.js'     => array(
                'file' => 'js/bad-1.min.js',
                'css'  => array( '../evil.css', 'css/../../evil.css', '/etc/evil.css', 'css/sub/evil.css', 'css/evil.js' ),
            ),
        );
        file_put_contents( $this->dir . '/assets/dist/manifest.json', (string) json_encode( $manifest ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture.

        $this->enqueued = array();
        Functions\when( 'sanitize_key' )->alias(
            static function ( $key ) {
                return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
            }
        );
        Functions\when( 'wp_enqueue_style' )->alias(
            function ( ...$args ) {
                $this->enqueued[] = $args;
            }
        );
    }

    /**
     * Remove the fixture build and tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        foreach ( glob( $this->dir . '/assets/dist/css/*' ) as $file ) {
            unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded in unit tests.
        }
        unlink( $this->dir . '/assets/dist/manifest.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded in unit tests.
        unlink( $this->dir . '/assets/evil.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded in unit tests.
        rmdir( $this->dir . '/assets/dist/css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WordPress is not loaded in unit tests.
        rmdir( $this->dir . '/assets/dist' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WordPress is not loaded in unit tests.
        rmdir( $this->dir . '/assets' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WordPress is not loaded in unit tests.
        rmdir( $this->dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WordPress is not loaded in unit tests.

        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Build an enqueuer over the fixture build.
     *
     * @since 1.0.0
     *
     * @param string $manifest Manifest file name inside the fixture build directory.
     *
     * @return AdminStyles
     */
    private function styles( string $manifest = 'manifest.json' ): AdminStyles {
        return new AdminStyles(
            new ViteManifest( $this->dir . '/assets/dist/' . $manifest ),
            $this->dir,
            'https://example.test/plugin/'
        );
    }

    /**
     * Existing files load in manifest order with name-based handles; missing and unsafe paths are skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_enqueues_existing_safe_files_in_order(): void {
        $handles = $this->styles()->enqueue_entry( 'js/page.min.js', array( 'statute-seo-design-system' ), array() );

        $this->assertSame( array( 'statute-seo-css-dialog', 'statute-seo-css-reset', 'statute-seo-css-page' ), $handles );
        $this->assertSame( 'statute-seo-css-dialog', $this->enqueued[0][0] );
        $this->assertSame( 'https://example.test/plugin/assets/dist/css/Dialog.min.css', $this->enqueued[0][1] );
        $this->assertSame( array( 'statute-seo-design-system' ), $this->enqueued[0][2] );
        $this->assertCount( 3, $this->enqueued );
    }

    /**
     * Excluded stylesheets are not enqueued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_excluded_files(): void {
        $handles = $this->styles()->enqueue_entry( 'js/page.min.js', array(), array( 'css/reset.min.css' ) );

        $this->assertSame( array( 'statute-seo-css-dialog', 'statute-seo-css-page' ), $handles );
    }

    /**
     * A missing manifest or an unknown entry enqueues nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_manifest_or_entry_enqueues_nothing(): void {
        $this->assertSame( array(), $this->styles( 'missing.json' )->enqueue_entry( 'js/page.min.js', array(), array() ) );
        $this->assertSame( array(), $this->styles()->enqueue_entry( 'js/unknown.min.js', array(), array() ) );
        $this->assertSame( array(), $this->enqueued );
    }
}
