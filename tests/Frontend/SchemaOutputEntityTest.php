<?php
/**
 * Tests that the JSON-LD graph carries plain text, not HTML entities.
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
use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\WooCommerce;
use stdClass;
use WP_Post;

/**
 * WordPress stores the site name, post titles and display names HTML-escaped,
 * and get_the_title() adds texturized entities. JSON-LD is not HTML, so the
 * graph must hold the decoded text.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\SchemaOutput
 * @covers \StatuteSeo\Frontend\RichSnippet
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class SchemaOutputEntityTest extends TestCase {

    /**
     * Set up Brain\Monkey and the WordPress functions the graph builder calls.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'wp_json_encode' )->alias(
            static function ( $data, $flags = 0 ) {
                return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stands in for wp_json_encode() itself.
            }
        );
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
     * Stub the plugin collaborators with an Organization publisher and the given breadcrumb trail.
     *
     * @since 1.0.0
     *
     * @param string                                       $website_name         Value of the website name setting.
     * @param array<int, array{name: string, url: string}> $crumbs               Breadcrumb trail.
     * @param bool                                         $rich_snippet_enabled Whether the Rich Snippet module is on.
     * @param array<string, string>                        $social               Settings > Social values.
     *
     * @return void
     */
    private function stub_plugin( string $website_name, array $crumbs, bool $rich_snippet_enabled = true, array $social = array() ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $website_name, $social ) {
                if ( 'social' === $group && isset( $social[ $key ] ) ) {
                    return $social[ $key ];
                }
                if ( 'knowledgegraph_type' === $key ) {
                    return 'organization';
                }
                if ( 'website_name' === $key ) {
                    return $website_name;
                }
                return $default_value;
            }
        );

        $breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $breadcrumbs->shouldReceive( 'build_items' )->andReturn( $crumbs );

        $rich_snippet = Mockery::mock( 'alias:\StatuteSeo\Frontend\RichSnippet' );
        $rich_snippet->shouldReceive( 'is_module_enabled' )->andReturn( $rich_snippet_enabled );
        $rich_snippet->shouldReceive( 'get_schema_type' )->andReturn( '' );
        $rich_snippet->shouldReceive( 'is_article_type' )->andReturn( false );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );
    }

    /**
     * Render the schema block and return the decoded graph keyed by @type.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Graph entities keyed by @type.
     */
    private function render_graph(): array {
        ob_start();
        ( new SchemaOutput() )->output_schema();
        $html = (string) ob_get_clean();

        $this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $html, $match ) );
        $data = json_decode( $match[1], true );
        $this->assertIsArray( $data );

        $by_type = array();
        foreach ( $data['@graph'] as $entity ) {
            $by_type[ $entity['@type'] ] = $entity;
        }
        return $by_type;
    }

    /**
     * Site names as WordPress stores them in the blogname option.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Stored value and expected plain text.
     */
    public static function site_names(): array {
        return array(
            'ampersand'  => array( 'Tom &amp; Jerry', 'Tom & Jerry' ),
            'apostrophe' => array( 'Bob&#039;s Shop', "Bob's Shop" ),
            'non-ascii'  => array( 'Café Ünïcode 日本', 'Café Ünïcode 日本' ),
        );
    }

    /**
     * The WebSite and Organization names fall back to the decoded blogname.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     * @dataProvider site_names
     *
     * @since 1.0.0
     *
     * @param string $stored   Blogname as stored by WordPress.
     * @param string $expected Plain text expected in the graph.
     *
     * @return void
     */
    public function test_site_name_from_bloginfo_is_decoded( string $stored, string $expected ): void {
        $this->stub_plugin( '', array() );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'get_bloginfo' )->justReturn( $stored );

        $graph = $this->render_graph();

        $this->assertSame( $expected, $graph['WebSite']['name'] );
        $this->assertSame( $expected, $graph['Organization']['name'] );
    }

    /**
     * The Facebook page and X profile from Settings > Social are listed in the Organization sameAs.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_organization_same_as_lists_social_profiles(): void {
        $this->stub_plugin(
            '',
            array(),
            true,
            array(
                'facebook_url'     => 'https://facebook.com/nimbly',
                'twitter_username' => '@nimbly',
            )
        );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );

        $graph = $this->render_graph();

        $this->assertSame( array( 'https://facebook.com/nimbly', 'https://x.com/nimbly' ), $graph['Organization']['sameAs'] );
    }

    /**
     * The WebSite entity carries no SearchAction for the retired sitelinks search box.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_website_has_no_search_action(): void {
        $this->stub_plugin( 'Acme', array() );
        Functions\when( 'is_singular' )->justReturn( false );

        $graph = $this->render_graph();

        $this->assertSame( 'Acme', $graph['WebSite']['name'] );
        $this->assertSame( 'https://example.test/', $graph['WebSite']['url'] );
        $this->assertArrayNotHasKey( 'potentialAction', $graph['WebSite'] );
    }

    /**
     * A website name setting holding an entity is decoded the same way.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_website_name_setting_is_decoded(): void {
        $this->stub_plugin( 'Ben &amp; Jerry&#039;s', array() );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'get_bloginfo' )->justReturn( 'Unused' );

        $graph = $this->render_graph();

        $this->assertSame( "Ben & Jerry's", $graph['WebSite']['name'] );
        $this->assertSame( "Ben & Jerry's", $graph['Organization']['name'] );
    }

    /**
     * On a single post the page name, headline, author and breadcrumb names are decoded.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_singular_title_derived_strings_are_decoded(): void {
        $this->stub_plugin(
            '',
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'News &amp; Views',
                    'url'  => 'https://example.test/news/',
                ),
                array(
                    'name' => 'Tom &#038; Jerry&#8217;s &#8211; Café',
                    'url'  => 'https://example.test/post/',
                ),
            )
        );

        $post               = new WP_Post();
        $post->ID           = 7;
        $post->post_type    = 'post';
        $post->post_author  = 3;
        $post->post_excerpt = 'Fish &amp; chips';

        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Tom &amp; Jerry' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_title' )->justReturn( 'Tom &#038; Jerry&#8217;s &#8211; Café' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'O&#039;Brien &amp; Co' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ob/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

        $graph    = $this->render_graph();
        $expected = "Tom & Jerry\u{2019}s \u{2013} Café";

        $this->assertSame( $expected, $graph['WebPage']['name'] );
        $this->assertSame( 'Fish & chips', $graph['WebPage']['description'] );
        $this->assertSame( $expected, $graph['Article']['headline'] );
        $this->assertSame( 'Fish & chips', $graph['Article']['description'] );
        $this->assertSame( "O'Brien & Co", $graph['Article']['author']['name'] );
        $this->assertSame( 'News & Views', $graph['BreadcrumbList']['itemListElement'][1]['name'] );
        $this->assertSame( $expected, $graph['BreadcrumbList']['itemListElement'][2]['name'] );
    }

    /**
     * A custom SEO title with variables resolves in the page name and the article headline.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_title_variables_resolve_in_name_and_headline(): void {
        $this->stub_plugin( '', array() );

        $post               = new WP_Post();
        $post->ID           = 7;
        $post->post_type    = 'post';
        $post->post_title   = 'Hello world';
        $post->post_author  = 3;
        $post->post_excerpt = '';

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                return '_statute_seo_title' === $key ? '%title% %sep% %sitename%' : '';
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Hello world' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ada' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ada/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

        $graph = $this->render_graph();

        $this->assertSame( 'Hello world - Nimbly Mail', $graph['WebPage']['name'] );
        $this->assertSame( 'Hello world - Nimbly Mail', $graph['Article']['headline'] );
    }

    /**
     * A custom meta description with variables resolves in the page and article description.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_custom_description_variables_resolve(): void {
        $this->stub_plugin( '', array() );

        $post               = new WP_Post();
        $post->ID           = 7;
        $post->post_type    = 'post';
        $post->post_title   = 'Hello world';
        $post->post_author  = 3;
        $post->post_excerpt = 'Short summary';

        Functions\when( '__' )->returnArg();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                return '_statute_seo_meta_description' === $key ? '%excerpt% on %sitename%' : '';
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Hello world' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ada' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ada/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

        $graph = $this->render_graph();

        $this->assertSame( 'Short summary on Nimbly Mail', $graph['WebPage']['description'] );
        $this->assertSame( 'Short summary on Nimbly Mail', $graph['Article']['description'] );
    }

    /**
     * A password protected post gives no excerpt to the WebPage and Article descriptions.
     *
     * The excerpt fallback and an %excerpt% token in a stored description
     * both stay empty, while the title is still used.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_descriptions_leave_out_the_excerpt(): void {
        $this->stub_plugin( '', array() );

        $post                = new WP_Post();
        $post->ID            = 7;
        $post->post_type     = 'post';
        $post->post_title    = 'Hello world';
        $post->post_author   = 3;
        $post->post_excerpt  = 'Secret summary';
        $post->post_content  = 'Secret body text';
        $post->post_password = 'secret';

        $stored = '';
        Functions\when( '__' )->returnArg();
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( &$stored ) {
                return '_statute_seo_meta_description' === $key ? $stored : '';
            }
        );
        Functions\when( 'get_the_title' )->justReturn( 'Hello world' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ada' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ada/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

        $graph = $this->render_graph();
        $json  = json_encode( $graph ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.

        $this->assertStringNotContainsString( 'Secret', $json );
        $this->assertSame( 'Hello world', $graph['Article']['headline'] );

        $stored = '%excerpt% on %sitename%';
        $graph  = $this->render_graph();
        $json   = json_encode( $graph ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.

        $this->assertStringNotContainsString( 'Secret', $json );
        $this->assertSame( 'on Nimbly Mail', trim( $graph['Article']['description'] ) );
    }

    /**
     * A post keeps its Article schema when the Rich Snippet module is off.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_article_schema_is_core_without_rich_snippet_module(): void {
        $this->stub_plugin( 'Acme', array(), false );

        $post               = new WP_Post();
        $post->ID           = 7;
        $post->post_type    = 'post';
        $post->post_author  = 3;
        $post->post_excerpt = 'Excerpt';

        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 7 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'get_the_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-01-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Author' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/a/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );

        $graph = $this->render_graph();

        $this->assertArrayHasKey( 'Article', $graph );
        $this->assertSame( 'Hello', $graph['Article']['headline'] );
    }

    /**
     * Call a private method on a fresh instance of the given class.
     *
     * @since 1.0.0
     *
     * @param string       $class_name Class to instantiate.
     * @param string       $method     Private method name.
     * @param array<mixed> $args       Method arguments.
     *
     * @return mixed Method return value.
     */
    private function call_private( string $class_name, string $method, array $args ) {
        $reflection = new ReflectionMethod( $class_name, $method );
        $reflection->setAccessible( true );
        return $reflection->invokeArgs( new $class_name(), $args );
    }

    /**
     * Rich snippet names that fall back to the post title carry decoded text.
     *
     * Posts saved by users without the unfiltered_html capability store
     * ampersands in the raw post title as &amp;.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rich_snippet_post_title_fallback_is_decoded(): void {
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'sanitize_text_field' )->returnArg();

        $post             = new WP_Post();
        $post->ID         = 7;
        $post->post_title = 'Tom &amp; Jerry&#039;s Café';

        $builders = array(
            'build_recipe_schema',
            'build_howto_schema',
            'build_course_schema',
            'build_event_schema',
            'build_person_schema',
            'build_local_business_schema',
            'build_software_application_schema',
        );
        foreach ( $builders as $builder ) {
            $schema = $this->call_private( RichSnippet::class, $builder, array( array(), $post ) );
            $this->assertSame( "Tom & Jerry's Café", $schema['name'], $builder );
        }
    }

    /**
     * WooCommerce list product names and review authors carry decoded text.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_woocommerce_list_and_review_names_are_decoded(): void {
        global $wp_query;

        $product             = new WP_Post();
        $product->ID         = 11;
        $product->post_type  = 'product';
        $product->post_title = 'Salt &amp; Pepper';

        $wp_query        = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test fixture for the main query.
        $wp_query->posts = array( $product );

        $comment                  = new stdClass();
        $comment->comment_ID      = 5;
        $comment->comment_author  = 'O&#039;Brien &amp; Co';
        $comment->comment_content = 'Great &amp; tasty';

        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/product/salt/' );
        Functions\when( 'get_queried_object' )->justReturn( null );
        Functions\when( 'get_term_link' )->justReturn( 'https://example.test/shop/' );
        Functions\when( 'update_post_thumbnail_cache' )->justReturn( null );
        Functions\when( 'get_comments' )->justReturn( array( $comment ) );
        Functions\when( 'get_comment_meta' )->justReturn( '5' );
        Functions\when( 'get_comment_date' )->justReturn( '2026-01-01T00:00:00+00:00' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();

        $list = $this->call_private( WooCommerce::class, 'build_product_list_schema', array() );
        $this->assertSame( 'Salt & Pepper', $list['itemListElement'][0]['item']['name'] );

        $reviews = $this->call_private( WooCommerce::class, 'get_product_reviews', array( 11 ) );
        $this->assertSame( "O'Brien & Co", $reviews[0]['author']['name'] );
        $this->assertSame( 'Great & tasty', $reviews[0]['reviewBody'] );

        $wc_product = Mockery::mock( 'WC_Product' );
        $wc_product->shouldReceive( 'get_name' )->andReturn( 'Salt &amp; Pepper' );
        $wc_product->shouldReceive( 'get_gallery_image_ids' )->andReturn( array() );
        $wc_product->shouldReceive( 'get_image_id' )->andReturn( 0 );
        $wc_product->shouldReceive( 'get_sku' )->andReturn( '' );
        $wc_product->shouldReceive( 'is_type' )->andReturn( false );
        $wc_product->shouldReceive( 'get_price' )->andReturn( '5' );
        $wc_product->shouldReceive( 'get_stock_status' )->andReturn( 'instock' );
        $wc_product->shouldReceive( 'get_review_count' )->andReturn( 0 );
        $wc_product->shouldReceive( 'get_average_rating' )->andReturn( 0 );

        $cache = new ReflectionProperty( WooCommerce::class, 'product_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, array( 11 => $wc_product ) );

        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                if ( '_statute_seo_brand' === $key ) {
                    return 'Spice &amp; Co';
                }
                return '_statute_seo_meta_description' === $key ? 'Salt &amp; pepper, ground' : '';
            }
        );
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'USD' );

        $product_schema = $this->call_private( WooCommerce::class, 'build_product_schema', array( $product ) );
        $this->assertSame( 'Salt & Pepper', $product_schema['name'] );
        $this->assertSame( 'Salt & pepper, ground', $product_schema['description'] );
        $this->assertSame( 'Spice & Co', $product_schema['brand']['name'] );

        $wc_product->shouldReceive( 'get_short_description' )->andReturn( 'Fresh &amp; coarse' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'taxonomy_exists' )->justReturn( false );
        $product_schema = $this->call_private( WooCommerce::class, 'build_product_schema', array( $product ) );
        $this->assertSame( 'Fresh & coarse', $product_schema['description'] );
    }

    /**
     * A Facebook value that is not a web address is left out of the Organization sameAs.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_organization_same_as_skips_invalid_facebook_url(): void {
        $this->stub_plugin(
            '',
            array(),
            true,
            array(
                'facebook_url'     => 'facebook nimbly',
                'twitter_username' => 'nimbly',
            )
        );
        Functions\when( 'is_singular' )->justReturn( false );
        Functions\when( 'get_bloginfo' )->justReturn( 'Nimbly Mail' );

        $graph = $this->render_graph();

        $this->assertSame( array( 'https://x.com/nimbly' ), $graph['Organization']['sameAs'] );
    }
}
