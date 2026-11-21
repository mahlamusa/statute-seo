<?php
/**
 * Tests for the product brand, GTIN and MPN.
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
use StatuteSeo\Admin\ProductSchemaFields;
use StatuteSeo\Frontend\WooCommerce;
use stdClass;
use WP_Post;

/**
 * Brand and MPN are set in the product Inventory tab and the GTIN comes from
 * WooCommerce's own field; the Product schema prints all three.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\ProductSchemaFields
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class ProductIdentifiersTest extends TestCase {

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
     * Tear down Brain\Monkey, Mockery and the posted data.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $_POST = array();
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Posted brand and MPN are saved and an emptied field is removed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_save_fields_stores_brand_and_removes_empty_mpn(): void {
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( 'wc_clean' )->alias( 'trim' );

        $_POST = array(
            '_statute_seo_brand' => ' Acme ',
            '_statute_seo_mpn'   => '',
        );

        $product = Mockery::mock();
        $product->shouldReceive( 'update_meta_data' )->once()->with( '_statute_seo_brand', 'Acme' );
        $product->shouldReceive( 'delete_meta_data' )->once()->with( '_statute_seo_mpn' );

        ( new ProductSchemaFields() )->save_fields( $product );

        $this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );
    }

    /**
     * The fields are added below the SKU and saved with the product.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_on_the_product_data_panel(): void {
        ( new ProductSchemaFields() )->register_hooks();

        $this->assertNotFalse( has_action( 'woocommerce_product_options_sku', ProductSchemaFields::class . '->render_fields()' ) );
        $this->assertNotFalse( has_action( 'woocommerce_admin_process_product_object', ProductSchemaFields::class . '->save_fields()' ) );
    }

    /**
     * The Product schema prints the brand, WooCommerce's GTIN and the MPN.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_schema_prints_brand_gtin_and_mpn(): void {
        $product = new class() {

            /**
             * Product name.
             *
             * @return string
             */
            public function get_name() {
                return 'Mug';
            }

            /**
             * GTIN from WooCommerce's own field.
             *
             * @return string
             */
            public function get_global_unique_id() {
                return '0012345678905';
            }

            /**
             * Any other product getter returns an empty value.
             *
             * @param string $name      Method name.
             * @param array  $arguments Arguments.
             *
             * @return mixed
             */
            public function __call( $name, $arguments ) {
                return 'get_gallery_image_ids' === $name ? array() : '';
            }
        };

        $cache = new ReflectionProperty( WooCommerce::class, 'product_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, array( 11 => $product ) );

        $schema_output = Mockery::mock( 'alias:\StatuteSeo\Frontend\SchemaOutput' );
        $schema_output->shouldReceive( 'plain_text' )->andReturnUsing(
            static function ( $text ) {
                return $text;
            }
        );

        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/mug/' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_post_meta' )->alias(
            static function ( $post_id, $key ) {
                $meta = array(
                    '_statute_seo_brand' => 'Acme',
                    '_statute_seo_mpn'   => 'MUG-1',
                );
                return $meta[ $key ] ?? '';
            }
        );

        $post     = new WP_Post( new stdClass() );
        $post->ID = 11;

        Functions\when( 'get_woocommerce_currency' )->justReturn( 'USD' );

        $method = new ReflectionMethod( WooCommerce::class, 'build_product_schema' );
        $method->setAccessible( true );

        $schema = $method->invoke( new WooCommerce(), $post );

        $this->assertSame( 'Acme', $schema['brand']['name'] );
        $this->assertSame( '0012345678905', $schema['gtin'] );
        $this->assertSame( 'MUG-1', $schema['mpn'] );
    }

    /**
     * A password protected product gets no description from its short
     * description or excerpt, and no review text; the rating numbers stay.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_protected_product_schema_has_no_description(): void {
        $product = new class() {

            /**
             * Product name.
             *
             * @since 1.0.0
             *
             * @return string
             */
            public function get_name() {
                return 'Mug';
            }

            /**
             * Short description of the product.
             *
             * @since 1.0.0
             *
             * @return string
             */
            public function get_short_description() {
                return 'Secret short description';
            }

            /**
             * Number of reviews.
             *
             * @since 1.0.0
             *
             * @return int
             */
            public function get_review_count() {
                return 2;
            }

            /**
             * Average review rating.
             *
             * @since 1.0.0
             *
             * @return string
             */
            public function get_average_rating() {
                return '4.5';
            }

            /**
             * Any other product getter returns an empty value.
             *
             * @since 1.0.0
             *
             * @param string $name      Method name.
             * @param array  $arguments Arguments.
             *
             * @return mixed
             */
            public function __call( $name, $arguments ) {
                return 'get_gallery_image_ids' === $name ? array() : '';
            }
        };

        $cache = new ReflectionProperty( WooCommerce::class, 'product_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, array( 11 => $product ) );

        $schema_output = Mockery::mock( 'alias:\StatuteSeo\Frontend\SchemaOutput' );
        $schema_output->shouldReceive( 'plain_text' )->andReturnUsing(
            static function ( $text ) {
                return $text;
            }
        );

        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/mug/' );
        Functions\when( 'wp_strip_all_tags' )->returnArg();
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'USD' );
        Functions\when( 'taxonomy_exists' )->justReturn( false );
        Functions\expect( 'get_comments' )->never();

        $post                = new WP_Post( new stdClass() );
        $post->ID            = 11;
        $post->post_excerpt  = 'Secret excerpt';
        $post->post_password = 'secret';

        $method = new ReflectionMethod( WooCommerce::class, 'build_product_schema' );
        $method->setAccessible( true );

        $schema = $method->invoke( new WooCommerce(), $post );

        $this->assertArrayNotHasKey( 'description', $schema );
        $this->assertArrayNotHasKey( 'review', $schema );
        $this->assertSame( 2, $schema['aggregateRating']['reviewCount'] );
        $this->assertSame( 'Mug', $schema['name'] );
    }

    /**
     * The Brand field wins over the WooCommerce Brands term.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_brand_field_wins_over_the_brands_term(): void {
        Functions\when( 'get_post_meta' )->justReturn( 'Acme' );
        Functions\expect( 'get_the_terms' )->never();

        $this->assertSame( 'Acme', WooCommerce::get_brand( 11 ) );
    }

    /**
     * Without a Brand field the first WooCommerce Brands term is used.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_brand_falls_back_to_the_brands_term(): void {
        $term       = new stdClass();
        $term->name = 'Globex';

        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'taxonomy_exists' )->alias(
            static function ( $taxonomy ) {
                return 'product_brand' === $taxonomy;
            }
        );
        Functions\expect( 'get_the_terms' )->once()->with( 11, 'product_brand' )->andReturn( array( $term ) );

        $this->assertSame( 'Globex', WooCommerce::get_brand( 11 ) );
    }

    /**
     * Without a Brand field or the Brands taxonomy there is no brand.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_brand_without_field_or_brands_taxonomy(): void {
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'taxonomy_exists' )->justReturn( false );
        Functions\expect( 'get_the_terms' )->never();

        $this->assertSame( '', WooCommerce::get_brand( 11 ) );
    }

    /**
     * A product with no brand terms has no brand.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_brand_when_the_product_has_no_brands_term(): void {
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'taxonomy_exists' )->justReturn( true );
        Functions\when( 'get_the_terms' )->justReturn( false );

        $this->assertSame( '', WooCommerce::get_brand( 11 ) );
    }
}
