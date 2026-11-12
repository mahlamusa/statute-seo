<?php
/**
 * Test helper that copies how WordPress slashes and unslashes meta values.
 *
 * @package StatuteSeo\Tests\Support
 * @since   1.0.0 Added so meta stubs unslash like WordPress.
 */

namespace StatuteSeo\Tests\Support;

use Brain\Monkey\Functions;

/**
 * Lets meta stubs behave like the real meta API on backslashes.
 *
 * WordPress runs wp_unslash() on every value handed to update_*_meta(), so a
 * caller has to wp_slash() values that may hold backslashes. Stubs that skip
 * the unslash would let a missing wp_slash() pass unnoticed.
 *
 * @since 1.0.0 Added so meta stubs unslash like WordPress.
 */
trait MetaSlashing {

    /**
     * Stub wp_slash() with the WordPress behaviour.
     *
     * @since 1.0.0 Added so meta stubs unslash like WordPress.
     *
     * @return void
     */
    protected function stub_wp_slash(): void {
        Functions\when( 'wp_slash' )->alias(
            static function ( $value ) {
                return self::map_strings( $value, 'addslashes' );
            }
        );
    }

    /**
     * Unslash a value the way update_*_meta() does before storing it.
     *
     * @since 1.0.0 Added so meta stubs unslash like WordPress.
     *
     * @param mixed $value Value handed to update_*_meta().
     *
     * @return mixed The value WordPress would store.
     */
    protected static function meta_unslash( $value ) {
        return self::map_strings( $value, 'stripslashes' );
    }

    /**
     * Apply a string function to a value and to every string inside an array.
     *
     * @since 1.0.0 Added so meta stubs unslash like WordPress.
     *
     * @param mixed    $value    Value to walk.
     * @param callable $callback String function to apply.
     *
     * @return mixed The value with every string passed through the callback.
     */
    private static function map_strings( $value, callable $callback ) {
        if ( is_array( $value ) ) {
            return array_map(
                static function ( $item ) use ( $callback ) {
                    return self::map_strings( $item, $callback );
                },
                $value
            );
        }

        return is_string( $value ) ? $callback( $value ) : $value;
    }
}
