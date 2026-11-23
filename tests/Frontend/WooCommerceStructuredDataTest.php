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
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\SchemaOutput;
use StatuteSeo\Frontend\WooCommerce;
use StatuteSeo\Frontend\WooCommerceStructuredData;

/**
 * WooCommerce keeps printing the structured data Statute SEO does not replace,
 * such as the return policy on the refund and returns policy page.
 *
 * Each test runs in its own process because the breadcrumb trail class is
 * replaced by an alias mock.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerceStructuredData
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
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
     * The types WooCommerce asks for on the shop page.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const SHOP_PAGE_TYPES = array( 'product', '', '', '', 'breadcrumblist', 'order' );

    /**
     * The types WooCommerce asks for while it builds an order email.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const EMAIL_TYPES = array( '', '', '', '', 'breadcrumblist', 'order' );

    /**
     * The breadcrumb trail class, replaced so each test picks the trail.
     *
     * @since 1.0.0
     *
     * @var MockInterface
     */
    private $breadcrumbs;

    /**
     * Set up Brain\Monkey and a product page trail of two items.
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

        $this->breadcrumbs = Mockery::mock( 'alias:\StatuteSeo\Frontend\Breadcrumbs' );
        $this->breadcrumbs->shouldReceive( 'build_items' )->andReturn( $this->trail( 2 ) )->byDefault();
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
        $this->assertSame( 10, has_filter( 'woocommerce_structured_data_online_store', array( $module, 'link_online_store' ) ) );
    }

    /**
     * On the refund policy page the OnlineStore item is the Organization node.
     *
     * It takes the Organization `@id`, name and URL, so the merged node has
     * one value of each, and keeps its return policy.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_online_store_takes_the_organization_id(): void {
        $this->use_site_identity( 'Organization' );

        $markup = ( new WooCommerceStructuredData() )->link_online_store( $this->online_store_markup() );

        $this->assertSame(
            array(
                '@type'                   => 'OnlineStore',
                'name'                    => 'Statute Store',
                'url'                     => 'https://example.test/',
                'hasMerchantReturnPolicy' => array(
                    '@type'              => 'MerchantReturnPolicy',
                    'merchantReturnLink' => 'https://example.test/refund_returns/',
                ),
                '@id'                     => 'https://example.test/#organization',
            ),
            $markup
        );
        $this->assertSame( SchemaOutput::get_publisher_id(), $markup['@id'] );
    }

    /**
     * The OnlineStore item is left alone when the site stands for a Person.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_online_store_is_untouched_for_a_person(): void {
        $this->use_site_identity( 'Person' );

        $markup = ( new WooCommerceStructuredData() )->link_online_store( $this->online_store_markup() );

        $this->assertSame( $this->online_store_markup(), $markup );
    }

    /**
     * The OnlineStore item is left alone when no knowledge graph type is set.
     *
     * Statute SEO prints no Organization node then, so there is no `@id` to point at.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_online_store_is_untouched_without_a_knowledge_graph_type(): void {
        $this->use_site_identity( '' );

        $markup = ( new WooCommerceStructuredData() )->link_online_store( $this->online_store_markup() );

        $this->assertSame( $this->online_store_markup(), $markup );
    }

    /**
     * Markup another callback replaced with something other than an array is returned as it came.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_online_store_markup_that_is_not_an_array_is_untouched(): void {
        $this->use_site_identity( 'Organization' );

        $module = new WooCommerceStructuredData();

        $this->assertFalse( $module->link_online_store( false ) );
        $this->assertNull( $module->link_online_store( null ) );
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
     * Every combination of the Product schema and Breadcrumbs settings.
     *
     * Each set holds the Product schema setting, the Breadcrumbs setting and
     * the types left on a product page.
     *
     * @since 1.0.0
     *
     * @return array<string, array{bool, bool, string[]}>
     */
    public static function settings_combinations(): array {
        return array(
            'product schema on, breadcrumbs on'   => array( true, true, array( '', '', 'order' ) ),
            'product schema on, breadcrumbs off'  => array( true, false, array( '', '', 'breadcrumblist', 'order' ) ),
            'product schema off, breadcrumbs on'  => array( false, true, array( 'product', '', '', 'review', 'order' ) ),
            'product schema off, breadcrumbs off' => array( false, false, array( 'product', '', '', 'review', 'breadcrumblist', 'order' ) ),
        );
    }

    /**
     * WooCommerce keeps each product page item Statute SEO does not print itself.
     *
     * Product and Review go only while Product schema is on, and the
     * BreadcrumbList only while Statute SEO's breadcrumbs are on, so the page
     * never has two items of a kind or none.
     *
     * @since 1.0.0
     *
     * @param bool     $product_schema Whether Enable Product schema is on.
     * @param bool     $breadcrumbs    Whether Statute SEO breadcrumbs are on.
     * @param string[] $expected       The types left for WooCommerce to print.
     *
     * @return void
     */
    #[DataProvider( 'settings_combinations' )]
    public function test_product_page_drops_only_the_types_statute_seo_prints( bool $product_schema, bool $breadcrumbs, array $expected ): void {
        $this->use_settings( $product_schema, $breadcrumbs );

        $types = ( new WooCommerceStructuredData() )->filter_types( self::PRODUCT_PAGE_TYPES );

        $this->assertSame( $expected, $types );
    }

    /**
     * WooCommerce's WebSite item goes in every combination, since Statute SEO always prints one.
     *
     * @since 1.0.0
     *
     * @param bool $product_schema Whether Enable Product schema is on.
     * @param bool $breadcrumbs    Whether Statute SEO breadcrumbs are on.
     *
     * @return void
     */
    #[DataProvider( 'settings_combinations' )]
    public function test_website_item_is_always_dropped( bool $product_schema, bool $breadcrumbs ): void {
        $this->use_settings( $product_schema, $breadcrumbs );

        $types = ( new WooCommerceStructuredData() )->filter_types( array( 'website', 'onlinestore' ) );

        $this->assertSame( array( 'onlinestore' ), $types );
    }

    /**
     * A list left with no types gets a type no item has in every combination.
     *
     * @since 1.0.0
     *
     * @param bool $product_schema Whether Enable Product schema is on.
     * @param bool $breadcrumbs    Whether Statute SEO breadcrumbs are on.
     *
     * @return void
     */
    #[DataProvider( 'settings_combinations' )]
    public function test_only_website_left_prints_nothing( bool $product_schema, bool $breadcrumbs ): void {
        $this->use_settings( $product_schema, $breadcrumbs );

        $module = new WooCommerceStructuredData();

        $this->assertSame( array( 'statute-seo-none' ), $module->filter_types( array( 'website', '' ) ) );
        $this->assertSame( array( 'statute-seo-none' ), $module->filter_types( array() ) );
    }

    /**
     * The policy page keeps WooCommerce's BreadcrumbList while Statute SEO's breadcrumbs are off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_policy_page_keeps_the_breadcrumb_when_statute_seo_breadcrumbs_are_off(): void {
        $this->use_settings( true, false );

        $types = ( new WooCommerceStructuredData() )->filter_types( self::POLICY_PAGE_TYPES );

        $this->assertSame( array( '', '', 'onlinestore', '', 'breadcrumblist', 'order' ), $types );
    }

    /**
     * WooCommerce keeps its BreadcrumbList when Statute SEO's trail has only the home item.
     *
     * Statute SEO prints no BreadcrumbList then, even with its breadcrumbs on,
     * as on a shop page whose trail stops at the home item.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_breadcrumb_is_kept_when_statute_seo_prints_no_trail(): void {
        $this->use_settings( true, true );
        $this->breadcrumbs->shouldReceive( 'build_items' )->andReturn( $this->trail( 1 ) );

        $types = ( new WooCommerceStructuredData() )->filter_types( array( 'website', 'breadcrumblist', 'order' ) );

        $this->assertSame( array( 'breadcrumblist', 'order' ), $types );
    }

    /**
     * The shop page gets exactly one BreadcrumbList with Statute SEO's breadcrumbs on or off.
     *
     * The shop trail is Home > Shop, so with Statute SEO's breadcrumbs on it
     * prints its own BreadcrumbList and WooCommerce's goes. With them off
     * Statute SEO prints none and WooCommerce's stays.
     *
     * @since 1.0.0
     *
     * @param bool $product_schema Whether Enable Product schema is on.
     * @param bool $breadcrumbs    Whether Statute SEO breadcrumbs are on.
     *
     * @return void
     */
    #[DataProvider( 'settings_combinations' )]
    public function test_shop_page_has_exactly_one_breadcrumb_list( bool $product_schema, bool $breadcrumbs ): void {
        $this->use_settings( $product_schema, $breadcrumbs );

        $types = ( new WooCommerceStructuredData() )->filter_types( self::SHOP_PAGE_TYPES );

        $statute_seo_lists = count( SchemaOutput::get_breadcrumb_trail() ) > 1 ? 1 : 0;
        $woocommerce_lists = in_array( 'breadcrumblist', $types, true ) ? 1 : 0;

        $this->assertSame( 1, $statute_seo_lists + $woocommerce_lists );
    }

    /**
     * A breadcrumb trail with the given number of items.
     *
     * @since 1.0.0
     *
     * @param int $count Number of items.
     *
     * @return array<int, array{name: string, url: string}> Trail items.
     */
    private function trail( int $count ): array {
        $items = array();

        for ( $i = 0; $i < $count; $i++ ) {
            $items[] = array(
                'name' => 'Item ' . $i,
                'url'  => 'https://example.test/' . $i . '/',
            );
        }

        return $items;
    }

    /**
     * The OnlineStore item WooCommerce builds on the refund policy page.
     *
     * @since 1.0.0
     *
     * @return array OnlineStore structured data.
     */
    private function online_store_markup(): array {
        return array(
            '@type'                   => 'OnlineStore',
            'name'                    => 'Site Title',
            'url'                     => 'https://example.test',
            'hasMerchantReturnPolicy' => array(
                '@type'              => 'MerchantReturnPolicy',
                'merchantReturnLink' => 'https://example.test/refund_returns/',
            ),
        );
    }

    /**
     * Store the knowledge graph type and a Website name that differs from the site title.
     *
     * @since 1.0.0
     *
     * @param string $type Knowledge graph type, Organization or Person.
     *
     * @return void
     */
    private function use_site_identity( string $type ): void {
        Functions\when( 'get_option' )->justReturn(
            array(
                'titles' => array(
                    'knowledgegraph_type' => $type,
                    'website_name'        => 'Statute Store',
                ),
            )
        );
        Functions\when( 'get_bloginfo' )->justReturn( 'Site Title' );
        Functions\when( 'home_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test' . $path;
            }
        );
    }

    /**
     * Store the Product schema and Breadcrumbs settings.
     *
     * @since 1.0.0
     *
     * @param bool $product_schema Whether Enable Product schema is on.
     * @param bool $breadcrumbs    Whether Statute SEO breadcrumbs are on.
     *
     * @return void
     */
    private function use_settings( bool $product_schema, bool $breadcrumbs ): void {
        Functions\when( 'get_option' )->justReturn(
            array(
                'general'     => array( 'breadcrumbs' => $breadcrumbs ),
                'woocommerce' => array( 'enable_product_schema' => $product_schema ),
            )
        );
    }
}
