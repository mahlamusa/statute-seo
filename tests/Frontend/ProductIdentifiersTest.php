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
}
