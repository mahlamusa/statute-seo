<?php
/**
 * Tests for the document title parts hooks.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\BbPress;
use StatuteSeo\Frontend\MetaOutput;

/**
 * The plugin's own title parts filter is gone: it only ran when no SEO title
 * was set, which is almost never. The bbPress titles hook the WordPress
 * document title parts filter directly, which runs in the same cases.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\BbPress
 * @covers \StatuteSeo\Frontend\MetaOutput
 */
class TitlePartsTest extends TestCase {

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
     * The bbPress integration filters the WordPress document title parts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bbpress_hooks_document_title_parts(): void {
        ( new BbPress() )->register_hooks();

        $this->assertNotFalse( has_filter( 'document_title_parts', BbPress::class . '->filter_title_parts()' ) );
        $this->assertFalse( has_filter( 'statute_seo_title_parts' ) );
    }

    /**
     * Building the title parts no longer applies a plugin filter of its own.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_title_parts_apply_no_plugin_filter(): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return 'rewrite_title' === $key ? false : $default_value;
            }
        );
        Filters\expectApplied( 'statute_seo_title_parts' )->never();

        $parts = ( new MetaOutput() )->filter_document_title_parts( array( 'title' => 'Hello' ) );

        $this->assertSame( 'Hello', $parts['title'] );
    }
}
