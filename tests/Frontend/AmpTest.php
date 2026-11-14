<?php
/**
 * Tests for the AMP integration hooks.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\Amp;

/**
 * The AMP module switch decides whether the AMP Reader classic templates get
 * the Statute SEO head output, and when they do, the canonical AMP adds to
 * those templates is removed so the page carries one canonical.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\Amp
 */
class AmpTest extends TestCase {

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
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Stub the AMP module switch.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether the AMP module is on.
     *
     * @return void
     */
    private function stub_module( bool $enabled ): void {
        $modules = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $modules->shouldReceive( 'is_enabled' )->with( 'amp' )->andReturn( $enabled );
    }

    /**
     * With the module on the Reader templates get the head output and lose AMP's canonical.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_on_hooks_reader_templates(): void {
        $this->stub_module( true );

        $amp = new Amp();
        $amp->register_hooks();

        $this->assertNotFalse( has_action( 'wp_head', array( $amp, 'trigger_head_output' ) ) );
        $this->assertSame( 10, has_action( 'amp_post_template_head', array( $amp, 'trigger_head_output' ) ) );
        $this->assertSame( 0, has_action( 'amp_post_template_head', array( $amp, 'remove_reader_canonical' ) ) );
    }

    /**
     * With the module off the Reader templates are left to the AMP plugin.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_off_leaves_reader_templates_alone(): void {
        $this->stub_module( false );

        $amp = new Amp();
        $amp->register_hooks();

        $this->assertNotFalse( has_action( 'wp_head', array( $amp, 'trigger_head_output' ) ) );
        $this->assertNotFalse( has_action( 'web_stories_story_head', array( $amp, 'trigger_head_output' ) ) );
        $this->assertFalse( has_action( 'amp_post_template_head', array( $amp, 'trigger_head_output' ) ) );
        $this->assertFalse( has_action( 'amp_post_template_head', array( $amp, 'remove_reader_canonical' ) ) );
    }

    /**
     * The AMP Reader canonical callback is removed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_reader_canonical_is_removed(): void {
        add_action( 'amp_post_template_head', 'amp_post_template_add_canonical' );

        ( new Amp() )->remove_reader_canonical();

        $this->assertFalse( has_action( 'amp_post_template_head', 'amp_post_template_add_canonical' ) );
    }
}
