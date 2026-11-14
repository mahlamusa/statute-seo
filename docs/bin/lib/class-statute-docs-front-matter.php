<?php
/**
 * Front matter reader for the docs
 *
 * @since 1.0.0
 *
 * @package StatuteSEO\Docs
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Reads the YAML front matter of a docs article
 *
 * @since 1.0.0
 */
class Statute_Docs_Front_Matter {

    /**
     * Split an article into front matter and body
     *
     * Reads the simple YAML the docs use: `key: value` lines, `[a, b]` lists and
     * quoted strings. Trailing `# comments` after unquoted values are dropped.
     *
     * @since 1.0.0
     *
     * @param string $raw The file contents.
     *
     * @return array{0: array<string, mixed>, 1: string} Front matter and body.
     */
    public static function parse( $raw ) {
        $raw = str_replace( "\r\n", "\n", $raw );

        if ( ! preg_match( '/\A---\n(.*?)\n---\n?(.*)\z/s', $raw, $found ) ) {
            return array( array(), $raw );
        }

        $meta = array();

        foreach ( explode( "\n", $found[1] ) as $line ) {
            if ( ! preg_match( '/^([a-z_]+):\s*(.*)$/', $line, $pair ) ) {
                continue;
            }

            $value = trim( $pair[2] );

            if ( '' !== $value && '"' !== $value[0] && "'" !== $value[0] ) {
                $value = trim( preg_replace( '/\s+#.*$/', '', $value ) );
            }

            if ( preg_match( '/^\[(.*)\]$/', $value, $list ) ) {
                $items = array_map( 'trim', explode( ',', $list[1] ) );
                $value = array_values( array_filter( array_map( array( __CLASS__, 'unquote' ), $items ), 'strlen' ) );
            } else {
                $value = self::unquote( $value );
            }

            $meta[ $pair[1] ] = $value;
        }

        return array( $meta, $found[2] );
    }

    /**
     * Remove matching quotes around a YAML scalar
     *
     * @since 1.0.0
     *
     * @param string $value The scalar.
     *
     * @return string The unquoted value.
     */
    public static function unquote( $value ) {
        $value = trim( $value );

        if ( strlen( $value ) >= 2 && ( '"' === $value[0] || "'" === $value[0] ) && substr( $value, -1 ) === $value[0] ) {
            return substr( $value, 1, -1 );
        }

        return $value;
    }
}
