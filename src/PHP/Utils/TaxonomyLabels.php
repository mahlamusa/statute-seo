<?php
/**
 * Taxonomy label helper.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Names the terms of a taxonomy by the taxonomy's own labels.
 *
 * The SEO drawer says Category on the Categories screen, Tag on the Tags
 * screen, and so on, instead of always saying term.
 *
 * @since 1.0.0
 */
final class TaxonomyLabels {

    /**
     * Singular label of a taxonomy, such as Category or Tag.
     *
     * @since 1.0.0
     *
     * @param string $taxonomy Taxonomy name.
     *
     * @return string The label; Term when the taxonomy is not registered.
     */
    public static function singular( string $taxonomy ): string {
        $object = get_taxonomy( $taxonomy );

        return $object ? (string) $object->labels->singular_name : __( 'Term', 'statute-seo' );
    }
}
