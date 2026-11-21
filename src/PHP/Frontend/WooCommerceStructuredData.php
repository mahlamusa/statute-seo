<?php
/**
 * WooCommerce structured data filter.
 *
 * @package StatuteSeo
 *
 * @since 1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Stops WooCommerce printing the structured data Statute SEO's graph replaces.
 *
 * While Enable Product schema is on, Statute SEO prints the Product, WebSite
 * and BreadcrumbList items itself, so WooCommerce's copies of those are left
 * out of its footer JSON-LD. Everything else WooCommerce prints is kept, such
 * as the OnlineStore item with the return policy on the refund and returns
 * policy page and the Order item in order emails.
 *
 * @since 1.0.0
 */
class WooCommerceStructuredData {

    /**
     * WooCommerce structured data types that duplicate Statute SEO's graph.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const REPLACED_TYPES = array( 'product', 'review', 'website', 'breadcrumblist' );

    /**
     * A type no WooCommerce structured data item can have.
     *
     * WooCommerce keys its items by their lowercase schema type, which only
     * holds letters, so a hyphen keeps this from ever matching one.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NO_MATCH_TYPE = 'statute-seo-none';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'woocommerce_structured_data_type_for_page', array( $this, 'filter_types' ), PHP_INT_MAX );
    }

    /**
     * Remove the types Statute SEO's graph replaces from WooCommerce's output.
     *
     * WooCommerce prints every item it collected when the list it gets back
     * has no types, which would bring back a duplicate Product. So when only
     * replaced types were asked for, a type no item ever has is returned
     * instead. The filter runs last so no later callback can empty the list
     * again. Order emails build their markup through the same filter and are
     * left untouched.
     *
     * @since 1.0.0
     *
     * @param array $types Structured data types WooCommerce prints on this request.
     *
     * @return array The types left for WooCommerce to print.
     */
    public function filter_types( $types ): array {
        $types = (array) $types;

        if ( doing_action( 'woocommerce_email_order_details' ) || ! Settings::get( 'woocommerce', 'enable_product_schema', true ) ) {
            return $types;
        }

        $kept = array_values( array_diff( $types, self::REPLACED_TYPES ) );

        return array_filter( $kept ) ? $kept : array( self::NO_MATCH_TYPE );
    }
}
