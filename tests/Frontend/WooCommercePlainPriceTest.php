<?php
/**
 * Tests for the plain-text product price used by the %product_price% variable.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\WooCommerce;

/**
 * Titles and descriptions get the price as text, never the price markup.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Frontend\WooCommerce
 */
class WooCommercePlainPriceTest extends TestCase {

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
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Stands in for wp_strip_all_tags() itself.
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
        parent::tearDown();
    }

    /**
     * The price markup WooCommerce returns becomes plain text with its entities decoded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_price_is_plain_text(): void {
        $product = Mockery::mock( 'WC_Product' );
        $product->shouldReceive( 'get_price' )->andReturn( '10' );
        Functions\expect( 'wc_get_price_to_display' )->once()->with( $product )->andReturn( 10.0 );
        Functions\expect( 'wc_price' )->once()->with( 10.0 )->andReturn(
            '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">&euro;</span>10.00</bdi></span>'
        );

        $this->assertSame( '€10.00', WooCommerce::get_plain_price( $product ) );
    }

    /**
     * A product without a price gives an empty string, not a formatted zero.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_product_without_price_gives_empty_string(): void {
        $product = Mockery::mock( 'WC_Product' );
        $product->shouldReceive( 'get_price' )->andReturn( '' );
        Functions\expect( 'wc_price' )->never();

        $this->assertSame( '', WooCommerce::get_plain_price( $product ) );
    }
}
