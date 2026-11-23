<?php
/**
 * Tests for the ItemList of products on the shop and product archives.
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
use StatuteSeo\Frontend\WooCommerce;
use stdClass;
use WC_Product_Variable;
use WP_Post;

/**
 * Each listed Product carries an image, an offer and its rating, so it is a
 * valid Product item: Google requires one of offers, review or
 * aggregateRating on a Product, and carousel items need an image.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class ProductListSchemaTest extends TestCase {

    /**
     * Set up Brain\Monkey and a shop request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        ( new ReflectionProperty( WooCommerce::class, 'enabled' ) )->setValue( null, true );

        $schema_output = Mockery::mock( 'alias:\StatuteSeo\Frontend\SchemaOutput' );
        $schema_output->shouldReceive( 'plain_text' )->andReturnUsing(
            static function ( $text ) {
                return $text;
            }
        );

        Functions\when( 'is_shop' )->justReturn( true );
        Functions\when( 'wc_get_page_permalink' )->justReturn( 'https://example.test/shop/' );
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'EUR' );
        Functions\when( 'get_permalink' )->alias(
            static function ( $post_id ) {
                return 'https://example.test/product/' . $post_id . '/';
            }
        );
        Functions\when( 'update_post_thumbnail_cache' )->justReturn( null );
        Functions\when( 'wp_get_attachment_url' )->alias(
            static function ( $attachment_id ) {
                return 'https://example.test/img/' . $attachment_id . '.jpg';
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
        unset( $GLOBALS['wp_query'] );
        parent::tearDown();
    }

    /**
     * Build a product stand-in.
     *
     * A `type` of `variable` gives a variable product stand-in.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Getter values keyed by method name.
     *
     * @return object Product stand-in.
     */
    private function product( array $values ) {
        if ( 'variable' === ( $values['type'] ?? '' ) ) {
            return $this->variable_product( $values );
        }

        return new class( $values ) {

            /**
             * Getter values keyed by method name.
             *
             * @var array<string, mixed>
             */
            private $values;

            /**
             * Store the getter values.
             *
             * @since 1.0.0
             *
             * @param array<string, mixed> $values Getter values keyed by method name.
             */
            public function __construct( array $values ) {
                $this->values = $values;
            }

            /**
             * Whether the product is of the given type.
             *
             * @since 1.0.0
             *
             * @param string $type Product type.
             *
             * @return bool
             */
            public function is_type( $type ) {
                return ( $this->values['type'] ?? 'simple' ) === $type;
            }

            /**
             * Any other getter returns its stored value, or an empty string.
             *
             * @since 1.0.0
             *
             * @param string $name      Method name.
             * @param array  $arguments Arguments.
             *
             * @return mixed
             */
            public function __call( $name, $arguments ) {
                return $this->values[ $name ] ?? '';
            }
        };
    }

    /**
     * Build a variable product stand-in.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Getter values keyed by method name.
     *
     * @return WC_Product_Variable Variable product stand-in.
     */
    private function variable_product( array $values ): WC_Product_Variable {
        return new class( $values ) extends WC_Product_Variable {

            /**
             * Getter values keyed by method name.
             *
             * @var array<string, mixed>
             */
            private $values;

            /**
             * Store the getter values.
             *
             * @since 1.0.0
             *
             * @param array<string, mixed> $values Getter values keyed by method name.
             */
            public function __construct( array $values ) {
                $this->values = $values;
            }

            /**
             * Prices of the purchasable variations, keyed by variation ID.
             *
             * @since 1.0.0
             *
             * @param bool $for_display Whether the prices are for display.
             *
             * @return array<string, array<int, string>>
             */
            public function get_variation_prices( $for_display = false ) {
                return array( 'price' => $this->values['variation_prices'] ?? array() );
            }

            /**
             * Any other getter returns its stored value, or an empty string.
             *
             * @since 1.0.0
             *
             * @param string $name      Method name.
             * @param array  $arguments Arguments.
             *
             * @return mixed
             */
            public function __call( $name, $arguments ) {
                return $this->values[ $name ] ?? '';
            }
        };
    }

    /**
     * Build the shop ItemList from the given products, keyed by post ID.
     *
     * @since 1.0.0
     *
     * @param array<int, object> $products Product stand-ins keyed by post ID.
     *
     * @return array ItemList entity.
     */
    private function build_list( array $products ): array {
        $posts = array();
        foreach ( array_keys( $products ) as $id ) {
            $post             = new WP_Post( new stdClass() );
            $post->ID         = $id;
            $post->post_type  = 'product';
            $post->post_title = 'Product ' . $id;
            $posts[]          = $post;
        }
        $GLOBALS['wp_query'] = (object) array( 'posts' => $posts ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated test process stands in for the main query.

        $cache = new ReflectionProperty( WooCommerce::class, 'product_cache' );
        $cache->setAccessible( true );
        $cache->setValue( null, $products );

        $method = new ReflectionMethod( WooCommerce::class, 'build_product_list_schema' );
        $method->setAccessible( true );

        return $method->invoke( new WooCommerce() );
    }

    /**
     * A simple product lists its image, Offer and rating.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_simple_product_item_has_image_offer_and_rating(): void {
        $list = $this->build_list(
            array(
                11 => $this->product(
                    array(
                        'get_price'          => '9.50',
                        'get_stock_status'   => 'outofstock',
                        'get_image_id'       => 5,
                        'get_review_count'   => 2,
                        'get_average_rating' => '4.5',
                    )
                ),
            )
        );

        $this->assertSame(
            array(
                '@type'           => 'Product',
                'name'            => 'Product 11',
                'url'             => 'https://example.test/product/11/',
                'image'           => 'https://example.test/img/5.jpg',
                'offers'          => array(
                    '@type'         => 'Offer',
                    'price'         => 9.5,
                    'priceCurrency' => 'EUR',
                    'availability'  => 'https://schema.org/OutOfStock',
                    'url'           => 'https://example.test/product/11/',
                ),
                'aggregateRating' => array(
                    '@type'       => 'AggregateRating',
                    'ratingValue' => 4.5,
                    'reviewCount' => 2,
                ),
            ),
            $list['itemListElement'][0]['item']
        );
        $this->assertSame( 'https://example.test/shop/#productlist', $list['@id'] );
    }

    /**
     * A variable product lists the range and number of its variation prices.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_variable_product_item_has_aggregate_offer(): void {
        $list = $this->build_list(
            array(
                12 => $this->product(
                    array(
                        'type'             => 'variable',
                        'get_price'        => '5',
                        'variation_prices' => array(
                            21 => '5',
                            22 => '6',
                            23 => '8.25',
                        ),
                    )
                ),
            )
        );

        $item = $list['itemListElement'][0]['item'];

        $this->assertSame(
            array(
                '@type'         => 'AggregateOffer',
                'lowPrice'      => 5.0,
                'highPrice'     => 8.25,
                'offerCount'    => 3,
                'priceCurrency' => 'EUR',
            ),
            $item['offers']
        );
        $this->assertArrayNotHasKey( 'aggregateRating', $item );
        $this->assertArrayNotHasKey( 'image', $item );
    }

    /**
     * A product without a price gets no offer rather than a zero price.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_without_price_has_no_offer(): void {
        $list = $this->build_list( array( 13 => $this->product( array() ) ) );

        $this->assertArrayNotHasKey( 'offers', $list['itemListElement'][0]['item'] );
    }

    /**
     * A variable product without purchasable variations gets no offer.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_variable_product_without_prices_has_no_offer(): void {
        $list = $this->build_list( array( 14 => $this->product( array( 'type' => 'variable' ) ) ) );

        $this->assertArrayNotHasKey( 'offers', $list['itemListElement'][0]['item'] );
    }

    /**
     * No rating is listed while the store has review ratings turned off.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_rating_is_left_out_while_review_ratings_are_off(): void {
        Functions\when( 'wc_review_ratings_enabled' )->justReturn( false );

        $list = $this->build_list(
            array(
                11 => $this->product(
                    array(
                        'get_price'          => '9.50',
                        'get_review_count'   => 2,
                        'get_average_rating' => '4.5',
                    )
                ),
            )
        );

        $this->assertArrayNotHasKey( 'aggregateRating', $list['itemListElement'][0]['item'] );
    }
}
