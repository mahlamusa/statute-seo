<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Frontend\LicensioKb;
use StatuteSeo\Frontend\RichSnippet;
use StatuteSeo\Frontend\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Names the schema type a post outputs, for the posts list SEO Details column.
 *
 * Follows the same rules as the front end: WooCommerce products get Product
 * schema from the WooCommerce module, other posts get the type picked in the
 * SEO drawer or their default type ({@see RichSnippet::get_schema_type()}),
 * and nothing is output while the Rich Snippets module is off. Knowledge base
 * articles are the exception: they keep the Licensio KB module's article type
 * with the Rich Snippets module off, as the front end prints it then too.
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
        if ( ! RichSnippet::is_module_enabled() && ! LicensioKb::is_schema_article( $post_id ) ) {
            return $labels['none'];
        }

        $type = RichSnippet::get_schema_type( $post_id );

        return $labels[ $type ] ?? $type;
    }
}
