<?php
/**
 * Tests for SchemaTypeLabel.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\SchemaTypeLabel;

/**
 * Covers the schema type shown in the posts list SEO Details column.
 *
 * @covers \StatuteSeo\Admin\SchemaTypeLabel
 */
class SchemaTypeLabelTest extends TestCase {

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
        Functions\when( '__' )->returnArg();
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
     * Stub the post type and the modules the label depends on.
     *
     * @since 1.0.0
     *
     * @param string $post_type      Post type of the post.
     * @param bool   $rich_snippets  Whether the Rich Snippets module is on.
     * @param string $schema_type    Schema type RichSnippet resolves for the post.
     * @param bool   $woocommerce    Whether the WooCommerce module is on.
     *
     * @return void
     */
    private function stub( string $post_type, bool $rich_snippets, string $schema_type = 'Article', bool $woocommerce = false ): void {
        Functions\when( 'get_post_type' )->justReturn( $post_type );

        $rich_snippet = Mockery::mock( 'alias:\StatuteSeo\Frontend\RichSnippet' );
        $rich_snippet->shouldReceive( 'is_module_enabled' )->andReturn( $rich_snippets );
        $rich_snippet->shouldReceive( 'get_schema_type' )->andReturn( $schema_type );
        $rich_snippet->shouldReceive( 'get_schema_types' )->andReturn(
            array(
                'none'        => 'None',
                'Article'     => 'Article',
                'BlogPosting' => 'BlogPosting',
                'Recipe'      => 'Recipe',
            )
        );

        $woo = Mockery::mock( 'alias:\StatuteSeo\Frontend\WooCommerce' );
        $woo->shouldReceive( 'is_module_enabled' )->andReturn( $woocommerce );
    }

    /**
     * The label is the type picked for the post, not a fixed Article.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_label_is_the_post_schema_type(): void {
        $this->stub( 'post', true, 'Recipe' );

        $this->assertSame( 'Recipe', SchemaTypeLabel::for_post( 5 ) );
    }

    /**
     * A post set to no schema shows None.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_without_schema_shows_none(): void {
        $this->stub( 'page', true, 'none' );

        $this->assertSame( 'None', SchemaTypeLabel::for_post( 5 ) );
    }

    /**
     * With the Rich Snippets module off, the label is the type the resolver gives, as the front end prints it.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rich_snippets_module_off_shows_the_resolved_type(): void {
        $this->stub( 'post', false, 'Article' );

        $this->assertSame( 'Article', SchemaTypeLabel::for_post( 5 ) );
    }

    /**
     * WooCommerce products show the Product schema the WooCommerce module outputs.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_with_woocommerce_module_shows_product(): void {
        $this->stub( 'product', true, 'none', true );

        $this->assertSame( 'Product', SchemaTypeLabel::for_post( 5 ) );
    }
}
