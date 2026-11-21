<?php
/**
 * Tests for the JSON-LD graph of Licensio KB articles.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Admin\SchemaTypeLabel;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\SchemaOutput;
use WP_Post;

/**
 * A knowledge base article gets the module's article type (TechArticle by
 * default) in the one JSON-LD graph, next to the BreadcrumbList, with every
 * `@id` reference pointing at a node of that graph. With the
 * module off, Licensio KB inactive or the schema setting off, nothing
 * knowledge base specific is added.
 *
 * @since 1.0.0
 *
 * The posts list schema type column and the drawer's JSON-LD preview read
 * the same resolver, so they name the type the front end prints.
 *
 * @covers \StatuteSeo\Frontend\SchemaOutput
 * @covers \StatuteSeo\Frontend\LicensioKb
 * @covers \StatuteSeo\Frontend\RichSnippet
 * @covers \StatuteSeo\Admin\SchemaTypeLabel
 */
class LicensioKbArticleSchemaTest extends TestCase {

    /**
     * Article permalink.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const URL = 'https://example.test/kb/install/';

    /**
     * Set up Brain\Monkey and a singular knowledge base article request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\stubEscapeFunctions();
        Functions\when( '__' )->returnArg();
        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
        Functions\when( 'wp_json_encode' )->alias(
            static function ( $data, $flags = 0 ) {
                return json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Stands in for wp_json_encode() itself.
            }
        );

        $post            = new WP_Post();
        $post->ID        = 9;
        $post->post_type = LicensioKb::POST_TYPE;

        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'is_search' )->justReturn( false );
        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_queried_object_id' )->justReturn( 9 );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( self::URL );
        Functions\when( 'wp_get_canonical_url' )->justReturn( self::URL );
        Functions\when( 'get_the_title' )->justReturn( 'Install' );
        Functions\when( 'get_the_date' )->justReturn( '2026-11-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-11-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ann' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ann/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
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
     * Stub the plugin collaborators.
     *
     * @since 1.0.0
     *
     * @param bool                 $module_on    Whether the module is on and Licensio KB active.
     * @param array<string, mixed> $kb_settings  Saved licensio_kb settings.
     * @param string               $post_type    Schema type saved on the post, empty for none.
     * @param bool                 $rich_snippet Whether the Rich Snippet module is on.
     *
     * @return void
     */
    private function stub_plugin( bool $module_on, array $kb_settings = array(), string $post_type = '', bool $rich_snippet = true ): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, $module_on );

        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) use ( $kb_settings ) {
                if ( 'knowledgegraph_type' === $key ) {
                    return 'organization';
                }
                if ( 'licensio_kb' === $group && array_key_exists( $key, $kb_settings ) ) {
                    return $kb_settings[ $key ];
                }
                return $default_value;
            }
        );

        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) use ( $post_type ) {
                return '_statute_seo_schema_type' === $key ? $post_type : '';
            }
        );

        $breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $breadcrumbs->shouldReceive( 'build_items' )->andReturn(
            array(
                array(
                    'name' => 'Home',
                    'url'  => 'https://example.test/',
                ),
                array(
                    'name' => 'Getting started',
                    'url'  => 'https://example.test/kb-category/start/',
                ),
                array(
                    'name' => 'Install',
                    'url'  => self::URL,
                ),
            )
        );

        // The real RichSnippet resolves the type, so the front end, the posts
        // list column and the drawer are checked against the one resolver.
        Functions\when( 'get_post_type' )->justReturn( LicensioKb::POST_TYPE );
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturnUsing(
            static function ( $module ) use ( $rich_snippet ) {
                return 'rich-snippet' === $module ? $rich_snippet : true;
            }
        );

        $web_stories = Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' );
        $web_stories->shouldReceive( 'is_web_story_post' )->andReturn( false );
    }

    /**
     * Render the schema output and return the HTML.
     *
     * @since 1.0.0
     *
     * @return string Printed HTML.
     */
    private function render(): string {
        ob_start();
        ( new SchemaOutput() )->output_schema();
        return (string) ob_get_clean();
    }

    /**
     * Decode the one JSON-LD block of the page into its graph, keyed by @type.
     *
     * @since 1.0.0
     *
     * @param string $html Printed HTML.
     *
     * @return array<string, array<string, mixed>> Graph entities keyed by @type.
     */
    private function graph( string $html ): array {
        $this->assertSame( 1, preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches ) );
        $data = json_decode( $matches[1][0], true );
        $this->assertIsArray( $data );
        $this->assertSame( 'https://schema.org', $data['@context'] );

        $by_type = array();
        foreach ( $data['@graph'] as $entity ) {
            $this->assertArrayNotHasKey( $entity['@type'], $by_type, 'One node per type.' );
            $by_type[ $entity['@type'] ] = $entity;
        }
        return $by_type;
    }

    /**
     * Assert that the posts list column and the drawer preview name the type the front end prints.
     *
     * @since 1.0.0
     *
     * @param string $column  Type the posts list column shows.
     * @param string $preview Default type the drawer preview falls back to.
     *
     * @return void
     */
    private function assert_admin_agrees( string $column, string $preview ): void {
        $this->assertSame( $column, SchemaTypeLabel::for_post( 9 ) );
        $this->assertSame( $preview, RichSnippet::get_default_schema_type( 9 ) );
    }

    /**
     * A KB article is a TechArticle in the one graph with its BreadcrumbList, all references resolving.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_article_is_tech_article_in_one_graph(): void {
        $this->stub_plugin( true );

        $graph = $this->graph( $this->render() );

        $this->assertSame( array( 'WebSite', 'Organization', 'WebPage', 'TechArticle', 'BreadcrumbList' ), array_keys( $graph ) );
        $this->assertArrayNotHasKey( 'Article', $graph );
        $this->assertArrayNotHasKey( 'AggregateRating', $graph );
        $this->assertArrayNotHasKey( 'Review', $graph );
        $this->assert_admin_agrees( 'TechArticle', 'TechArticle' );

        $article = $graph['TechArticle'];
        $this->assertSame( self::URL . '#article', $article['@id'] );
        $this->assertSame( 'Install', $article['headline'] );
        $this->assertSame( self::URL . '#webpage', $article['isPartOf']['@id'] );
        $this->assertSame( 'https://example.test/#organization', $article['publisher']['@id'] );

        $this->assertSame( 'Getting started', $graph['BreadcrumbList']['itemListElement'][1]['name'] );

        // Every reference names a node of the graph.
        $ids = array_column( $graph, '@id' );
        $this->assertSame( count( $ids ), count( array_unique( $ids ) ) );
        foreach ( $graph as $entity ) {
            foreach ( array( 'isPartOf', 'publisher' ) as $property ) {
                if ( isset( $entity[ $property ]['@id'] ) ) {
                    $this->assertContains( $entity[ $property ]['@id'], $ids );
                }
            }
        }
    }

    /**
     * The article type follows the default article type setting.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_article_type_follows_setting(): void {
        $this->stub_plugin( true, array( 'default_article_type' => 'NewsArticle' ) );

        $graph = $this->graph( $this->render() );

        $this->assertArrayHasKey( 'NewsArticle', $graph );
        $this->assertArrayNotHasKey( 'TechArticle', $graph );
        $this->assert_admin_agrees( 'NewsArticle', 'NewsArticle' );
    }

    /**
     * The article is a TechArticle with the Rich Snippet module off too.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_article_is_tech_article_without_rich_snippet(): void {
        $this->stub_plugin( true, array(), 'BlogPosting', false );

        $graph = $this->graph( $this->render() );

        $this->assertArrayHasKey( 'TechArticle', $graph );
        $this->assertArrayNotHasKey( 'BlogPosting', $graph );
        $this->assert_admin_agrees( 'TechArticle', 'TechArticle' );
    }

    /**
     * A schema type picked on the post wins over the module default.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_schema_type_wins(): void {
        $this->stub_plugin( true, array(), 'BlogPosting' );

        $graph = $this->graph( $this->render() );

        $this->assertArrayHasKey( 'BlogPosting', $graph );
        $this->assertArrayNotHasKey( 'TechArticle', $graph );
        $this->assertSame( 'BlogPosting', SchemaTypeLabel::for_post( 9 ) );
    }

    /**
     * A post that turns schema off gets no article node.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_schema_none_skips_article(): void {
        $this->stub_plugin( true, array(), 'none' );

        $graph = $this->graph( $this->render() );

        $this->assertArrayNotHasKey( 'TechArticle', $graph );
        $this->assertArrayNotHasKey( 'Article', $graph );
        $this->assertSame( 'None', SchemaTypeLabel::for_post( 9 ) );
    }

    /**
     * Nothing knowledge base specific is printed when the module is off or Licensio KB inactive.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_module_off_adds_nothing(): void {
        $this->stub_plugin( false );

        $graph = $this->graph( $this->render() );

        $this->assertArrayNotHasKey( 'TechArticle', $graph );
    }

    /**
     * Nothing knowledge base specific is printed when the schema setting is off.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schema_setting_off_adds_nothing(): void {
        $this->stub_plugin( true, array( 'enable_schema' => false ) );

        $graph = $this->graph( $this->render() );

        $this->assertArrayNotHasKey( 'TechArticle', $graph );

        // The article falls back to the Rich Snippet module's default type, as any other post.
        $this->assertArrayHasKey( 'Article', $graph );
        $this->assert_admin_agrees( 'Article', 'Article' );
    }

    /**
     * Licensio KB inactive leaves the module off even when it is switched on.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_kb_inactive_adds_nothing(): void {
        $this->stub_plugin( true );
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, null );

        $graph = $this->graph( $this->render() );

        $this->assertFalse( function_exists( 'licensio_kb' ) );
        $this->assertArrayNotHasKey( 'TechArticle', $graph );
    }
}
