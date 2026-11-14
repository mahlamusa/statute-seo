<?php
/**
 * Writing tool form validator.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the values a user typed into a writing tool's form.
 *
 * Every value is checked against its field definition from
 * {@see ToolFieldSchema}: required fields must be filled, text is cut to
 * nothing more than the field allows, and a select must hold one of its
 * options. Values for fields the form does not have are dropped. Statute
 * Cloud checks the same rules again.
 *
 * @since 1.0.0
 */
final class ToolFieldValidator {

    /**
     * Clean the values of a form.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $fields Clean field definitions.
     * @param mixed                            $values Values by field name.
     *
     * @return array<string, string>|WP_Error Clean values by field name, or `invalid_run` (400) naming the first field to fix.
     */
    public static function clean( array $fields, $values ): array|WP_Error {
        $values = is_array( $values ) ? $values : array();
        $clean  = array();

        foreach ( $fields as $field ) {
            $raw   = $values[ $field['name'] ] ?? '';
            $value = is_scalar( $raw ) ? trim( 'textarea' === $field['type'] ? sanitize_textarea_field( (string) $raw ) : sanitize_text_field( (string) $raw ) ) : '';

            if ( '' === $value ) {
                if ( $field['required'] ) {
                    /* translators: %s: form field label */
                    return self::invalid( sprintf( __( 'Fill in %s.', 'statute-seo' ), $field['label'] ) );
                }
                continue;
            }

            if ( mb_strlen( $value ) > $field['max_length'] ) {
                /* translators: 1: form field label, 2: most characters allowed */
                return self::invalid( sprintf( __( '%1$s is too long. Keep it under %2$d characters.', 'statute-seo' ), $field['label'], $field['max_length'] ) );
            }

            if ( 'select' === $field['type'] && ! in_array( $value, array_column( $field['options'], 'value' ), true ) ) {
                /* translators: %s: form field label */
                return self::invalid( sprintf( __( 'Choose one of the options for %s.', 'statute-seo' ), $field['label'] ) );
            }

            $clean[ $field['name'] ] = $value;
        }

        return $clean;
    }

    /**
     * A 400 error for a form value to fix.
     *
     * @since 1.0.0
     *
     * @param string $message What to fix.
     *
     * @return WP_Error Error.
     */
    private static function invalid( string $message ): WP_Error {
        return new WP_Error( 'invalid_run', $message, array( 'status' => 400 ) );
    }
}
