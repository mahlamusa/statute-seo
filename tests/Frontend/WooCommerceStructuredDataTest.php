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
use StatuteSeo\Frontend\WooCommerce;
use stdClass;

/**
 * WooCommerce creates its structured data handler on `init`, after Statute SEO
 * registers its hooks on `plugins_loaded`. The footer output must therefore be
 * removed once WooCommerce has finished initialising, not at registration time.
 *
 * @since 1.0.0 Added to cover suppression of the WooCommerce footer JSON-LD.
 *
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class WooCommerceStructuredDataTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0 Added.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @since 1.0.0 Added.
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
     * @since 1.0.0 Added.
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
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
/**
 * Stand-in for WooCommerce's structured data handler.
 *
 * @since 1.0.0 Added.
 */
class WooCommerceStructuredDataStub {

    /**
     * Stand-in for the footer JSON-LD printer.
     *
     * @since 1.0.0 Added.
     *
     * @return void
     */
    public function output_structured_data(): void {}
}
