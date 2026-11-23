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
 * Statute SEO always prints a WebSite item, a BreadcrumbList while its
 * breadcrumbs are on and the page has a trail, and a Product item while
 * Enable Product schema is on, so WooCommerce's copies of exactly those are
 * left out of its footer JSON-LD. Each WooCommerce item stays whenever
 * Statute SEO does not print its own, so a page never gets two of a kind
 * and keeps the one WooCommerce prints when Statute SEO prints none.
 * Everything else WooCommerce prints is kept, such as the OnlineStore item
 * with the return policy on the refund and returns policy page and the Order
 * item in order emails. The OnlineStore item takes the `@id` of Statute SEO's
 * Organization, so both describe the one store.
 *
 * @since 1.0.0
 */
class WooCommerceStructuredData {

    /**
     * WooCommerce types replaced while Statute SEO's Product schema is on.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const PRODUCT_TYPES = array( 'product', 'review' );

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
        add_filter( 'woocommerce_structured_data_online_store', array( $this, 'link_online_store' ) );
    }

    /**
     * Make WooCommerce's OnlineStore item the same node as Statute SEO's Organization.
     *
     * OnlineStore is the Organization subtype Google recommends for a web
     * shop, and the store is the organisation the site stands for, not a
     * sub-organisation of it, so the item reuses the Organization `@id`
     * instead of pointing at it through parentOrganization. Nodes with one
     * `@id` merge into one entity, so the name and URL are set to the
     * Organization's values to keep the merged node free of conflicting
     * values. Sites set to a Person, and markup another callback replaced
     * with something other than an array, are left as they came.
     *
     * @since 1.0.0
     *
     * @param mixed $markup OnlineStore structured data from WooCommerce.
     *
     * @return mixed The markup, linked to the Organization when the site is one.
     */
    public function link_online_store( $markup ) {
        $type = Settings::get( 'titles', 'knowledgegraph_type', '' );

        if ( ! is_array( $markup ) || ! is_string( $type ) || 'organization' !== strtolower( $type ) ) {
            return $markup;
        }

        $markup['@id']  = SchemaOutput::get_publisher_id();
        $markup['name'] = SchemaOutput::get_site_name();
        $markup['url']  = home_url( '/' );

        return $markup;
    }

    /**
     * Remove the types Statute SEO's graph replaces from WooCommerce's output.
     *
     * WebSite is always replaced, BreadcrumbList only while Statute SEO prints
     * one, and Product and Review only while Enable Product schema is on.
     * WooCommerce prints every item it collected when the list it gets back
     * has no types, which would bring back the duplicates. So when only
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

        if ( doing_action( 'woocommerce_email_order_details' ) ) {
            return $types;
        }

        $kept = array_values( array_diff( $types, $this->replaced_types() ) );

        return array_filter( $kept ) ? $kept : array( self::NO_MATCH_TYPE );
    }

    /**
     * The WooCommerce types Statute SEO's graph prints itself on this request.
     *
     * @since 1.0.0
     *
     * @return string[] Lowercase WooCommerce structured data types.
     */
    private function replaced_types(): array {
        $replaced = array( 'website' );

        if ( SchemaOutput::get_breadcrumb_trail() ) {
            $replaced[] = 'breadcrumblist';
        }

        if ( Settings::get( 'woocommerce', 'enable_product_schema', true ) ) {
            $replaced = array_merge( $replaced, self::PRODUCT_TYPES );
        }

        return $replaced;
    }
}
