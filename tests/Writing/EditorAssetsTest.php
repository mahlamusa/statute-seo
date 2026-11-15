<?php
/**
 * Tests for the Content AI editor scripts loader.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Writing\EditorAssets;

/**
 * Covers where the inline commands load and the TinyMCE button.
 *
 * @covers \StatuteSeo\Writing\EditorAssets
 */
class EditorAssetsTest extends WritingTestCase {

    /**
     * Built files this test created, removed afterwards.
     *
     * @var string[]
     */
    private array $created = array();

    /**
     * Define the plugin constants and stub the enqueue functions.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
            define( 'STATUTE_SEO_DIR', dirname( __DIR__, 2 ) );
        }
        if ( ! defined( 'STATUTE_SEO_URL' ) ) {
            define( 'STATUTE_SEO_URL', 'https://example.test/wp-content/plugins/statute-seo/' );
        }
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        $GLOBALS['pagenow'] = 'post.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen under test.
        Functions\when( 'wp_set_script_translations' )->justReturn( true );
        Functions\when( 'wp_script_is' )->justReturn( true );
        Functions\when( 'wp_enqueue_style' )->justReturn( null );
        Functions\when( 'wp_localize_script' )->justReturn( true );
        Functions\when( 'get_post' )->justReturn( null );
        Functions\when( 'add_query_arg' )->alias(
            static function ( $key, $value, $url ) {
                return $url . '?' . $key . '=' . $value;
            }
        );
    }

    /**
     * Remove the built files the test created.
     *
     * @return void
     */
    protected function tearDown(): void {
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        foreach ( $this->created as $file ) {
            unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
        }
        unset( $GLOBALS['pagenow'] );
        parent::tearDown();
    }

    /**
     * Make sure a built entry exists.
     *
     * @param string $entry Entry relative to the build directory.
     *
     * @return void
     */
    private function built( string $entry ): void {
        $file = STATUTE_SEO_DIR . '/assets/dist/' . $entry;
        if ( file_exists( $file ) ) {
            return;
        }
        if ( ! is_dir( dirname( $file ) ) ) {
            mkdir( dirname( $file ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Test fixture.
        }
        file_put_contents( $file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
        $this->created[] = $file;
    }

    /**
     * Every hook is registered.
     *
     * @return void
     */
    public function test_registers_hooks(): void {
        Actions\expectAdded( 'enqueue_block_editor_assets' )->once()->with( Mockery::any(), 20 );
        Actions\expectAdded( 'admin_enqueue_scripts' )->once()->with( Mockery::any(), 20 );
        Actions\expectAdded( 'elementor/editor/after_enqueue_scripts' )->once()->with( Mockery::any(), 20 );
        Filters\expectAdded( 'mce_external_plugins' )->once();
        Filters\expectAdded( 'mce_buttons' )->once();
        Filters\expectAdded( 'tiny_mce_before_init' )->once();
        Filters\expectAdded( 'script_loader_tag' )->once();

        ( new EditorAssets() )->register_hooks();
    }

    /**
     * The block editor commands load on a post screen for a user who may write, after the drawer.
     *
     * @return void
     */
    public function test_block_editor_script_loads_for_a_writer(): void {
        $this->built( 'js/writing-block-editor.min.js' );
        $this->caps = array( 'statute_seo_optimizer' );
        Functions\expect( 'wp_enqueue_script' )->once()->with(
            EditorAssets::BLOCK_HANDLE,
            STATUTE_SEO_URL . 'assets/dist/js/writing-block-editor.min.js',
            Mockery::on(
                static function ( $deps ): bool {
                    return 'statute-seo-drawer' === $deps[0] && in_array( 'wp-rich-text', $deps, true ) && in_array( 'wp-hooks', $deps, true );
                }
            ),
            Mockery::any(),
            true
        );

        ( new EditorAssets() )->enqueue_block_editor();
    }

    /**
     * Nothing loads for a user who may not write, or outside the post screens (site and widgets editors).
     *
     * @return void
     */
    public function test_block_editor_script_is_gated(): void {
        $this->built( 'js/writing-block-editor.min.js' );
        Functions\expect( 'wp_enqueue_script' )->never();

        ( new EditorAssets() )->enqueue_block_editor();

        $this->caps         = array( 'manage_options' );
        $GLOBALS['pagenow'] = 'site-editor.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The screen under test.
        ( new EditorAssets() )->enqueue_block_editor();
    }

    /**
     * Nothing loads when the SEO drawer is not loading, since the scripts depend on it.
     *
     * @return void
     */
    public function test_nothing_loads_without_the_drawer(): void {
        $this->built( 'js/writing-block-editor.min.js' );
        $this->caps = array( 'manage_options' );
        Functions\when( 'wp_script_is' )->justReturn( false );
        Functions\expect( 'wp_enqueue_script' )->never();

        ( new EditorAssets() )->enqueue_block_editor();
    }

    /**
     * The classic editor gets the script, the TinyMCE plugin, its button and its translated label.
     *
     * @return void
     */
    public function test_classic_editor_gets_the_tinymce_button(): void {
        $this->built( 'js/writing-classic.min.js' );
        $this->caps = array( 'manage_options' );
        Functions\when( 'get_current_screen' )->justReturn( new FakeScreen( false ) );
        Functions\expect( 'wp_enqueue_script' )->once()->with( EditorAssets::CLASSIC_HANDLE, Mockery::any(), array( 'statute-seo-drawer', 'wp-i18n' ), Mockery::any(), true );

        $assets = new EditorAssets();
        $assets->enqueue_classic( 'post.php' );

        $plugins = $assets->tinymce_plugins( array( 'other' => 'x.js' ) );
        $this->assertStringStartsWith( STATUTE_SEO_URL . 'assets/dist/js/writing-tinymce.min.js?ver=', $plugins['statute_content_ai'] );
        $this->assertSame( 'x.js', $plugins['other'] );
        $this->assertSame( array( 'bold', 'statute_content_ai' ), $assets->tinymce_buttons( array( 'bold' ) ) );
        $this->assertSame( 'Content AI', $assets->tinymce_settings( array() )['statute_content_ai_label'] );
    }

    /**
     * On the block editor screen, and on any other screen, TinyMCE is left alone.
     *
     * @return void
     */
    public function test_tinymce_is_untouched_without_the_classic_script(): void {
        $this->built( 'js/writing-classic.min.js' );
        $this->caps = array( 'manage_options' );
        Functions\when( 'get_current_screen' )->justReturn( new FakeScreen( true ) );
        Functions\expect( 'wp_enqueue_script' )->never();

        $assets = new EditorAssets();
        $assets->enqueue_classic( 'post.php' );
        $assets->enqueue_classic( 'edit.php' );

        $this->assertSame( array(), $assets->tinymce_plugins( array() ) );
        $this->assertSame( array( 'bold' ), $assets->tinymce_buttons( array( 'bold' ) ) );
        $this->assertSame( array(), $assets->tinymce_settings( array() ) );
    }

    /**
     * The Elementor editor gets its script after the drawer, for a user who may write.
     *
     * @return void
     */
    public function test_elementor_script_loads_for_a_writer(): void {
        $this->built( 'js/writing-elementor.min.js' );
        $this->caps = array( 'statute_seo_optimizer' );
        Functions\expect( 'wp_enqueue_script' )->once()->with(
            EditorAssets::ELEMENTOR_HANDLE,
            STATUTE_SEO_URL . 'assets/dist/js/writing-elementor.min.js',
            array( 'statute-seo-drawer', 'wp-i18n' ),
            Mockery::any(),
            true
        );

        ( new EditorAssets() )->enqueue_elementor();
    }

    /**
     * The Elementor script does not load for a user who may not write.
     *
     * @return void
     */
    public function test_elementor_script_is_gated(): void {
        $this->built( 'js/writing-elementor.min.js' );
        Functions\expect( 'wp_enqueue_script' )->never();

        ( new EditorAssets() )->enqueue_elementor();
    }

    /**
     * Each editor script gets the post language, which Translate starts with.
     *
     * @return void
     */
    public function test_scripts_get_the_post_language(): void {
        $this->built( 'js/writing-elementor.min.js' );
        $this->caps = array( 'manage_options' );
        Functions\when( 'wp_enqueue_script' )->justReturn( null );
        Functions\when( 'get_locale' )->justReturn( 'fr_FR' );
        $localized = array();
        Functions\when( 'wp_localize_script' )->alias(
            static function ( ...$args ) use ( &$localized ) {
                $localized[] = $args;
                return true;
            }
        );

        ( new EditorAssets() )->enqueue_elementor();

        $this->assertSame( array( array( EditorAssets::ELEMENTOR_HANDLE, 'statuteSeoContentAi', array( 'postLanguage' => 'fr' ) ) ), $localized );
    }

    /**
     * The editor scripts load as ES modules; other tags are unchanged.
     *
     * @return void
     */
    public function test_module_type(): void {
        $assets = new EditorAssets();
        $tag    = '<script src="a.js"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A tag the filter receives.

        $module = str_replace( '<script ', '<script type="module" ', $tag );

        $this->assertSame( $module, $assets->module_type( $tag, EditorAssets::BLOCK_HANDLE ) );
        $this->assertSame( $module, $assets->module_type( $tag, EditorAssets::CLASSIC_HANDLE ) );
        $this->assertSame( $module, $assets->module_type( $tag, EditorAssets::ELEMENTOR_HANDLE ) );
        $this->assertSame( $tag, $assets->module_type( $tag, 'other' ) );
    }
}
