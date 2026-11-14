<?php
/**
 * Tests that WooCommerce's own structured data is suppressed when the module is on.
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
use stdClass;

/**
 * WooCommerce creates its structured data handler on `init`, after Statute SEO
 * registers its hooks on `plugins_loaded`. The footer output must therefore be
 * removed once WooCommerce has finished initialising, not at registration time.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class WooCommerceStructuredDataTest extends TestCase {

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
     * The WooCommerce footer JSON-LD is removed once WooCommerce has initialised.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_footer_structured_data_is_removed_after_woocommerce_init(): void {
        // At plugins_loaded WooCommerce has not created its structured data handler yet.
        $wc                  = new stdClass();
        $wc->structured_data = null;
        Functions\when( 'WC' )->justReturn( $wc );

        $module = new WooCommerce();
        $module->register_hooks();

        // WooCommerce init: the handler is created and hooks its footer output.
        $wc->structured_data = new WooCommerceStructuredDataStub();
        add_action( 'wp_footer', array( $wc->structured_data, 'output_structured_data' ), 10 );

        $this->assertNotFalse( has_action( 'woocommerce_init', array( $module, 'remove_woocommerce_structured_data' ) ) );

        $module->remove_woocommerce_structured_data();

        $this->assertFalse( has_action( 'wp_footer', array( $wc->structured_data, 'output_structured_data' ) ) );
    }

    /**
     * WooCommerce keeps its own structured data when the Product schema setting is off.
     *
     * Statute SEO prints no Product node then, so removing WooCommerce's
     * output would leave the product with no Product markup at all.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_footer_structured_data_is_kept_when_product_schema_is_off(): void {
        Functions\when( 'get_option' )->justReturn( array( 'woocommerce' => array( 'enable_product_schema' => false ) ) );

        $wc                  = new stdClass();
        $wc->structured_data = new WooCommerceStructuredDataStub();
        Functions\when( 'WC' )->justReturn( $wc );
        add_action( 'wp_footer', array( $wc->structured_data, 'output_structured_data' ), 10 );

        ( new WooCommerce() )->remove_woocommerce_structured_data();

        $this->assertNotFalse( has_action( 'wp_footer', array( $wc->structured_data, 'output_structured_data' ) ) );
    }

    /**
     * Registering the hooks does not touch the order email structured data.
     *
     * Statute SEO prints no email markup, so WooCommerce's must stay.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_leaves_order_email_markup_alone(): void {
        Functions\expect( 'WC' )->never();

        ( new WooCommerce() )->register_hooks();

        $this->assertTrue( true );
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

        $parent           = new WooCommerceProductStub( 'variable', '10', 'instock', 'SHIRT', 'https://example.com/shirt/' );
        $parent->children = array( 11, 12, 13 );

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
                'availability'  => 'https://schema.org/PreOrder',
                'url'           => 'https://example.com/mug/',
            ),
            $offer
        );
    }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
/**
 * Stand-in for WooCommerce's structured data handler.
 *
 * @since 1.0.0
 */
class WooCommerceStructuredDataStub {

    /**
     * Stand-in for the footer JSON-LD printer.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function output_structured_data(): void {}
}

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
