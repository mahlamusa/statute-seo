<?php
/**
 * Tests that the article type of posts and pages matches the resolver.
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
 * The drawer names the default type from RichSnippet::get_default_schema_type(),
 * so for a post or page with no type of its own the front end must print the
 * article type that resolver gives, with the Rich Snippet module on and off.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\SchemaOutput
 * @covers \StatuteSeo\Frontend\RichSnippet
 */
class ArticleSchemaTypeTest extends TestCase {

    /**
     * Article types the graph can hold.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' );

    /**
     * Set up Brain\Monkey and the shared WordPress stubs.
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
        Functions\when( 'is_singular' )->justReturn( true );
        Functions\when( 'get_queried_object_id' )->justReturn( 9 );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site' );
        Functions\when( 'get_option' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/hello/' );
        Functions\when( 'wp_get_canonical_url' )->justReturn( 'https://example.test/hello/' );
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'get_the_date' )->justReturn( '2026-11-01T00:00:00+00:00' );
        Functions\when( 'get_the_modified_date' )->justReturn( '2026-11-02T00:00:00+00:00' );
        Functions\when( 'get_the_author_meta' )->justReturn( 'Ann' );
        Functions\when( 'get_author_posts_url' )->justReturn( 'https://example.test/author/ann/' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_post_meta' )->justReturn( '' );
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
     * Stub a singular request for a post of the given type with no schema type of its own.
     *
     * @since 1.0.0
     *
     * @param string $post_type    Post type of the queried post.
     * @param bool   $rich_snippet Whether the Rich Snippet module is on.
     *
     * @return void
     */
    private function stub_request( string $post_type, bool $rich_snippet ): void {
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, false );

        $post            = new WP_Post();
        $post->ID        = 9;
        $post->post_type = $post_type;

        Functions\when( 'get_queried_object' )->justReturn( $post );
        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_type' )->justReturn( $post_type );

        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                if ( 'knowledgegraph_type' === $key ) {
                    return 'organization';
                }
                if ( 'rich_snippet' === $group && 'default_article_type' === $key ) {
                    return 'BlogPosting';
                }
                return $default_value;
            }
        );

        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturnUsing(
            static function ( $module ) use ( $rich_snippet ) {
                return 'rich-snippet' === $module ? $rich_snippet : false;
            }
        );

        Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' )->shouldReceive( 'build_items' )->andReturn( array() );
        Mockery::mock( 'alias:\StatuteSeo\Frontend\WebStories' )->shouldReceive( 'is_web_story_post' )->andReturn( false );
    }

    /**
     * The article type printed in the graph, or `none` when it has no article node.
     *
     * @since 1.0.0
     *
     * @return string Article type.
     */
    private function printed_article_type(): string {
        ob_start();
        ( new SchemaOutput() )->output_schema();
        $html = (string) ob_get_clean();

        $this->assertSame( 1, preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $match ) );
        $data = json_decode( $match[1], true );
        $this->assertIsArray( $data );

        foreach ( $data['@graph'] as $entity ) {
            if ( in_array( $entity['@type'], self::ARTICLE_TYPES, true ) ) {
                return $entity['@type'];
            }
        }
        return 'none';
    }

    /**
     * Post types and module states with the article type printed for them.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool, 2: string}> Post type, Rich Snippet on, printed type.
     */
    public static function cases(): array {
        return array(
            'post, Rich Snippet on'  => array( 'post', true, 'BlogPosting' ),
            'post, Rich Snippet off' => array( 'post', false, 'Article' ),
            'page, Rich Snippet on'  => array( 'page', true, 'BlogPosting' ),
            'page, Rich Snippet off' => array( 'page', false, 'none' ),
        );
    }

    /**
     * The front end prints the default type the resolver gives the drawer and the posts list column.
     *
     * @dataProvider cases
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @param string $post_type    Post type of the queried post.
     * @param bool   $rich_snippet Whether the Rich Snippet module is on.
     * @param string $printed      Article type the front end prints.
     *
     * @return void
     */
    public function test_front_end_prints_the_default_type( string $post_type, bool $rich_snippet, string $printed ): void {
        $this->stub_request( $post_type, $rich_snippet );

        $this->assertSame( $printed, $this->printed_article_type() );
        $this->assertSame( $printed, RichSnippet::get_default_schema_type( 9 ) );
        $this->assertSame( 'none' === $printed ? 'None' : $printed, SchemaTypeLabel::for_post( 9 ) );
    }
}
