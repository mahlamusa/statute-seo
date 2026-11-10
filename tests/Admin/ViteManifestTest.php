<?php
/**
 * Tests for ViteManifest.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\ViteManifest;

/**
 * Covers resolving an entry's stylesheets from the Vite build manifest.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\ViteManifest
 */
class ViteManifestTest extends TestCase {

    /**
     * Temporary manifest files written by a test.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private $files = array();

    /**
     * Remove the temporary manifest files.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        foreach ( $this->files as $file ) {
            if ( file_exists( $file ) ) {
                unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded in unit tests.
            }
        }
        parent::tearDown();
    }

    /**
     * Write a manifest to a temporary file.
     *
     * @since 1.0.0
     *
     * @param string $contents Raw manifest contents.
     *
     * @return string Absolute path to the file.
     */
    private function write_manifest( string $contents ): string {
        $path = tempnam( sys_get_temp_dir(), 'vite-manifest' );
        file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        $this->files[] = $path;

        return $path;
    }

    /**
     * A manifest with nested and shared imports, including an import cycle.
     *
     * @since 1.0.0
     *
     * @return string Absolute path to the manifest file.
     */
    private function fixture(): string {
        $manifest = array(
            'src/page.js'     => array(
                'file'    => 'js/page.min.js',
                'isEntry' => true,
                'css'     => array( 'css/page.min.css' ),
                'imports' => array( '_Dialog.js', '_Tag.js', '_reset.js' ),
            ),
            'src/drawer.js'   => array(
                'file'    => 'js/drawer.min.js',
                'isEntry' => true,
                'css'     => array( 'css/main.min.css' ),
                'imports' => array( '_Tag.js', '_Dialog.js' ),
            ),
            'src/plain.js'    => array(
                'file'    => 'js/plain.min.js',
                'isEntry' => true,
                'imports' => array( '_util.js' ),
            ),
            'src/bare.js'     => array(
                'file'    => 'js/bare.min.js',
                'isEntry' => true,
            ),
            '_Dialog.js'      => array(
                'file'    => 'js/Dialog-1.min.js',
                'css'     => array( 'css/Dialog.min.css' ),
                'imports' => array( '_Tag.js', '_reset.js', '_util.js' ),
            ),
            '_Tag.js'         => array(
                'file'    => 'js/Tag-1.min.js',
                'css'     => array( 'css/Tag.min.css' ),
                'imports' => array( '_util.js' ),
            ),
            '_reset.js'       => array(
                'file' => 'js/reset-1.min.js',
                'css'  => array( 'css/reset.min.css' ),
            ),
            '_util.js'        => array(
                'file'    => 'js/util-1.min.js',
                'imports' => array( '_Tag.js' ),
            ),
            'src/notentry.js' => array(
                'file' => 'js/notentry.min.js',
                'css'  => array( 'css/notentry.min.css' ),
            ),
        );

        return $this->write_manifest( (string) json_encode( $manifest ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.
    }

    /**
     * Imported chunk CSS comes first, nested imports before their importers, entry CSS last, each once.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_walks_imports_recursively_in_dependency_order(): void {
        $reader = new ViteManifest( $this->fixture() );

        $this->assertSame(
            array( 'css/Tag.min.css', 'css/reset.min.css', 'css/Dialog.min.css', 'css/page.min.css' ),
            $reader->entry_css( 'js/page.min.js' )
        );
        $this->assertSame(
            array( 'css/Tag.min.css', 'css/reset.min.css', 'css/Dialog.min.css', 'css/main.min.css' ),
            $reader->entry_css( 'js/drawer.min.js' )
        );
    }

    /**
     * An entry without its own CSS gets its chunks' CSS, and one with none at all gets an empty list.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_entry_without_own_css(): void {
        $reader = new ViteManifest( $this->fixture() );

        $this->assertSame( array( 'css/Tag.min.css' ), $reader->entry_css( 'js/plain.min.js' ) );
        $this->assertSame( array(), $reader->entry_css( 'js/bare.min.js' ) );
    }

    /**
     * A file the manifest does not list as an entry resolves to no stylesheets.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unknown_or_non_entry_file_returns_empty(): void {
        $reader = new ViteManifest( $this->fixture() );

        $this->assertSame( array(), $reader->entry_css( 'js/missing.min.js' ) );
        $this->assertSame( array(), $reader->entry_css( 'js/notentry.min.js' ) );
    }

    /**
     * A missing manifest resolves every entry to no stylesheets.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_manifest_returns_empty(): void {
        $reader = new ViteManifest( sys_get_temp_dir() . '/statute-seo-no-such-manifest.json' );

        $this->assertSame( array(), $reader->entry_css( 'js/page.min.js' ) );
    }

    /**
     * An invalid manifest resolves every entry to no stylesheets.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_invalid_manifest_returns_empty(): void {
        $reader = new ViteManifest( $this->write_manifest( 'not json' ) );

        $this->assertSame( array(), $reader->entry_css( 'js/page.min.js' ) );
    }

    /**
     * Non-string imports and stylesheet values are ignored instead of raising warnings.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_non_string_values(): void {
        $manifest = array(
            'src/page.js' => array(
                'file'    => 'js/page.min.js',
                'isEntry' => true,
                'css'     => array( array( 'nested' ), 'css/page.min.css', 7 ),
                'imports' => array( array( '_Tag.js' ), null ),
            ),
        );
        $reader   = new ViteManifest( $this->write_manifest( (string) json_encode( $manifest ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.

        $this->assertSame( array( 'css/page.min.css' ), $reader->entry_css( 'js/page.min.js' ) );
    }

    /**
     * The manifest is read once per instance.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reads_manifest_once(): void {
        $path   = $this->fixture();
        $reader = new ViteManifest( $path );
        $reader->entry_css( 'js/page.min.js' );
        unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded in unit tests.

        $this->assertSame(
            array( 'css/Tag.min.css', 'css/reset.min.css', 'css/Dialog.min.css', 'css/main.min.css' ),
            $reader->entry_css( 'js/drawer.min.js' )
        );
    }

    /**
     * The real build gives the drawer and the AI page the CSS of the chunks they share.
     *
     * Chunk names change as components move between chunks, so this checks
     * for a shared stylesheet rather than a named one.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_built_manifest_includes_shared_chunk_css(): void {
        $path = dirname( __DIR__, 2 ) . '/assets/dist/manifest.json';
        if ( ! is_readable( $path ) ) {
            $this->markTestSkipped( 'No Vite build present.' );
        }

        $reader = new ViteManifest( $path );
        $drawer = $reader->entry_css( 'js/statute-seo-drawer.min.js' );
        $ai     = $reader->entry_css( 'js/ai.min.js' );

        $this->assertContains( 'css/main.min.css', $drawer );
        $this->assertContains( 'css/ai.min.css', $ai );
        $this->assertNotEmpty( array_intersect( $drawer, $ai ) );
    }
}
