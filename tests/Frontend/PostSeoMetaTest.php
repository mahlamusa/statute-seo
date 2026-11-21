<?php
/**
 * Tests that the SEO audit scores the title and description the page prints.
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
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Frontend\MetaOutput;
use StatuteSeo\Frontend\PostSeoMeta;
use WP_Post;

/**
 * MetaOutput prints, and AuditContext scores, the title and description
 * PostSeoMeta resolves, including the special formats that win over the post
 * type template: the WooCommerce product format and the static front page.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\PostSeoMeta
 * @covers \StatuteSeo\Frontend\MetaOutput
 * @covers \StatuteSeo\Audit\AuditContext
 */
class PostSeoMetaTest extends TestCase {

    /**
     * ID of the post under test.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const POST_ID = 13;

    /**
     * Post under test.
     *
     * @since 1.0.0
     *
     * @var WP_Post
     */
    private WP_Post $post;

    /**
     * Options by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Post meta by key, for the post under test.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Stub WordPress for a singular request of the post under test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta    = array();
        $this->options = array(
            'blogname'             => 'KB site',
            'blogdescription'      => 'Docs and guides',
            'statute_seo_settings' => array(
                'titles' => array(
                    'title_separator'     => '-',
                    'post_title_template' => '%title% %sep% %sitename%',
                ),
            ),
        );

        $this->post               = new WP_Post();
        $this->post->ID           = self::POST_ID;
        $this->post->post_type    = 'page';
        $this->post->post_status  = 'publish';
        $this->post->post_title   = 'Welcome';
        $this->post->post_name    = 'welcome';
        $this->post->post_excerpt = '';
        $this->post->post_content = '<p>Body text of the page.</p>';

        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
        Functions\when( 'get_the_title' )->alias(
            function () {
                return $this->post->post_title;
            }
        );
        foreach ( array( 'is_paged', 'is_search', 'is_date', 'is_author', 'is_category', 'is_tag', 'is_tax' ) as $conditional ) {
            Functions\when( $conditional )->justReturn( false );
        }
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->alias(
            function () {
                return $this->post;
            }
        );
        Functions\when( 'get_queried_object_id' )->justReturn( self::POST_ID );
        Functions\when( 'get_post' )->alias(
            function () {
                return $this->post;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            function () {
                return $this->post->post_type;
            }
        );
        Functions\when( 'get_bloginfo' )->alias(
            function ( $show = '' ) {
                return 'description' === $show ? $this->options['blogdescription'] : $this->options['blogname'];
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key = '', $single = false ) {
                $value = self::POST_ID === (int) $id && array_key_exists( $key, $this->meta ) ? $this->meta[ $key ] : '';
                return $single ? $value : array( $value );
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Make the post under test the static front page.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $titles Titles & Meta settings for the front page.
     *
     * @return void
     */
    private function make_front_page( array $titles ): void {
        $this->options['show_on_front']        = 'page';
        $this->options['page_on_front']        = self::POST_ID;
        $this->options['statute_seo_settings'] = array( 'titles' => array_merge( $this->options['statute_seo_settings']['titles'], $titles ) );
        Functions\when( 'is_front_page' )->justReturn( true );
    }

    /**
     * Make the post under test a WooCommerce product with a product title format.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function make_product(): void {
        $this->post->post_type  = 'product';
        $this->post->post_title = 'Blue Mug';
        Functions\when( 'is_front_page' )->justReturn( false );
        $this->options['statute_seo_settings']['woocommerce'] = array( 'product_title_format' => '%product_name% %sep% Buy online' );

        $product = Mockery::mock();
        $product->shouldReceive( 'get_name' )->andReturn( 'Blue Mug' );
        $product->shouldReceive( 'get_sku' )->andReturn( '' );
        $product->shouldReceive( 'get_short_description' )->andReturn( 'A sturdy blue mug for coffee.' );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( true );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_shop_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'get_product' )->andReturn( $product );
        $woocommerce->shouldReceive( 'get_plain_price' )->andReturn( '' );
    }

    /**
     * Get the document title MetaOutput sets for the request.
     *
     * @since 1.0.0
     *
     * @return string Title, or `WordPress default` when WordPress builds it.
     */
    private function printed_title(): string {
        return ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );
    }

    /**
     * Get the meta description MetaOutput prints for the request.
     *
     * @since 1.0.0
     *
     * @return string Content of the meta description tag, or an empty string when none prints.
     */
    private function printed_description(): string {
        $method = new ReflectionMethod( MetaOutput::class, 'output_meta_description' );
        $method->setAccessible( true );
        ob_start();
        $method->invoke( new MetaOutput() );
        $html = (string) ob_get_clean();

        return preg_match( '/content="([^"]*)"/', $html, $match ) ? $match[1] : '';
    }

    /**
     * A product prints the product title format and short description, and the audit scores them.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_audit_scores_the_printed_title_and_description(): void {
        $this->make_product();
        $context = new AuditContext( $this->post );

        $this->assertSame( 'Blue Mug - Buy online', $this->printed_title() );
        $this->assertSame( $this->printed_title(), $context->seo_title );
        $this->assertSame( 'A sturdy blue mug for coffee.', $this->printed_description() );
        $this->assertSame( $this->printed_description(), $context->meta_desc );
    }

    /**
     * The static front page prints the homepage title and description, and the audit scores them.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_front_page_audit_scores_the_homepage_title_and_description(): void {
        $this->make_front_page(
            array(
                'homepage_title'       => '%sitename% %sep% Home of the docs',
                'homepage_description' => 'Everything about %sitename% in one place.',
            )
        );
        $context = new AuditContext( $this->post );

        $this->assertSame( 'KB site - Home of the docs', $this->printed_title() );
        $this->assertSame( $this->printed_title(), $context->seo_title );
        $this->assertSame( 'Everything about KB site in one place.', $this->printed_description() );
        $this->assertSame( $this->printed_description(), $context->meta_desc );
    }

    /**
     * A custom SEO title and description on the front page win over the homepage settings.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_front_page_custom_values_win_over_homepage_settings(): void {
        $this->make_front_page(
            array(
                'homepage_title'       => 'Homepage title',
                'homepage_description' => 'Homepage description.',
            )
        );
        $this->meta['_statute_seo_title']            = '%title% at %sitename%';
        $this->meta['_statute_seo_meta_description'] = 'Custom description.';
        $context                                     = new AuditContext( $this->post );

        $this->assertSame( 'Welcome at KB site', $this->printed_title() );
        $this->assertSame( $this->printed_title(), $context->seo_title );
        $this->assertSame( 'Custom description.', $this->printed_description() );
        $this->assertSame( $this->printed_description(), $context->meta_desc );
    }

    /**
     * Without homepage settings WordPress builds the front page title, and the
     * audit scores that title: the site name and tagline.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_front_page_without_homepage_title_scores_the_wordpress_title(): void {
        $this->make_front_page( array() );
        $context = new AuditContext( $this->post );

        $this->assertSame( 'WordPress default', $this->printed_title() );
        $this->assertSame( 'KB site - Docs and guides', $context->seo_title );
        $this->assertSame( 'Body text of the page.', $this->printed_description() );
        $this->assertSame( $this->printed_description(), $context->meta_desc );
    }

    /**
     * A custom title resolves %title% to the stored post title, without the
     * Protected prefix WordPress adds outside the admin, so the audit scores
     * the same title in every request.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_title_uses_the_stored_post_title(): void {
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'get_the_title' )->justReturn( 'Protected: Welcome' );
        $this->post->post_password        = 'secret';
        $this->meta['_statute_seo_title'] = '%title% %sep% %sitename%';

        $this->assertSame( 'Welcome - KB site', PostSeoMeta::title( $this->post ) );
        $this->assertSame( 'Welcome - KB site', $this->printed_title() );
    }

    /**
     * A page that is not the front page ignores the homepage title, even when page_on_front is left over.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leftover_page_on_front_is_not_the_front_page(): void {
        $this->make_front_page( array( 'homepage_title' => 'Homepage title' ) );
        $this->options['show_on_front'] = 'posts';

        $this->assertSame( 'Welcome - KB site', PostSeoMeta::title( $this->post ) );
    }
}
