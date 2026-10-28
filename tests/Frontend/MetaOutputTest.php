<?php
/**
 * Tests for MetaOutput.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\MetaOutput;

/**
 * MetaOutput test suite.
 *
 * @covers \StatuteSeo\Frontend\MetaOutput
 */
class MetaOutputTest extends TestCase {

    /**
     * Set up Brain\Monkey and the WordPress conditionals a front-page request sees.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_front_page' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'get_queried_object_id' )->justReturn( 0 );
        Functions\when( 'get_the_title' )->justReturn( '' );
        Functions\when( 'get_bloginfo' )->alias(
            function ( $show ) {
                return 'description' === $show ? 'Just another site' : 'Nimbly Mail';
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Stub the settings and integration helpers around a homepage title template.
     *
     * @param string $homepage_title Homepage title template to resolve.
     *
     * @return void
     */
    private function stub_homepage_title( string $homepage_title ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $homepage_title ) {
                if ( 'homepage_title' === $key ) {
                    return $homepage_title;
                }
                if ( 'title_separator' === $key ) {
                    return '-';
                }
                return $default_value;
            }
        );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );
    }

    /**
     * The homepage title resolves the %sitename% and %sitedesc% tokens.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_homepage_title_resolves_sitename_and_sitedesc(): void {
        $this->stub_homepage_title( '%sitename% %sep% %sitedesc%' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Nimbly Mail - Just another site', $title );
    }

    /**
     * The homepage title resolves the %site_name% and %tagline% aliases.
     *
     * The settings UI advertises %tagline% and imports from other SEO plugins
     * can leave %site_name% in a template, so both must resolve rather than
     * being printed literally in the document title.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_homepage_title_resolves_site_name_and_tagline_aliases(): void {
        $this->stub_homepage_title( '%site_name% - %tagline%' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Nimbly Mail - Just another site', $title );
    }
}
