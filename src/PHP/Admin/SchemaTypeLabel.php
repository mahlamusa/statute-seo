<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Names the schema type a post outputs, for the posts list SEO Details column.
 *
 * Follows the same rules as the front end: WooCommerce products get Product
 * schema from the WooCommerce module, other posts get the type picked in the
 * SEO drawer or the default article type, and nothing is output while the
 * Rich Snippets module is off.
 *
 * @since 1.0.0
 */
class SchemaTypeLabel {

    /**
     * Label of the schema type a post outputs.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Translated schema type label, or "None" when the post outputs no schema type.
     */
    public static function for_post( int $post_id ): string {
        if ( 'product' === get_post_type( $post_id ) && WooCommerce::is_module_enabled() ) {
            return __( 'Product', 'statute-seo' );
        }

        $labels = RichSnippet::get_schema_types();
        if ( ! RichSnippet::is_module_enabled() ) {
            return $labels['none'];
        }

        $type = RichSnippet::get_schema_type( $post_id );

        return $labels[ $type ] ?? $type;
    }
}
