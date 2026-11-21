<?php
/**
 * Tests for the AI image context.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use Mockery;
use StatuteSeo\Writing\ImageContextBuilder;
use StatuteSeo\Writing\ProductContext;
use WP_Post;

/**
 * Covers the context built from the browser fields and the saved post.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Writing\ImageContextBuilder
 */
class ImageContextBuilderTest extends WritingTestCase {

    /**
     * Posts get_post() finds, by ID.
     *
     * @since 1.0.0
     *
     * @var array<int, object>
     */
    private array $posts = array();

    /**
     * Post meta, by post ID and key.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Mocked product facts reader.
     *
     * @since 1.0.0
     *
     * @var \Mockery\MockInterface
     */
    private $products;

    /**
     * Set up the post stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->posts    = array();
        $this->meta     = array();
        $this->products = Mockery::mock( ProductContext::class );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ $id ] ?? null;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $post_id ][ $key ] ?? '';
            }
        );
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return strip_tags( (string) $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
            }
        );
        Functions\when( 'strip_shortcodes' )->returnArg();
    }

    /**
     * A saved post.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $fields Fields to change.
     *
     * @return WP_Post Post.
     */
    private function post( array $fields = array() ): WP_Post {
        $post   = new WP_Post();
        $fields = array_merge(
            array(
                'post_status'   => 'publish',
                'post_title'    => 'Understanding Compound Interest',
                'post_excerpt'  => '',
                'post_content'  => '<p>Interest earns interest.</p>',
                'post_type'     => 'post',
                'post_password' => '',
            ),
            $fields
        );
        foreach ( $fields as $key => $value ) {
            $post->$key = $value;
        }

        return $post;
    }

    /**
     * The builder.
     *
     * @since 1.0.0
     *
     * @return ImageContextBuilder Builder.
     */
    private function builder(): ImageContextBuilder {
        return new ImageContextBuilder( $this->products );
    }

    /**
     * Without a post only the cleaned browser fields are used, and empty ones are left out.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_browser_fields_without_a_post(): void {
        $context = $this->builder()->build(
            array(
                'title'         => " <b>Raised</b>\n beds ",
                'focus_keyword' => '',
                'excerpt'       => implode( ' ', array_fill( 0, 130, 'word' ) ),
                'section_text'  => array( 'not text' ),
            ),
            0
        );

        $this->assertSame( array( 'title', 'excerpt' ), array_keys( $context ) );
        $this->assertSame( 'Raised beds', $context['title'] );
        $this->assertSame( 120, count( explode( ' ', $context['excerpt'] ) ) );
    }

    /**
     * The saved post fills what the browser did not send; the browser's values win.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saved_post_fills_the_gaps(): void {
        $this->posts[5] = $this->post( array( 'post_excerpt' => 'A short <em>excerpt</em>.' ) );
        $this->meta[5]  = array( '_statute_seo_focus_keywords' => array( 'compound interest' ) );

        $context = $this->builder()->build( array( 'title' => 'Live title from the editor' ), 5 );

        $this->assertSame(
            array(
                'title'         => 'Live title from the editor',
                'focus_keyword' => 'compound interest',
                'excerpt'       => 'A short excerpt.',
                'post_type'     => 'post',
            ),
            $context
        );
    }

    /**
     * An auto-draft has no title of its own, and a section image gets no article excerpt.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_auto_draft_title_and_section_image(): void {
        $this->posts[6] = $this->post( array( 'post_status' => 'auto-draft' ) );

        $this->assertArrayNotHasKey( 'title', $this->builder()->build( array(), 6 ) );

        $context = $this->builder()->build(
            array(
                'title'           => 'Garden guide',
                'section_heading' => 'How often to water',
                'section_text'    => 'Once a week, deeply.',
            ),
            6
        );
        $this->assertArrayNotHasKey( 'excerpt', $context );
        $this->assertSame( 'How often to water', $context['section_heading'] );
    }

    /**
     * A product gets its name, categories and short description.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_fields(): void {
        $this->posts[7] = $this->post(
            array(
                'post_title' => 'Ceramic Mug',
                'post_type'  => 'product',
            )
        );
        $this->products->shouldReceive( 'for_product' )->with( 7 )->andReturn(
            array(
                'product_name'      => 'Ceramic Mug',
                'product_type'      => 'simple',
                'attributes'        => '',
                'categories'        => 'Kitchen, Gifts',
                'price'             => '',
                'description'       => '',
                'short_description' => 'A hand-thrown mug.',
            )
        );

        $context = $this->builder()->build( array(), 7 );

        $this->assertSame( 'product', $context['post_type'] );
        $this->assertSame(
            array(
                'name'              => 'Ceramic Mug',
                'categories'        => array( 'Kitchen', 'Gifts' ),
                'short_description' => 'A hand-thrown mug.',
            ),
            $context['product']
        );
    }

    /**
     * A password protected post sends no body text: not its excerpt or
     * content, not the excerpt or section heading and text the browser
     * sent, and not a product short description.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_post_sends_no_body_text(): void {
        $this->posts[9] = $this->post(
            array(
                'post_title'    => 'Secret Mug',
                'post_type'     => 'product',
                'post_excerpt'  => 'Secret excerpt.',
                'post_content'  => '<p>Secret body.</p>',
                'post_password' => 'secret',
            )
        );
        $this->products->shouldReceive( 'for_product' )->with( 9 )->andReturn(
            array(
                'product_name'      => 'Secret Mug',
                'product_type'      => 'simple',
                'attributes'        => '',
                'categories'        => 'Kitchen',
                'price'             => '',
                'description'       => '',
                'short_description' => 'Secret short description.',
            )
        );

        $context = $this->builder()->build(
            array(
                'excerpt'         => 'Secret excerpt from the editor.',
                'section_heading' => 'Care',
                'section_text'    => 'Secret section text.',
            ),
            9
        );

        $this->assertArrayNotHasKey( 'excerpt', $context );
        $this->assertArrayNotHasKey( 'section_text', $context );
        $this->assertSame( 'Secret Mug', $context['title'] );
        $this->assertArrayNotHasKey( 'section_heading', $context );
        $this->assertSame(
            array(
                'name'       => 'Secret Mug',
                'categories' => array( 'Kitchen' ),
            ),
            $context['product']
        );

        $whole = $this->builder()->build( array(), 9 );
        $this->assertArrayNotHasKey( 'excerpt', $whole );
        $this->assertStringNotContainsString( 'Secret body', (string) json_encode( $whole ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.
    }

    /**
     * Every field at its limit still fits in the characters Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_largest_context_fits(): void {
        $this->posts[8] = $this->post( array( 'post_type' => 'product' ) );
        $long           = static function ( int $chars ): string {
            return trim( str_repeat( 'abcdefghi ', (int) ceil( $chars / 10 ) ) );
        };
        $this->products->shouldReceive( 'for_product' )->andReturn(
            array(
                'product_name'      => $long( 200 ),
                'product_type'      => 'simple',
                'attributes'        => '',
                'categories'        => implode( ', ', array_fill( 0, 12, $long( 100 ) ) ),
                'price'             => '',
                'description'       => '',
                'short_description' => $long( 600 ),
            )
        );

        $context = $this->builder()->build(
            array(
                'title'           => $long( 255 ),
                'focus_keyword'   => $long( 120 ),
                'excerpt'         => $long( 3000 ),
                'section_heading' => $long( 255 ),
                'section_text'    => $long( 3000 ),
            ),
            8
        );

        $this->assertLessThanOrEqual( ImageContextBuilder::MAX_CHARS, ImageContextBuilder::length( $context ) );
        $this->assertArrayNotHasKey( 'excerpt', $context, 'The excerpt is shortened first.' );
        $this->assertSame( 'product', $context['post_type'] );
        $this->assertNotEmpty( $context['product']['name'] );
        $this->assertLessThanOrEqual( 10, count( $context['product']['categories'] ?? array() ) );
    }
}
