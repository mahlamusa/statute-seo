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
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'woocommerce_structured_data_type_for_page', array( $this, 'filter_types' ) );
    }

    /**
     * Remove the types Statute SEO's graph replaces from WooCommerce's output.
     *
     * The list never ends up empty, because WooCommerce always asks for the
     * order type. An empty list would make WooCommerce print every item it
     * collected.
     *
     * @since 1.0.0
     *
     * @param array $types Structured data types WooCommerce prints on this request.
     *
     * @return array The types left for WooCommerce to print.
     */
    public function filter_types( $types ): array {
        if ( ! is_array( $types ) || ! Settings::get( 'woocommerce', 'enable_product_schema', true ) ) {
            return (array) $types;
        }

        return array_values( array_diff( $types, self::REPLACED_TYPES ) );
    }
}
