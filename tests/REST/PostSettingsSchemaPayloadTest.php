<?php
/**
 * Tests for the schema data the drawer gets for a post.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\REST\PostSettingsController;
use WP_Post;
use WP_REST_Request;

/**
 * The drawer's Schema tab names the default type from the payload and only
 * offers a pick while it is output, so the payload must carry the type the
 * front end prints for a post with no type of its own, and say whether a
 * picked type is output. Opening the drawer never fills the saved type.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\PostSettingsController
 */
class PostSettingsSchemaPayloadTest extends TestCase {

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
     * Load the drawer payload for a post with no schema type of its own.
     *
     * @since 1.0.0
     *
     * @param string $post_type    Post type of the post.
     * @param bool   $rich_snippet Whether the Rich Snippet module is on.
     *
     * @return array<string, mixed> Response data.
     */
    private function payload( string $post_type, bool $rich_snippet ): array {
        $is_kb = LicensioKb::POST_TYPE === $post_type;
        ( new ReflectionProperty( LicensioKb::class, 'enabled' ) )->setValue( null, $is_kb );

        $post             = new WP_Post();
        $post->ID         = 9;
        $post->post_type  = $post_type;
        $post->post_title = 'Hello';

        Functions\when( 'get_post' )->justReturn( $post );
        Functions\when( 'get_post_type' )->justReturn( $post_type );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_post_thumbnail_id' )->justReturn( 0 );
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/hello/' );
        Functions\when( 'get_post_type_object' )->alias(
            static function ( $type ) {
                $singular = array(
                    LicensioKb::POST_TYPE => 'Article',
                    'page'                => 'Page',
                );

                return (object) array( 'labels' => (object) array( 'singular_name' => $singular[ $type ] ?? 'Post' ) );
            }
        );
        Functions\when( 'is_object_in_taxonomy' )->justReturn( false );
        // The complex type builders run to find the types that print nothing.
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'esc_url' )->returnArg();
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_the_title' )->justReturn( 'Hello' );
        Functions\when( 'wp_get_attachment_url' )->justReturn( '' );

        Mockery::mock( 'alias:\StatuteSeo\Settings' )->shouldReceive( 'get' )->andReturnUsing(
            static function ( $group, $key, $default_value ) {
                return 'rich_snippet' === $group && 'default_article_type' === $key ? 'BlogPosting' : $default_value;
            }
        );
        Mockery::mock( 'alias:\StatuteSeo\Services\ModuleRegistry' )->shouldReceive( 'is_enabled' )->andReturnUsing(
            static function ( $module ) use ( $rich_snippet ) {
                return 'rich-snippet' === $module ? $rich_snippet : false;
            }
        );
        $titles = Mockery::mock( 'alias:\StatuteSeo\Utils\TitleTemplate' );
        $titles->shouldReceive( 'resolve_title', 'resolve_description', 'get_title_template', 'get_description_template' )->andReturn( '' );

        $request = new WP_REST_Request();
        $request->set_param( 'id', 9 );

        return ( new PostSettingsController() )->get_settings( $request )->data;
    }

    /**
     * Post types and module states with the default type and editable flag the drawer gets.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool, 2: string, 3: bool}> Post type, Rich Snippet on, default type, editable.
     */
    public static function cases(): array {
        return array(
            'KB article, Rich Snippet on'  => array( LicensioKb::POST_TYPE, true, 'TechArticle', true ),
            'KB article, Rich Snippet off' => array( LicensioKb::POST_TYPE, false, 'TechArticle', false ),
            'post, Rich Snippet on'        => array( 'post', true, 'BlogPosting', true ),
            'post, Rich Snippet off'       => array( 'post', false, 'Article', false ),
            'page, Rich Snippet on'        => array( 'page', true, 'BlogPosting', true ),
            'page, Rich Snippet off'       => array( 'page', false, '', false ),
            'product'                      => array( 'product', true, '', true ),
        );
    }

    /**
     * The payload names the type the front end prints and whether a picked type is output.
     *
     * @dataProvider cases
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @param string $post_type    Post type of the post.
     * @param bool   $rich_snippet Whether the Rich Snippet module is on.
     * @param string $default_type Default type the drawer gets.
     * @param bool   $editable     Whether a picked type is output.
     *
     * @return void
     */
    public function test_payload_carries_default_type_and_editable_flag( string $post_type, bool $rich_snippet, string $default_type, bool $editable ): void {
        $data = $this->payload( $post_type, $rich_snippet );

        $this->assertSame( $default_type, $data['defaults']['_statute_seo_schema_type'] );
        $this->assertSame( $editable, $data['schema_type_editable'] );
        $this->assertSame( '', $data['fields']['_statute_seo_schema_type'], 'Opening the drawer keeps the saved type empty.' );
    }

    /**
     * The payload lists the complex types printed next to a plain Article only for posts.
     *
     * Posts keep the core Article next to a complex type such as Course, so
     * the drawer preview shows both; knowledge base articles and pages print
     * the complex type alone.
     *
     * @dataProvider beside_article_cases
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type of the post.
     * @param bool   $beside    Whether complex types print next to an Article.
     *
     * @return void
     */
    public function test_payload_lists_complex_types_printed_beside_an_article( string $post_type, bool $beside ): void {
        $types = $this->payload( $post_type, true )['schema_types_beside_article'];

        if ( $beside ) {
            $this->assertContains( 'Course', $types );
            $this->assertContains( 'Recipe', $types );
            $this->assertNotContains( 'Article', $types );
        } else {
            $this->assertSame( array(), $types );
        }
    }

    /**
     * A post without FAQ questions prints no FAQPage, so the payload lists FAQ
     * as printing nothing, while types that always print are not listed.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_payload_lists_faq_without_questions_as_printing_nothing(): void {
        $types = $this->payload( 'post', true )['schema_types_printing_nothing'];

        $this->assertContains( 'FAQ', $types );
        $this->assertNotContains( 'Course', $types );
        $this->assertNotContains( 'Recipe', $types );
    }

    /**
     * The payload names the post by its post type's singular label, which the drawer header shows.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_payload_carries_the_post_type_label(): void {
        $this->assertSame( 'Article', $this->payload( LicensioKb::POST_TYPE, true )['type_label'] );
    }

    /**
     * Post types with whether the front end prints complex types next to an Article.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: bool}> Post type, printed beside an Article.
     */
    public static function beside_article_cases(): array {
        return array(
            'post'       => array( 'post', true ),
            'page'       => array( 'page', false ),
            'KB article' => array( LicensioKb::POST_TYPE, false ),
        );
    }
}
