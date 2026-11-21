<?php
/**
 * Tests for the WooCommerce structured data types Statute SEO leaves out.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Frontend\WooCommerceStructuredData;

/**
 * WooCommerce keeps printing the structured data Statute SEO does not replace,
 * such as the return policy on the refund and returns policy page.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerceStructuredData
 */
class WooCommerceStructuredDataTest extends TestCase {

    /**
     * The types WooCommerce asks for on its refund and returns policy page.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const POLICY_PAGE_TYPES = array( '', '', 'onlinestore', '', 'breadcrumblist', 'order' );

    /**
     * The types WooCommerce asks for on a product page.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const PRODUCT_PAGE_TYPES = array( 'product', '', '', 'review', 'breadcrumblist', 'order' );

    /**
     * The types WooCommerce asks for while it builds an order email.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const EMAIL_TYPES = array( '', '', '', '', 'breadcrumblist', 'order' );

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
     * The types filter runs last, without touching WooCommerce.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_register_hooks_adds_the_types_filter(): void {
        Functions\expect( 'WC' )->never();

        $module = new WooCommerceStructuredData();
        $module->register_hooks();

        $this->assertSame( PHP_INT_MAX, has_filter( 'woocommerce_structured_data_type_for_page', array( $module, 'filter_types' ) ) );
    }

    /**
     * The WooCommerce product module no longer unhooks WooCommerce's footer output.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_module_leaves_woocommerce_footer_output_hooked(): void {
        Functions\expect( 'WC' )->never();

        $module = new WooCommerce();
        $module->register_hooks();

        $this->assertFalse( has_action( 'woocommerce_init' ) );
    }

    /**
     * The return policy item stays on the policy page while the duplicate breadcrumbs go.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_policy_page_keeps_the_online_store_item(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( self::POLICY_PAGE_TYPES );

        $this->assertSame( array( '', '', 'onlinestore', '', 'order' ), $types );
    }

    /**
     * WooCommerce prints no Product, Review or BreadcrumbList item on a product page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_page_drops_the_types_statute_seo_prints(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( self::PRODUCT_PAGE_TYPES );

        $this->assertSame( array( '', '', 'order' ), $types );
    }

    /**
     * WooCommerce prints no WebSite item on a shop set as the front page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_shop_front_page_drops_the_website_item(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( array( 'product', 'website', 'breadcrumblist', 'order' ) );

        $this->assertSame( array( 'order' ), $types );
    }

    /**
     * Types added by other plugins are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_types_are_kept(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( array( 'product', 'event', 'order' ) );

        $this->assertSame( array( 'event', 'order' ), $types );
    }

    /**
     * A list left with only replaced types gets a type no item has.
     *
     * WooCommerce prints every item it collected when the list has no
     * types, which would bring the duplicate Product item back. Another
     * plugin may have removed the order type before this filter runs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_list_of_only_replaced_types_prints_nothing(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( array( 'product', '', '', 'review', 'breadcrumblist' ) );

        $this->assertSame( array( 'statute-seo-none' ), $types );
    }

    /**
     * An empty or missing list gets a type no item has.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_empty_list_prints_nothing(): void {
        $module = new WooCommerceStructuredData();

        $this->assertSame( array( 'statute-seo-none' ), $module->filter_types( array() ) );
        $this->assertSame( array( 'statute-seo-none' ), $module->filter_types( null ) );
    }

    /**
     * Order emails get the same types WooCommerce asked for.
     *
     * WooCommerce prints an email's Order item through the same filter, so
     * the list is returned as it came, even when it has no order type or no
     * types at all.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_order_email_types_are_untouched(): void {
        Functions\when( 'doing_action' )->alias(
            static function ( $hook_name ) {
                return 'woocommerce_email_order_details' === $hook_name;
            }
        );

        $module = new WooCommerceStructuredData();

        $this->assertSame( self::EMAIL_TYPES, $module->filter_types( self::EMAIL_TYPES ) );
        $this->assertSame( array( 'breadcrumblist' ), $module->filter_types( array( 'breadcrumblist' ) ) );
        $this->assertSame( array(), $module->filter_types( array() ) );
    }

    /**
     * The order type survives outside emails too.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_order_type_is_kept(): void {
        $types = ( new WooCommerceStructuredData() )->filter_types( self::EMAIL_TYPES );

        $this->assertSame( array( '', '', '', '', 'order' ), $types );
    }

    /**
     * WooCommerce prints all its structured data when the Product schema setting is off.
     *
     * Statute SEO prints no Product node then, so WooCommerce's markup is the
     * only Product markup on the page.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_types_are_untouched_when_product_schema_is_off(): void {
        Functions\when( 'get_option' )->justReturn( array( 'woocommerce' => array( 'enable_product_schema' => false ) ) );

        $types = ( new WooCommerceStructuredData() )->filter_types( self::PRODUCT_PAGE_TYPES );

        $this->assertSame( self::PRODUCT_PAGE_TYPES, $types );
    }
}
