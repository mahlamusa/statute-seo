<?php
/**
 * Writing tool field definitions.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans the definition of one form field of a writing tool.
 *
 * Built-in tools (from the Statute Cloud catalogue) and custom templates
 * describe their form the same way, so both read their fields through this
 * class: `name`, `label`, `type` (`text`, `textarea` or `select`),
 * `required`, `help`, `placeholder`, `max_length` and, for a select,
 * `options` as `{ value, label }` pairs.
 *
 * @since 1.0.0
 */
final class ToolFieldSchema {

    /**
     * Field types a form can have.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TYPES = array( 'text', 'textarea', 'select' );

    /**
     * Pattern a field name must match.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]*$/';

    /**
     * Most characters a value may have, per field type, when the definition names no lower limit.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    public const MAX_LENGTH = array(
        'text'     => 500,
        'textarea' => 100000,
        'select'   => 200,
    );

    /**
     * Most options a select field may offer.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_OPTIONS = 50;

    /**
     * Clean one field definition.
     *
     * @since 1.0.0
     *
     * @param mixed $field Raw field definition.
     *
     * @return array{name: string, label: string, type: string, required: bool, help: string, placeholder: string, max_length: int, options: array<int, array{value: string, label: string}>}|null The clean field, or null when it has no usable name (see {@see self::NAME_PATTERN}) or a select has no options.
     */
    public static function clean( $field ): ?array {
        if ( ! is_array( $field ) ) {
            return null;
        }

        $name = isset( $field['name'] ) && is_string( $field['name'] ) ? substr( str_replace( '-', '_', sanitize_key( $field['name'] ) ), 0, 40 ) : '';
        // Statute Cloud accepts field names of a lower-case letter followed by letters, digits and underscores.
        if ( 1 !== preg_match( self::NAME_PATTERN, $name ) ) {
            return null;
        }

        $type    = isset( $field['type'] ) && in_array( $field['type'], self::TYPES, true ) ? $field['type'] : 'text';
        $options = 'select' === $type ? self::options( $field['options'] ?? array() ) : array();
        if ( 'select' === $type && array() === $options ) {
            return null;
        }

        $cap   = self::MAX_LENGTH[ $type ];
        $limit = isset( $field['max_length'] ) && is_numeric( $field['max_length'] ) && (int) $field['max_length'] > 0 ? min( $cap, (int) $field['max_length'] ) : $cap;
        $label = self::text( $field['label'] ?? '', 120 );

        return array(
            'name'        => $name,
            'label'       => '' === $label ? $name : $label,
            'type'        => $type,
            'required'    => ! empty( $field['required'] ),
            'help'        => self::text( $field['help'] ?? '', 300 ),
            'placeholder' => self::text( $field['placeholder'] ?? '', 200 ),
            'max_length'  => $limit,
            'options'     => $options,
        );
    }

    /**
     * Clean a list of field definitions.
     *
     * Fields without a usable name are dropped, and so is a second field with a name already used.
     *
     * @since 1.0.0
     *
     * @param mixed $fields Raw field definitions.
     * @param int   $max    Most fields to keep.
     *
     * @return array<int, array<string, mixed>> Clean fields.
     */
    public static function clean_all( $fields, int $max ): array {
        $clean = array();
        foreach ( is_array( $fields ) ? $fields : array() as $field ) {
            $field = self::clean( $field );
            if ( null === $field || isset( $clean[ $field['name'] ] ) ) {
                continue;
            }
            $clean[ $field['name'] ] = $field;
            if ( count( $clean ) >= $max ) {
                break;
            }
        }

        return array_values( $clean );
    }

    /**
     * Clean the options of a select field.
     *
     * @since 1.0.0
     *
     * @param mixed $options Raw options: `{ value, label }` pairs or plain strings.
     *
     * @return array<int, array{value: string, label: string}> Options with unique values.
     */
    private static function options( $options ): array {
        $clean = array();
        foreach ( is_array( $options ) ? $options : array() as $option ) {
            $value = is_array( $option ) ? ( $option['value'] ?? '' ) : $option;
            $value = is_scalar( $value ) ? self::text( (string) $value, 200 ) : '';
            if ( '' === $value || isset( $clean[ $value ] ) ) {
                continue;
            }
            $label           = is_array( $option ) ? self::text( $option['label'] ?? '', 120 ) : '';
            $clean[ $value ] = array(
                'value' => $value,
                'label' => '' === $label ? $value : $label,
            );
            if ( count( $clean ) >= self::MAX_OPTIONS ) {
                break;
            }
        }

        return array_values( $clean );
    }

    /**
     * A single line of plain text, cut to a length.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value.
     * @param int   $max   Most characters.
     *
     * @return string Clean text.
     */
    private static function text( $value, int $max ): string {
        return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $max ) : '';
    }
}
