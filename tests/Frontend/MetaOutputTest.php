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
use ReflectionMethod;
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

    /**
     * Stub a singular product or web story request for the meta description.
     *
     * @param bool   $is_product        Whether the queried post is a WooCommerce product.
     * @param bool   $is_web_story      Whether the queried post is a web story.
     * @param string $meta_description  Stored custom meta description, or empty.
     *
     * @return void
     */
    private function stub_singular_description( bool $is_product, bool $is_web_story, string $meta_description ): void {
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( null );
        Functions\when( 'get_the_excerpt' )->justReturn( 'Story excerpt' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) use ( $meta_description ) {
                return '_statute_seo_meta_description' === $key ? $meta_description : '';
            }
        );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                if ( 'product_desc_format' === $key ) {
                    return '%product_shortdesc%';
                }
                if ( 'description_format' === $key ) {
                    return '%excerpt%';
                }
                return $default_value;
            }
        );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( $is_web_story );
        $web_stories->shouldReceive( 'get_poster_url' )->andReturn( '' );

        $product = Mockery::mock();
        $product->shouldReceive( 'get_name' )->andReturn( 'Blue Mug' );
        $product->shouldReceive( 'get_sku' )->andReturn( '' );
        $product->shouldReceive( 'get_short_description' )->andReturn( 'Product short description' );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( $is_product );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );
        $woocommerce->shouldReceive( 'get_product' )->andReturn( $product );
        $woocommerce->shouldReceive( 'get_plain_price' )->andReturn( '' );
    }

    /**
     * Render the meta description tag for the stubbed request.
     *
     * @return string Printed meta description markup.
     */
    private function render_meta_description(): string {
        $method = new ReflectionMethod( MetaOutput::class, 'output_meta_description' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );

        return (string) ob_get_clean();
    }

    /**
     * A product with a custom meta description outputs it instead of the product template.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_product_custom_meta_description_wins_over_template(): void {
        $this->stub_singular_description( true, false, 'Custom product description' );

        $this->assertSame(
            '<meta name="description" content="Custom product description" />' . "\n",
            $this->render_meta_description()
        );
    }

    /**
     * A product without a custom meta description outputs the product template result.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_product_without_custom_meta_description_uses_template(): void {
        $this->stub_singular_description( true, false, '' );

        $this->assertSame(
            '<meta name="description" content="Product short description" />' . "\n",
            $this->render_meta_description()
        );
    }

    /**
     * A web story with a custom meta description outputs it instead of the web story template.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_web_story_custom_meta_description_wins_over_template(): void {
        $this->stub_singular_description( false, true, 'Custom story description' );

        $this->assertSame(
            '<meta name="description" content="Custom story description" />' . "\n",
            $this->render_meta_description()
        );
    }

    /**
     * A web story without a custom meta description outputs the web story template result.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_web_story_without_custom_meta_description_uses_template(): void {
        $this->stub_singular_description( false, true, '' );

        $this->assertSame(
            '<meta name="description" content="Story excerpt" />' . "\n",
            $this->render_meta_description()
        );
    }
    /**
     * Stub a single bbPress forum or topic request with the forum and topic title formats.
     *
     * @param bool $is_topic Whether the request is a topic rather than a forum.
     *
     * @return void
     */
    private function stub_bbpress_title( bool $is_topic ): void {
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_excerpt' )->justReturn( '' );
        Functions\when( 'is_bbpress' )->justReturn( true );
        Functions\when( 'bbp_is_single_forum' )->justReturn( ! $is_topic );
        Functions\when( 'bbp_is_single_topic' )->justReturn( $is_topic );
        Functions\when( 'bbp_is_single_user' )->justReturn( false );
        Functions\when( 'bbp_get_topic_title' )->justReturn( 'Cannot log in' );
        Functions\when( 'bbp_get_topic_forum_id' )->justReturn( 3 );
        Functions\when( 'bbp_get_forum_title' )->justReturn( 'Support' );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                if ( 'bbpress' === $group && 'forum_title' === $key ) {
                    return 'Forum: %forum_title% %sep% %sitename%';
                }
                if ( 'bbpress' === $group && 'topic_title' === $key ) {
                    return '%topic_title% in %forum_title%';
                }
                if ( 'title_separator' === $key ) {
                    return '-';
                }
                return $default_value;
            }
        );

        $modules = Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' );
        $modules->shouldReceive( 'is_enabled' )->with( 'bbpress' )->andReturn( true );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );
    }

    /**
     * A single forum uses the bbPress forum title format.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_single_forum_uses_forum_title_format(): void {
        $this->stub_bbpress_title( false );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Forum: Support - Nimbly Mail', $title );
    }

    /**
     * A single topic uses the bbPress topic title format.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_single_topic_uses_topic_title_format(): void {
        $this->stub_bbpress_title( true );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Cannot log in in Support', $title );
    }
}
