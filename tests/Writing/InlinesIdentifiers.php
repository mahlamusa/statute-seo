<?php
/**
 * Identifier placeholder handling for the in-memory $wpdb stand-ins.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

/**
 * Puts each `%i` argument into the SQL the way core `prepare()` does.
 *
 * The stand-ins tell queries apart by the table name in the SQL and read the
 * value arguments by position, so the table names that the repositories pass
 * as `%i` arguments are written into the SQL, quoted with backticks, and
 * only the value arguments are kept.
 *
 * @since 1.0.0
 */
trait InlinesIdentifiers {

    /**
     * Write the `%i` arguments into the SQL and keep the other arguments.
     *
     * @since 1.0.0
     *
     * @param string            $query SQL with placeholders.
     * @param array<int, mixed> $args  Arguments, in placeholder order.
     *
     * @return array{0: string, 1: array<int, mixed>} SQL with the identifiers in place, and the value arguments.
     */
    protected function inline_identifiers( string $query, array $args ): array {
        $args   = array_values( $args );
        $values = array();
        $sql    = preg_replace_callback(
            '/%([%idsf])/',
            static function ( array $found ) use ( &$args, &$values ): string {
                if ( '%' === $found[1] ) {
                    return $found[0];
                }
                $arg = array_shift( $args );
                if ( 'i' === $found[1] ) {
                    return '`' . $arg . '`';
                }
                $values[] = $arg;

                return $found[0];
            },
            $query
        );

        return array( (string) $sql, array_merge( $values, $args ) );
    }
}
