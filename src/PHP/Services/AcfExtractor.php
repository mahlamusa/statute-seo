<?php
namespace StatuteSeo\Services;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts plain text from ACF fields for SEO content analysis.
 *
 * Supports: text, textarea, wysiwyg, email, url, number, range, link.
 * Recursively traverses: repeater, flexible_content, group.
 * All other field types are ignored.
 */
class AcfExtractor {

    /**
     * Field types whose scalar values can be used directly as text.
     */
    const TEXT_TYPES = array( 'text', 'textarea', 'wysiwyg', 'email', 'url', 'number', 'range' );

    /**
     * Field types that act as containers with sub-fields.
     */
    const CONTAINER_TYPES = array( 'repeater', 'flexible_content', 'group' );

    /**
     * Get all ACF field text for a post, respecting the analyze_fields setting.
     *
     * @param int $post_id Post ID.
     * @return string Concatenated plain text from all configured ACF fields.
     */
    public static function get_text( int $post_id ): string {
        if ( ! function_exists( 'get_field_objects' ) ) {
            return '';
        }

        $fields = get_field_objects( $post_id );
        if ( ! $fields ) {
            return '';
        }

        $allowed = Settings::get( 'acf', 'analyze_fields', array( 'all' ) );
        $parts   = array();

        foreach ( $fields as $field ) {
            // If not 'all', skip fields not in the allowed list.
            if ( ! in_array( 'all', (array) $allowed, true ) && ! in_array( $field['name'], (array) $allowed, true ) ) {
                continue;
            }

            $text = self::extract_from_field( $field, $field['value'] );
            if ( '' !== $text ) {
                $parts[] = $text;
            }
        }

        return implode( "\n", $parts );
    }

    /**
     * Extract plain text from a single ACF field.
     *
     * @param array $field ACF field definition array (must include 'type').
     * @param mixed $value The field value (formatted by ACF).
     * @return string Extracted plain text.
     */
    public static function extract_from_field( array $field, $value ): string {
        if ( empty( $value ) && '0' !== $value && 0 !== $value ) {
            return '';
        }

        $type = $field['type'] ?? '';

        // Plain text types — strip HTML for wysiwyg.
        if ( in_array( $type, self::TEXT_TYPES, true ) ) {
            return wp_strip_all_tags( (string) $value );
        }

        // Link field returns array with 'title', 'url', 'target'.
        if ( 'link' === $type && is_array( $value ) ) {
            return wp_strip_all_tags( $value['title'] ?? '' );
        }

        // Group field: value is assoc array of sub-field key => value.
        if ( 'group' === $type && is_array( $value ) && ! empty( $field['sub_fields'] ) ) {
            return self::extract_sub_fields( $field['sub_fields'], array( $value ) );
        }

        // Repeater: value is array of rows, each row is key => value.
        if ( 'repeater' === $type && is_array( $value ) && ! empty( $field['sub_fields'] ) ) {
            return self::extract_sub_fields( $field['sub_fields'], $value );
        }

        // Flexible content: each row has 'acf_fc_layout' key, match to layouts.
        if ( 'flexible_content' === $type && is_array( $value ) && ! empty( $field['layouts'] ) ) {
            return self::extract_flexible_content( $field['layouts'], $value );
        }

        return '';
    }

    /**
     * Extract text from rows of a repeater or group.
     *
     * @param array $sub_fields ACF sub_fields array.
     * @param array $rows       Array of rows (each row is field_key => value).
     * @return string
     */
    private static function extract_sub_fields( array $sub_fields, array $rows ): string {
        $parts = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            foreach ( $sub_fields as $sub_field ) {
                $key   = $sub_field['key'] ?? '';
                $value = $row[ $key ] ?? null;
                if ( null === $value ) {
                    // Also try by name for older ACF versions.
                    $value = $row[ $sub_field['name'] ?? '' ] ?? null;
                }
                if ( null === $value ) {
                    continue;
                }
                $text = self::extract_from_field( $sub_field, $value );
                if ( '' !== $text ) {
                    $parts[] = $text;
                }
            }
        }
        return implode( ' ', $parts );
    }

    /**
     * Extract text from flexible content rows.
     *
     * @param array $layouts Flexible content layouts definition.
     * @param array $rows    Array of rows (each has 'acf_fc_layout' key).
     * @return string
     */
    private static function extract_flexible_content( array $layouts, array $rows ): string {
        // Build a map of layout_name => sub_fields.
        $layout_map = array();
        foreach ( $layouts as $layout ) {
            $layout_name                = $layout['name'] ?? '';
            $layout_map[ $layout_name ] = $layout['sub_fields'] ?? array();
        }

        $parts = array();
        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $layout_name = $row['acf_fc_layout'] ?? '';
            $sub_fields  = $layout_map[ $layout_name ] ?? array();
            if ( empty( $sub_fields ) ) {
                continue;
            }
            $text = self::extract_sub_fields( $sub_fields, array( $row ) );
            if ( '' !== $text ) {
                $parts[] = $text;
            }
        }
        return implode( "\n", $parts );
    }
}
