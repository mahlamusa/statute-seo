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
use ReflectionProperty;
use StatuteSeo\Frontend\MetaOutput;
use StatuteSeo\Frontend\WooCommerce;
use WP_Post;
use WP_User;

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
        Functions\when( 'esc_html' )->returnArg();
        Functions\when( 'is_front_page' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( false );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'is_date' )->justReturn( false );
        Functions\when( 'is_author' )->justReturn( false );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'get_queried_object_id' )->justReturn( 0 );
        Functions\when( 'get_queried_object' )->justReturn( null );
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
     * @since 1.0.0
     *
     * @param bool   $is_product        Whether the queried post is a WooCommerce product.
     * @param bool   $is_web_story      Whether the queried post is a web story.
     * @param string $meta_description  Stored custom meta description, or empty.
     * @param string $password          Password of the queried post, or empty.
     *
     * @return void
     */
    private function stub_singular_description( bool $is_product, bool $is_web_story, string $meta_description, string $password = '' ): void {
        $post                = new WP_Post();
        $post->ID            = 42;
        $post->post_password = $password;
        $post->post_type     = $is_product ? 'product' : 'web-story';
        $post->post_title    = 'Blue Mug';
        $post->post_excerpt  = '';
        $post->post_content  = '';
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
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
        $settings->shouldReceive( 'get_group' )->andReturn( array() );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( $is_web_story );
        $web_stories->shouldReceive( 'get_poster_url' )->andReturn( '' );

        $product = Mockery::mock();
        $product->shouldReceive( 'get_name' )->andReturn( 'Blue Mug' );
        $product->shouldReceive( 'get_sku' )->andReturn( '' );
        $product->shouldReceive( 'get_short_description' )->andReturn( 'Product short description' );
        $product->shouldReceive( 'get_description' )->andReturn( 'Product long description' );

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
     * A password protected product outputs no description taken from its short or long description.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_product_outputs_no_body_description(): void {
        $this->stub_singular_description( true, false, '', 'secret' );

        $this->assertSame( '', $this->render_meta_description() );
    }

    /**
     * A password protected web story outputs no excerpt in its description.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_web_story_outputs_no_excerpt(): void {
        $this->stub_singular_description( false, true, '', 'secret' );

        $this->assertSame( '', $this->render_meta_description() );
    }

    /**
     * A password protected post keeps its explicitly set meta description.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_keeps_custom_meta_description(): void {
        $this->stub_singular_description( true, false, 'Custom product description', 'secret' );

        $this->assertSame(
            '<meta name="description" content="Custom product description" />' . "\n",
            $this->render_meta_description()
        );
    }

    /**
     * Stub a non-front-page request for the document title.
     *
     * @param array<string, bool>   $conditionals WordPress conditional tags that are true for the request.
     * @param array<string, string> $titles       Titles & Meta settings for the request.
     *
     * @return void
     */
    private function stub_title_request( array $conditionals, array $titles ): void {
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_singular', 'is_category', 'is_tag', 'is_tax', 'is_author', 'is_date', 'is_search', 'is_404', 'is_year', 'is_month' ) as $tag ) {
            Functions\when( $tag )->justReturn( ! empty( $conditionals[ $tag ] ) );
        }
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_user_meta' )->justReturn( '' );
        Functions\when( 'get_the_excerpt' )->justReturn( '' );

        $titles['title_separator'] = '-';

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $titles ) {
                if ( 'titles' === $group && isset( $titles[ $key ] ) ) {
                    return $titles[ $key ];
                }
                return $default_value;
            }
        );
        $settings->shouldReceive( 'get_group' )->andReturn( $titles );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );

        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_shop_page' )->andReturn( false );
    }

    /**
     * Build a post for singular requests.
     *
     * @param string $post_type    Post type slug.
     * @param string $post_title   Post title.
     * @param string $post_excerpt Post excerpt.
     *
     * @return WP_Post
     */
    private function make_post( string $post_type, string $post_title, string $post_excerpt = '' ): WP_Post {
        $post               = new WP_Post();
        $post->ID           = 42;
        $post->post_type    = $post_type;
        $post->post_title   = $post_title;
        $post->post_excerpt = $post_excerpt;
        $post->post_content = '';

        return $post;
    }

    /**
     * A page without a custom SEO title uses the page title template.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_singular_without_custom_title_uses_post_type_template(): void {
        $this->stub_title_request(
            array( 'is_singular' => true ),
            array(
                'post_title_template' => '%title% %sep% %sitename%',
                'page_title_template' => '%title% | %sitename%',
            )
        );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        $post = $this->make_post( 'page', 'About us' );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_queried_object' )->justReturn( $post );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'About us | Nimbly Mail', $title );
    }

    /**
     * The post type template resolves %primary_category% to the primary category.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_type_template_resolves_primary_category(): void {
        $this->stub_title_request( array( 'is_singular' => true ), array( 'post_title_template' => '%title% %sep% %primary_category%' ) );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        $post = $this->make_post( 'post', 'Hello' );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        $primary_term = Mockery::mock( 'alias:\StatuteSeo\Meta\PrimaryTerm' );
        $primary_term->shouldReceive( 'category_name' )->once()->andReturn( 'Guides' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Hello - Guides', $title );
    }

    /**
     * A custom SEO title resolves %primary_category% to the primary category.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_title_resolves_primary_category(): void {
        $this->stub_title_request( array( 'is_singular' => true ), array() );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_post_meta' )->justReturn( 'Hello in %primary_category%' );
        $post = $this->make_post( 'post', 'Hello' );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        $primary_term = Mockery::mock( 'alias:\StatuteSeo\Meta\PrimaryTerm' );
        $primary_term->shouldReceive( 'category_name' )->once()->andReturn( 'Guides' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Hello in Guides', $title );
    }

    /**
     * A custom SEO title still wins over the post type template.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_singular_custom_title_wins_over_post_type_template(): void {
        $this->stub_title_request( array( 'is_singular' => true ), array( 'post_title_template' => '%title% %sep% %sitename%' ) );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_post_meta' )->justReturn( 'Hand written title' );
        $post = $this->make_post( 'post', 'Hello' );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Hand written title', $title );
    }

    /**
     * A post without a custom meta description uses the post type description template.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_singular_without_custom_description_uses_post_type_template(): void {
        $this->stub_title_request( array( 'is_singular' => true ), array( 'post_description_template' => '%excerpt% %sitename%' ) );
        $post = $this->make_post( 'post', 'Hello', 'A short summary.' );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'esc_attr' )->returnArg();

        $this->assertSame(
            '<meta name="description" content="A short summary. Nimbly Mail" />' . "\n",
            $this->render_meta_description()
        );
    }

    /**
     * A knowledge base article gets its post type title and description templates and its own canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_knowledge_base_article_title_description_and_canonical(): void {
        $this->stub_title_request(
            array( 'is_singular' => true ),
            array(
                'licensio_article_title_template'       => '%title% %sep% %sitename%',
                'licensio_article_description_template' => '%excerpt%',
            )
        );
        $post = $this->make_post( 'licensio_article', 'Install on Ubuntu', 'Install the plugin on an Ubuntu server.' );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.com/docs/install-on-ubuntu/' );

        $canonical = new ReflectionMethod( MetaOutput::class, 'output_canonical_url' );
        $canonical->setAccessible( true );
        ob_start();
        $canonical->invoke( new MetaOutput() );
        $canonical_html = (string) ob_get_clean();

        $this->assertSame( 'Install on Ubuntu - Nimbly Mail', ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' ) );
        $this->assertSame(
            '<meta name="description" content="Install the plugin on an Ubuntu server." />' . "\n",
            $this->render_meta_description()
        );
        $this->assertSame( '<link rel="canonical" href="https://example.com/docs/install-on-ubuntu/" />' . "\n", $canonical_html );
    }

    /**
     * The search title resolves the %search_query% variable the settings UI offers.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_search_title_resolves_search_query(): void {
        $this->stub_title_request( array( 'is_search' => true ), array( 'search_title' => '%search_query% %sep% %sitename%' ) );
        Functions\when( 'get_search_query' )->justReturn( 'boots' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'boots - Nimbly Mail', $title );
    }

    /**
     * The date archive title resolves the %date% variable to the archive month.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_date_archive_title_resolves_date(): void {
        $this->stub_title_request(
            array(
                'is_date'  => true,
                'is_month' => true,
            ),
            array( 'date_archive_title' => '%date% %sep% %sitename%' )
        );
        Functions\when( '_x' )->returnArg();
        Functions\when( 'get_the_date' )->alias(
            function ( $format = '' ) {
                return 'F Y' === $format ? 'November 2026' : 'November 14, 2026';
            }
        );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'November 2026 - Nimbly Mail', $title );
    }

    /**
     * The author archive title resolves the %user_name% variable to the author name.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_author_archive_title_resolves_user_name(): void {
        $this->stub_title_request( array( 'is_author' => true ), array( 'author_archive_title' => '%user_name% %sep% %sitename%' ) );
        $author               = new WP_User();
        $author->ID           = 3;
        $author->display_name = 'Ada Lovelace';
        Functions\when( 'get_queried_object' )->justReturn( $author );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Ada Lovelace - Nimbly Mail', $title );
    }

    /**
     * Render the canonical link tag for a category archive page.
     *
     * @param int    $paged  Current page number, 0 on page 1.
     * @param string $custom Custom canonical URL stored on the term, or empty.
     *
     * @return string Printed canonical markup.
     */
    private function render_term_canonical( int $paged, string $custom = '' ): string {
        $term          = Mockery::mock( 'WP_Term' );
        $term->term_id = 5;

        Functions\when( 'is_front_page' )->justReturn( false );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'is_category' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( $paged > 1 );
        Functions\when( 'get_query_var' )->justReturn( $paged );
        Functions\when( 'get_queried_object' )->justReturn( $term );
        Functions\when( 'get_term_meta' )->justReturn( $custom );
        Functions\when( 'get_term_link' )->justReturn( 'https://example.com/category/news/' );
        Functions\when( 'trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'esc_url' )->returnArg();

        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        $method = new ReflectionMethod( MetaOutput::class, 'output_canonical_url' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );

        return (string) ob_get_clean();
    }

    /**
     * Page 2 of a category archive has a self-referencing canonical.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_term_archive_canonical_points_at_itself(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/category/news/page/2/" />' . "\n",
            $this->render_term_canonical( 2 )
        );
    }

    /**
     * Page 1 of a category archive keeps the term link as its canonical.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_first_page_term_archive_canonical_is_term_link(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/category/news/" />' . "\n",
            $this->render_term_canonical( 0 )
        );
    }

    /**
     * A custom canonical on the term wins on every page of the archive.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_term_archive_keeps_custom_canonical(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/news-hub/" />' . "\n",
            $this->render_term_canonical( 3, 'https://example.com/news-hub/' )
        );
    }

    /**
     * Every verification code set in General settings is output on the front page.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_front_page_outputs_all_verification_tags(): void {
        Functions\when( 'esc_attr' )->returnArg();
        $codes = array(
            'google_verify'    => 'g-code',
            'bing_verify'      => 'b-code',
            'yandex_verify'    => 'y-code',
            'baidu_verify'     => 'bd-code',
            'pinterest_verify' => 'p-code',
        );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) use ( $codes ) {
                return $codes[ $key ] ?? $default_value;
            }
        );

        $method = new ReflectionMethod( MetaOutput::class, 'output_verification_tags' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );
        $html = (string) ob_get_clean();

        $this->assertStringContainsString( '<meta name="google-site-verification" content="g-code" />', $html );
        $this->assertStringContainsString( '<meta name="msvalidate.01" content="b-code" />', $html );
        $this->assertStringContainsString( '<meta name="yandex-verification" content="y-code" />', $html );
        $this->assertStringContainsString( '<meta name="baidu-site-verification" content="bd-code" />', $html );
        $this->assertStringContainsString( '<meta name="p:domain_verify" content="p-code" />', $html );
    }

    /**
     * A custom SEO title on a term resolves its variables, with %title% as the term name.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_term_custom_title_resolves_variables(): void {
        $this->stub_title_request( array( 'is_category' => true ), array() );
        $term          = Mockery::mock( 'WP_Term' );
        $term->term_id = 5;
        $term->name    = 'News';
        Functions\when( 'get_queried_object' )->justReturn( $term );
        Functions\when( 'get_queried_object_id' )->justReturn( 5 );
        Functions\when( 'get_term_meta' )->justReturn( '%title% %sep% %sitename%' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'News - Nimbly Mail', $title );
    }

    /**
     * A custom SEO title on an author resolves its variables.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_author_custom_title_resolves_variables(): void {
        $this->stub_title_request( array( 'is_author' => true ), array() );
        $author               = new WP_User();
        $author->ID           = 3;
        $author->display_name = 'Ada Lovelace';
        Functions\when( 'get_queried_object' )->justReturn( $author );
        Functions\when( 'get_queried_object_id' )->justReturn( 3 );
        Functions\when( 'get_user_meta' )->justReturn( '%user_name% writes for %sitename%' );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Ada Lovelace writes for Nimbly Mail', $title );
    }
    /**
     * The homepage title resolves %sitename% to the Titles & Meta website name, like post type templates do.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_homepage_title_sitename_uses_website_name_setting(): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            function ( $group, $key, $default_value ) {
                $values = array(
                    'homepage_title'  => '%sitename% %sep% %tagline%',
                    'title_separator' => '-',
                    'website_name'    => 'Nimbly',
                );
                return $values[ $key ] ?? $default_value;
            }
        );
        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );
        $woocommerce = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woocommerce->shouldReceive( 'is_product_page' )->andReturn( false );
        $woocommerce->shouldReceive( 'is_product_taxonomy' )->andReturn( false );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Nimbly - Just another site', $title );
    }

    /**
     * Capitalize titles applies to the post type template title, which replaces the core title parts.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_singular_template_title_is_capitalized_when_setting_is_on(): void {
        $this->stub_title_request(
            array( 'is_singular' => true ),
            array(
                'post_title_template' => '%title% %sep% %sitename%',
                'capitalize_titles'   => true,
            )
        );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        $post = $this->make_post( 'post', 'hello big world' );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_queried_object' )->justReturn( $post );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Hello Big World - Nimbly Mail', $title );
    }

    /**
     * The SEO title is HTML escaped, because WordPress prints a pre_get_document_title value as is.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_seo_title_is_escaped(): void {
        $this->stub_title_request( array( 'is_singular' => true ), array( 'post_title_template' => '%title%' ) );
        Functions\when( 'esc_html' )->alias(
            function ( $value ) {
                return htmlspecialchars( $value, ENT_QUOTES );
            }
        );
        Functions\when( 'get_queried_object_id' )->justReturn( 42 );
        $post = $this->make_post( 'post', 'Tags </title> & more' );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_queried_object' )->justReturn( $post );

        $title = ( new MetaOutput() )->filter_pre_get_document_title( 'WordPress default' );

        $this->assertSame( 'Tags &lt;/title&gt; &amp; more', $title );
    }

    /**
     * Render the canonical link tag for an author archive page.
     *
     * @since 1.0.0
     *
     * @param int    $paged  Current page number, 0 on page 1.
     * @param string $custom Custom canonical URL stored on the author, or empty.
     *
     * @return string Printed canonical markup.
     */
    private function render_author_canonical( int $paged, string $custom = '' ): string {
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_singular', 'is_category', 'is_tag', 'is_tax' ) as $tag ) {
            Functions\when( $tag )->justReturn( false );
        }
        Functions\when( 'is_author' )->justReturn( true );
        Functions\when( 'is_paged' )->justReturn( $paged > 1 );
        Functions\when( 'get_query_var' )->justReturn( $paged );
        Functions\when( 'get_queried_object_id' )->justReturn( 3 );
        Functions\expect( 'get_user_meta' )->with( 3, '_statute_seo_canonical_url', true )->andReturn( $custom );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.com/author/ada/' );
        Functions\when( 'trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'esc_url' )->returnArg();

        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        $method = new ReflectionMethod( MetaOutput::class, 'output_canonical_url' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );

        return (string) ob_get_clean();
    }

    /**
     * Page 2 of an author archive has a self-referencing canonical.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_author_archive_canonical_points_at_itself(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/author/ada/page/2/" />' . "\n",
            $this->render_author_canonical( 2 )
        );
    }

    /**
     * Page 1 of an author archive without a custom canonical uses the author archive URL.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_first_page_author_archive_canonical_is_author_link(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/author/ada/" />' . "\n",
            $this->render_author_canonical( 0 )
        );
    }

    /**
     * A custom canonical set in the author SEO drawer wins on every page of the archive.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_author_archive_uses_custom_canonical(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/about-ada/" />' . "\n",
            $this->render_author_canonical( 0, 'https://example.com/about-ada/' )
        );
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/about-ada/" />' . "\n",
            $this->render_author_canonical( 3, 'https://example.com/about-ada/' )
        );
    }

    /**
     * Render the canonical link tag for a post type archive page.
     *
     * The queried object is the WooCommerce shop page, as on the shop, so
     * the post type has to come from the query.
     *
     * @since 1.0.0
     *
     * @param int    $paged     Current page number, 0 on page 1.
     * @param bool   $is_search Whether the request is a search on the post type.
     * @param string $custom    Custom canonical URL stored on the shop page, or empty.
     *
     * @return string Printed canonical markup.
     */
    private function render_post_type_archive_canonical( int $paged, bool $is_search = false, string $custom = '' ): string {
        ( new ReflectionProperty( WooCommerce::class, 'enabled' ) )->setValue( null, true );
        Functions\when( 'is_shop' )->justReturn( true );
        Functions\when( 'wc_get_page_id' )->justReturn( 7 );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( $custom ) {
                return 7 === $post_id && '_statute_seo_canonical_url' === $key ? $custom : '';
            }
        );
        Functions\when( 'is_front_page' )->justReturn( false );
        foreach ( array( 'is_singular', 'is_category', 'is_tag', 'is_tax', 'is_author' ) as $tag ) {
            Functions\when( $tag )->justReturn( false );
        }
        Functions\when( 'is_post_type_archive' )->justReturn( true );
        Functions\when( 'is_search' )->justReturn( $is_search );
        Functions\when( 'is_paged' )->justReturn( $paged > 1 );
        Functions\when( 'get_query_var' )->alias(
            function ( $key ) use ( $paged ) {
                return 'post_type' === $key ? 'product' : $paged;
            }
        );
        Functions\when( 'get_queried_object' )->justReturn( new WP_Post() );
        Functions\when( 'get_post_type_archive_link' )->alias(
            static function ( $post_type ) {
                return 'product' === $post_type ? 'https://example.com/shop/' : false;
            }
        );
        Functions\when( 'trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'user_trailingslashit' )->alias(
            function ( $value ) {
                return rtrim( $value, '/' ) . '/';
            }
        );
        Functions\when( 'esc_url' )->returnArg();

        $rewrite                  = Mockery::mock();
        $rewrite->pagination_base = 'page';
        $rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );
        $GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the rewrite object.

        $method = new ReflectionMethod( MetaOutput::class, 'output_canonical_url' );
        $method->setAccessible( true );

        ob_start();
        $method->invoke( new MetaOutput() );

        return (string) ob_get_clean();
    }

    /**
     * Page 1 of a post type archive, here the shop, uses the archive URL as its canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_first_page_post_type_archive_canonical_is_archive_link(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/shop/" />' . "\n",
            $this->render_post_type_archive_canonical( 0 )
        );
    }

    /**
     * Page 2 of a post type archive has a self-referencing canonical.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_paged_post_type_archive_canonical_points_at_itself(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/shop/page/2/" />' . "\n",
            $this->render_post_type_archive_canonical( 2 )
        );
    }

    /**
     * A custom canonical set on the shop page wins on every page of the shop.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_shop_custom_canonical_wins_on_every_page(): void {
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/store/" />' . "\n",
            $this->render_post_type_archive_canonical( 0, false, 'https://example.com/store/' )
        );
        $this->assertSame(
            '<link rel="canonical" href="https://example.com/store/" />' . "\n",
            $this->render_post_type_archive_canonical( 2, false, 'https://example.com/store/' )
        );
    }

    /**
     * A search on a post type prints no archive canonical, though WordPress flags it as the archive.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_post_type_search_prints_no_archive_canonical(): void {
        $this->assertSame( '', $this->render_post_type_archive_canonical( 0, true ) );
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
        $post     = $this->make_post( $is_topic ? 'topic' : 'forum', 'Support' );
        $post->ID = 7;
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post_type' )->justReturn( $post->post_type );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'bbp_get_forum_post_type' )->justReturn( 'forum' );
        Functions\when( 'bbp_get_topic_post_type' )->justReturn( 'topic' );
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

    /**
     * The author archive description template resolves %user_name%.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_author_archive_description_resolves_user_name(): void {
        $this->stub_title_request( array( 'is_author' => true ), array( 'author_archive_description' => 'Posts by %user_name%.' ) );
        Functions\when( 'esc_attr' )->returnArg();
        $author               = new WP_User();
        $author->ID           = 3;
        $author->display_name = 'Ada Lovelace';
        Functions\when( 'get_queried_object' )->justReturn( $author );

        $this->assertSame( '<meta name="description" content="Posts by Ada Lovelace." />' . "\n", $this->render_meta_description() );
    }

    /**
     * A term's custom meta description resolves its variables.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_term_description_resolves_variables(): void {
        $this->stub_title_request( array( 'is_category' => true ), array() );
        Functions\when( 'esc_attr' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        $term              = Mockery::mock( 'WP_Term' );
        $term->term_id     = 5;
        $term->name        = 'News';
        $term->description = '';
        Functions\when( 'get_queried_object' )->justReturn( $term );
        Functions\when( 'get_term_meta' )->justReturn( '%term_title% on %sitename%.' );

        $this->assertSame( '<meta name="description" content="News on Nimbly Mail." />' . "\n", $this->render_meta_description() );
    }

    /**
     * On a front page that shows the latest posts there is no queried
     * object, and the homepage description still resolves its site variables.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_latest_posts_homepage_description_resolves_site_variables(): void {
        $this->stub_title_request( array(), array( 'homepage_description' => 'Welcome to %sitename% %sep% %tagline%.' ) );
        Functions\when( 'is_front_page' )->justReturn( true );
        Functions\when( 'esc_attr' )->returnArg();

        $this->assertSame( '<meta name="description" content="Welcome to Nimbly Mail - Just another site." />' . "\n", $this->render_meta_description() );
    }
}
