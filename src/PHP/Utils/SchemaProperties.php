<?php
/**
 * Removes empty properties from a schema entity.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Drops properties a schema entity has no value for.
 *
 * Used by the per-post rich snippet schema, whose builders set every
 * property of the type and leave an empty string for a field the author
 * did not fill in. Search engines read an empty string as a value, so an
 * empty `address` or `telephone` is worse than none.
 *
 * @since 1.0.0
 */
final class SchemaProperties {

    /**
     * Remove empty string properties from an entity and its nested objects.
     *
     * Only empty strings count as empty, so `0`, `'0'` and `false` stay. A
     * nested object left with nothing but its `@type` is removed too, and a
     * list keeps its items in order without gaps.
     *
     * @since 1.0.0
     *
     * @param array<string|int, mixed> $entity Schema entity.
     *
     * @return array<string|int, mixed> Entity without empty properties.
     */
    public static function without_empty( array $entity ): array {
        $is_list = array_keys( $entity ) === range( 0, count( $entity ) - 1 );
        $clean   = array();
        foreach ( $entity as $key => $value ) {
            if ( '' === $value ) {
                continue;
            }
            if ( is_array( $value ) ) {
                $value = self::without_empty( $value );
                if ( array() === $value || array( '@type' ) === array_keys( $value ) ) {
                    continue;
                }
            }
            $clean[ $key ] = $value;
        }

        return $is_list ? array_values( $clean ) : $clean;
    }
}
