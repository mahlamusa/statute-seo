<?php
namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the choices for the ACF "Fields to analyze" setting.
 *
 * Lists the top-level fields of every ACF field group by field name, the key
 * the ACF extractor matches against, after an "All fields" choice.
 *
 * @since 1.0.0
 */
class AcfFieldOptions {

    /**
     * Get the field choices for the settings screen.
     *
     * @since 1.0.0
     *
     * @return array<int, array{value: string, label: string}> Options, "All fields" first.
     */
    public static function get(): array {
        $options = array(
            array(
                'value' => 'all',
                'label' => __( 'All fields', 'statute-seo' ),
            ),
        );

        if ( ! class_exists( 'ACF' ) || ! function_exists( 'acf_get_field_groups' ) ) {
            return $options;
        }

        $seen = array( 'all' => true );
        foreach ( (array) acf_get_field_groups() as $group ) {
            foreach ( (array) acf_get_fields( $group ) as $field ) {
                $name = isset( $field['name'] ) ? (string) $field['name'] : '';
                if ( '' === $name || isset( $seen[ $name ] ) ) {
                    continue;
                }
                $seen[ $name ] = true;

                $label     = isset( $field['label'] ) && '' !== (string) $field['label'] ? (string) $field['label'] : $name;
                $options[] = array(
                    'value' => $name,
                    /* translators: 1: ACF field label, 2: ACF field name. */
                    'label' => sprintf( __( '%1$s (%2$s)', 'statute-seo' ), $label, $name ),
                );
            }
        }

        return $options;
    }
}
