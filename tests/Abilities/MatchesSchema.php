<?php
/**
 * Assertion that a value matches a JSON Schema.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

/**
 * Checks an ability output against its output schema in unit tests, where
 * the WordPress REST schema validator is not loaded.
 *
 * Covers the keywords the Statute SEO ability schemas use: `type` (one or a
 * list, with `integer`, `number`, `string`, `boolean`, `array`, `object` and
 * `null`), `enum`, `required`, `properties`, `additionalProperties`, `items`
 * and `anyOf`.
 *
 * @since 1.0.0
 */
trait MatchesSchema {

    /**
     * Assert that a value matches a schema.
     *
     * @since 1.0.0
     *
     * @param mixed                $value  Value.
     * @param array<string, mixed> $schema JSON Schema.
     *
     * @return void
     */
    protected function assertMatchesSchema( $value, array $schema ): void {
        $errors = self::schema_errors( json_decode( (string) wp_json_encode( $value ) ), $schema, 'output' );
        $this->assertSame( array(), $errors, implode( "\n", $errors ) );
    }

    /**
     * Where a JSON decoded value breaks a schema.
     *
     * @since 1.0.0
     *
     * @param mixed                $value  JSON decoded value (objects as stdClass).
     * @param array<string, mixed> $schema JSON Schema.
     * @param string               $path   Path of the value, for the messages.
     *
     * @return string[] Errors.
     */
    private static function schema_errors( $value, array $schema, string $path ): array {
        if ( isset( $schema['anyOf'] ) ) {
            foreach ( $schema['anyOf'] as $option ) {
                if ( array() === self::schema_errors( $value, $option, $path ) ) {
                    return array();
                }
            }
            return array( $path . ' matches no anyOf option' );
        }

        if ( isset( $schema['type'] ) && ! in_array( self::json_type( $value ), self::types( (array) $schema['type'] ), true ) ) {
            return array( $path . ' is ' . self::json_type( $value ) . ', not ' . implode( '|', (array) $schema['type'] ) );
        }
        if ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
            return array( $path . ' is not one of the enum values' );
        }

        $errors = array();
        if ( is_object( $value ) ) {
            $fields = get_object_vars( $value );
            foreach ( $schema['required'] ?? array() as $key ) {
                if ( ! array_key_exists( $key, $fields ) ) {
                    $errors[] = $path . '.' . $key . ' is missing';
                }
            }
            foreach ( $fields as $key => $field ) {
                if ( isset( $schema['properties'][ $key ] ) ) {
                    $errors = array_merge( $errors, self::schema_errors( $field, $schema['properties'][ $key ], $path . '.' . $key ) );
                } elseif ( false === ( $schema['additionalProperties'] ?? true ) ) {
                    $errors[] = $path . '.' . $key . ' is not allowed';
                } elseif ( is_array( $schema['additionalProperties'] ?? null ) ) {
                    $errors = array_merge( $errors, self::schema_errors( $field, $schema['additionalProperties'], $path . '.' . $key ) );
                }
            }
        }
        if ( is_array( $value ) && isset( $schema['items'] ) ) {
            foreach ( $value as $index => $item ) {
                $errors = array_merge( $errors, self::schema_errors( $item, $schema['items'], $path . '[' . $index . ']' ) );
            }
        }

        return $errors;
    }

    /**
     * The JSON type of a decoded value.
     *
     * @since 1.0.0
     *
     * @param mixed $value JSON decoded value.
     *
     * @return string Type name.
     */
    private static function json_type( $value ): string {
        if ( null === $value ) {
            return 'null';
        }
        if ( is_bool( $value ) ) {
            return 'boolean';
        }
        if ( is_int( $value ) ) {
            return 'integer';
        }
        if ( is_float( $value ) ) {
            return 'number';
        }
        if ( is_string( $value ) ) {
            return 'string';
        }

        return is_array( $value ) ? 'array' : 'object';
    }

    /**
     * Schema types with what they accept: an integer is also a number.
     *
     * @since 1.0.0
     *
     * @param string[] $types Schema types.
     *
     * @return string[] JSON types accepted.
     */
    private static function types( array $types ): array {
        if ( in_array( 'number', $types, true ) ) {
            $types[] = 'integer';
        }

        return $types;
    }
}
