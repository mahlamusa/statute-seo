<?php
/**
 * Tests for the Content AI controls in the Elementor editor.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Writing\ElementorIntegration;
use StatuteSeo\Writing\WritingModule;

/**
 * Covers the feature detection, the widget and page settings controls and their styles.
 *
 * The tests with Elementor present run in their own process, so the stand-in
 * Elementor class and version do not leak into other tests.
 *
 * @covers \StatuteSeo\Writing\ElementorIntegration
 */
class ElementorIntegrationTest extends WritingTestCase {

    /**
     * Inline styles added, by handle.
     *
     * @var array<string, string>
     */
    private array $styles = array();

    /**
     * Stub the style functions.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
            define( 'STATUTE_SEO_VERSION', '1.0.0' );
        }
        $this->styles = array();
        Functions\when( 'wp_register_style' )->justReturn( true );
        Functions\when( 'wp_enqueue_style' )->justReturn( null );
        Functions\when( 'wp_add_inline_style' )->alias(
            function ( $handle, $css ) {
                $this->styles[ $handle ] = $css;
                return true;
            }
        );
    }

    /**
     * Count the Mockery expectations as assertions.
     *
     * @return void
     */
    protected function tearDown(): void {
        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
        parent::tearDown();
    }

    /**
     * Load the stand-in Elementor.
     *
     * @return void
     */
    private function with_elementor(): void {
        require_once __DIR__ . '/FakeElementor.php';
    }

    /**
     * The hooks are Elementor's own: the widget sections, the page settings and the editor styles.
     *
     * @return void
     */
    public function test_registers_elementor_hooks(): void {
        Actions\expectAdded( 'elementor/element/text-editor/section_editor/before_section_end' )->once();
        Actions\expectAdded( 'elementor/element/heading/section_title/before_section_end' )->once();
        Actions\expectAdded( 'elementor/documents/register_controls' )->once();
        Actions\expectAdded( 'elementor/editor/after_enqueue_styles' )->once();

        ( new ElementorIntegration() )->register_hooks();
    }

    /**
     * The writing module adds the Elementor controls only when it is on.
     *
     * @return void
     */
    public function test_module_registers_the_integration_only_when_on(): void {
        Actions\expectAdded( 'elementor/documents/register_controls' )->once();
        ( new WritingModule( Mockery::mock( ApiClient::class ) ) )->register_hooks();
    }

    /**
     * Switched off, the writing module adds no Elementor controls.
     *
     * @return void
     */
    public function test_module_off_adds_no_elementor_controls(): void {
        $this->options['statute_seo_settings'] = array( 'modules' => array( 'enabled' => array( 'sitemap' ) ) );
        Actions\expectAdded( 'elementor/documents/register_controls' )->never();
        ( new WritingModule( Mockery::mock( ApiClient::class ) ) )->register_hooks();
    }

    /**
     * Without Elementor nothing is added and nothing fails.
     *
     * @return void
     */
    public function test_nothing_without_elementor(): void {
        $this->caps  = array( 'manage_options' );
        $integration = new ElementorIntegration();
        $widget      = new FakeControlsStack();
        $document    = new FakeControlsStack( 5 );

        $this->assertFalse( $integration->is_available() );
        $integration->add_widget_control( $widget );
        $integration->add_document_controls( $document );
        $integration->editor_styles();

        $this->assertSame( array(), $widget->calls );
        $this->assertSame( array(), $document->calls );
        $this->assertSame( array(), $this->styles );
    }

    /**
     * A widget gets the Content AI button control with its channel event.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_widget_gets_the_content_ai_control(): void {
        $this->with_elementor();
        $this->caps  = array( 'statute_seo_optimizer' );
        $integration = new ElementorIntegration();
        $widget      = new FakeControlsStack();

        $this->assertTrue( $integration->is_available() );
        $integration->add_widget_control( $widget );
        $integration->add_widget_control( 'not an element' );

        $this->assertCount( 1, $widget->calls );
        list( $method, $name, $args ) = $widget->calls[0];
        $this->assertSame( 'add_control', $method );
        $this->assertSame( ElementorIntegration::WIDGET_CONTROL, $name );
        $this->assertSame( 'button', $args['type'] );
        $this->assertSame( 'statuteSeo:contentAi', $args['event'] );
    }

    /**
     * A user who may not write gets no controls, even with Elementor.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_no_controls_for_a_user_who_may_not_write(): void {
        $this->with_elementor();
        $integration = new ElementorIntegration();
        $widget      = new FakeControlsStack();

        $integration->add_widget_control( $widget );
        $integration->editor_styles();

        $this->assertFalse( $integration->is_available() );
        $this->assertSame( array(), $widget->calls );
        $this->assertSame( array(), $this->styles );
    }

    /**
     * A page of a public post type gets the Statute SEO section with its two buttons; Elementor templates do not.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_document_gets_the_statute_seo_section(): void {
        $this->with_elementor();
        $this->caps = array( 'manage_options' );
        Functions\when( 'get_post_type' )->alias(
            static function ( $id ) {
                return 5 === $id ? 'page' : 'elementor_library';
            }
        );
        Functions\when( 'is_post_type_viewable' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'page', 'elementor_library' ), true );
            }
        );
        $integration = new ElementorIntegration();
        $page        = new FakeControlsStack( 5 );
        $template    = new FakeControlsStack( 9 );

        $integration->add_document_controls( $page );
        $integration->add_document_controls( $template );

        $this->assertSame( array(), $template->calls );
        $this->assertSame(
            array(
                array( 'start_controls_section', ElementorIntegration::DOCUMENT_SECTION ),
                array( 'add_control', ElementorIntegration::DRAWER_CONTROL ),
                array( 'add_control', ElementorIntegration::WRITE_CONTROL ),
                array( 'end_controls_section', '' ),
            ),
            array_map(
                static function ( array $call ): array {
                    return array( $call[0], $call[1] );
                },
                $page->calls
            )
        );
        $this->assertSame( 'settings', $page->calls[0][2]['tab'] );
        $this->assertSame( 'statuteSeo:openDrawer', $page->calls[1][2]['event'] );
        $this->assertSame( 'statuteSeo:writeWithAi', $page->calls[2][2]['event'] );
    }

    /**
     * An Elementor landing page gets the Statute SEO section, like a page.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_landing_page_gets_the_statute_seo_section(): void {
        $this->with_elementor();
        $this->caps = array( 'manage_options' );
        Functions\when( 'get_post_type' )->justReturn( 'e-landing-page' );
        Functions\when( 'is_post_type_viewable' )->justReturn( true );
        $landing_page = new FakeControlsStack( 7 );

        ( new ElementorIntegration() )->add_document_controls( $landing_page );

        $this->assertCount( 4, $landing_page->calls );
        $this->assertSame( array( 'start_controls_section', ElementorIntegration::DOCUMENT_SECTION ), array_slice( $landing_page->calls[0], 0, 2 ) );
    }

    /**
     * Elementor older than 3.20 gets no controls.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_elementor_older_than_the_minimum_gets_no_controls(): void {
        define( 'ELEMENTOR_VERSION', '3.19.9' );
        $this->with_elementor();
        $this->caps  = array( 'manage_options' );
        $integration = new ElementorIntegration();
        $widget      = new FakeControlsStack();

        $integration->add_widget_control( $widget );

        $this->assertSame( '3.20.0', ElementorIntegration::MIN_VERSION );
        $this->assertFalse( $integration->is_available() );
        $this->assertSame( array(), $widget->calls );
    }

    /**
     * Elementor 3.20 itself gets the controls.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_elementor_at_the_minimum_gets_the_controls(): void {
        define( 'ELEMENTOR_VERSION', '3.20.0' );
        $this->with_elementor();
        $this->caps = array( 'manage_options' );

        $this->assertTrue( ( new ElementorIntegration() )->is_available() );
    }

    /**
     * The controls are hidden until the script is ready, and the panels go above Elementor's bars.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_editor_styles_hide_the_controls_until_ready(): void {
        $this->with_elementor();
        $this->caps = array( 'manage_options' );

        ( new ElementorIntegration() )->editor_styles();

        $css = $this->styles['statute-seo-elementor-controls'];
        $this->assertStringContainsString( 'body:not(.statute-seo-elementor-ready) .elementor-control-statute_seo_content_ai', $css );
        $this->assertStringContainsString( 'body:not(.statute-seo-elementor-ready) .elementor-control-statute_seo_section', $css );
        $this->assertStringContainsString( '{display:none!important}', $css );
        $this->assertStringContainsString( '#statute-seo-drawer-root .drawer-root', $css );
    }
}
