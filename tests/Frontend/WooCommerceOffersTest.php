<?php
/**
 * Tests for the Offer markup in the WooCommerce Product schema.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use StatuteSeo\Frontend\WooCommerce;
use WC_Product_Variable;

/**
 * Offer markup in the WooCommerce Product schema.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class WooCommerceOffersTest extends TestCase {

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
        Functions\when( 'get_option' )->justReturn( array() );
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
     * A variable product lists one Offer per purchasable variation instead of an AggregateOffer.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_variable_product_gets_an_offer_per_variation(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            eval( 'class WooCommerce {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines the WooCommerce class the product lookup checks for.
        }
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'ZAR' );

        $variations = array(
            11 => new WooCommerceProductStub( 'variation', '10', 'instock', 'SHIRT-S', 'https://example.com/shirt/?attribute_size=s' ),
            12 => new WooCommerceProductStub( 'variation', '12.5', 'outofstock', 'SHIRT-L', 'https://example.com/shirt/?attribute_size=l' ),
            13 => new WooCommerceProductStub( 'variation', '', 'instock', 'SHIRT-XL', 'https://example.com/shirt/?attribute_size=xl' ),
        );
        Functions\when( 'wc_get_product' )->alias(
            function ( $id ) use ( $variations ) {
                return $variations[ $id ] ?? false;
            }
        );

        $parent = new WooCommerceVariableProductStub( 'variable', array( 11, 12, 13 ) );

        $method = new ReflectionMethod( WooCommerce::class, 'build_offers_schema' );
        $method->setAccessible( true );
        $offers = $method->invoke( new WooCommerce(), $parent, 'https://example.com/shirt/' );

        $this->assertSame(
            array(
                array(
                    '@type'         => 'Offer',
                    'price'         => 10.0,
                    'priceCurrency' => 'ZAR',
                    'availability'  => 'https://schema.org/InStock',
                    'url'           => 'https://example.com/shirt/?attribute_size=s',
                    'sku'           => 'SHIRT-S',
                ),
                array(
                    '@type'         => 'Offer',
                    'price'         => 12.5,
                    'priceCurrency' => 'ZAR',
                    'availability'  => 'https://schema.org/OutOfStock',
                    'url'           => 'https://example.com/shirt/?attribute_size=l',
                    'sku'           => 'SHIRT-L',
                ),
            ),
            $offers
        );
    }

    /**
     * A product type built on the variable product, such as a variable subscription, also gets an Offer per variation.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_variable_subscription_gets_an_offer_per_variation(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            eval( 'class WooCommerce {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines the WooCommerce class the product lookup checks for.
        }
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'ZAR' );

        $variation = new WooCommerceProductStub( 'subscription_variation', '20', 'instock', '', 'https://example.com/box/?attribute_plan=monthly' );
        Functions\when( 'wc_get_product' )->alias(
            function ( $id ) use ( $variation ) {
                return 21 === $id ? $variation : false;
            }
        );

        $parent = new WooCommerceVariableProductStub( 'variable-subscription', array( 21 ) );

        $method = new ReflectionMethod( WooCommerce::class, 'build_offers_schema' );
        $method->setAccessible( true );
        $offers = $method->invoke( new WooCommerce(), $parent, 'https://example.com/box/' );

        $this->assertSame(
            array(
                array(
                    '@type'         => 'Offer',
                    'price'         => 20.0,
                    'priceCurrency' => 'ZAR',
                    'availability'  => 'https://schema.org/InStock',
                    'url'           => 'https://example.com/box/?attribute_plan=monthly',
                ),
            ),
            $offers
        );
    }

    /**
     * A simple product keeps a single Offer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_simple_product_gets_a_single_offer(): void {
        Functions\when( 'get_woocommerce_currency' )->justReturn( 'ZAR' );

        $product = new WooCommerceProductStub( 'simple', '99', 'onbackorder', 'MUG', 'https://example.com/mug/' );

        $method = new ReflectionMethod( WooCommerce::class, 'build_offers_schema' );
        $method->setAccessible( true );
        $offer = $method->invoke( new WooCommerce(), $product, 'https://example.com/mug/' );

        $this->assertSame(
            array(
                '@type'         => 'Offer',
                'price'         => 99.0,
                'priceCurrency' => 'ZAR',
                'availability'  => 'https://schema.org/BackOrder',
                'url'           => 'https://example.com/mug/',
            ),
            $offer
        );
    }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
/**
 * Stand-in for a WooCommerce product or variation.
 *
 * @since 1.0.0
 */
class WooCommerceProductStub {

    /**
     * Child variation IDs of a variable product.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public $children = array();

    /**
     * Product type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $type;

    /**
     * Price as WooCommerce stores it.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $price;

    /**
     * Stock status.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $stock_status;

    /**
     * SKU.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $sku;

    /**
     * Permalink.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $permalink;

    /**
     * Build the stub.
     *
     * @since 1.0.0
     *
     * @param string $type         Product type.
     * @param string $price        Price.
     * @param string $stock_status Stock status.
     * @param string $sku          SKU.
     * @param string $permalink    Permalink.
     */
    public function __construct( string $type, string $price, string $stock_status, string $sku, string $permalink ) {
        $this->type         = $type;
        $this->price        = $price;
        $this->stock_status = $stock_status;
        $this->sku          = $sku;
        $this->permalink    = $permalink;
    }

    /**
     * Whether the product is of a type.
     *
     * @since 1.0.0
     *
     * @param string $type Type to check.
     *
     * @return bool
     */
    public function is_type( $type ): bool {
        return $type === $this->type;
    }

    /**
     * Child variation IDs.
     *
     * @since 1.0.0
     *
     * @return int[]
     */
    public function get_children(): array {
        return $this->children;
    }

    /**
     * Whether the product can be bought, which needs a price.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_purchasable(): bool {
        return '' !== $this->price;
    }

    /**
     * Price.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_price(): string {
        return $this->price;
    }

    /**
     * Stock status.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_stock_status(): string {
        return $this->stock_status;
    }

    /**
     * SKU.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_sku(): string {
        return $this->sku;
    }

    /**
     * Permalink.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_permalink(): string {
        return $this->permalink;
    }
}

/**
 * Stand-in for a variable product, or a type built on it.
 *
 * @since 1.0.0
 */
class WooCommerceVariableProductStub extends WC_Product_Variable {

    /**
     * Product type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $type;

    /**
     * Child variation IDs.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private $children;

    /**
     * Build the stub.
     *
     * @since 1.0.0
     *
     * @param string $type     Product type.
     * @param int[]  $children Child variation IDs.
     */
    public function __construct( string $type, array $children ) {
        $this->type     = $type;
        $this->children = $children;
    }

    /**
     * Whether the product is of a type.
     *
     * @since 1.0.0
     *
     * @param string $type Type to check.
     *
     * @return bool
     */
    public function is_type( $type ): bool {
        return $type === $this->type;
    }

    /**
     * Child variation IDs.
     *
     * @since 1.0.0
     *
     * @param string $context What the value is for.
     *
     * @return int[]
     */
    public function get_children( $context = 'view' ): array {
        return $this->children;
    }
}
