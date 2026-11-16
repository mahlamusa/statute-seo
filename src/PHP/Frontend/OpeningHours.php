<?php
namespace StatuteSeo\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Turns opening hours lines such as "Mo-Fr 09:00-17:00" into OpeningHoursSpecification entities.
 *
 * The Local SEO settings store one line per entry in the schema.org
 * openingHours text format: two-letter day codes, single days or ranges
 * separated by commas, then an opening and closing time. Lines that do not
 * match are dropped.
 *
 * @since 1.0.0
 */
class OpeningHours {

    /**
     * Two-letter day codes mapped to schema.org day names, in week order.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const DAYS = array(
        'Mo' => 'Monday',
        'Tu' => 'Tuesday',
        'We' => 'Wednesday',
        'Th' => 'Thursday',
        'Fr' => 'Friday',
        'Sa' => 'Saturday',
        'Su' => 'Sunday',
    );

    /**
     * Build OpeningHoursSpecification entities from opening hours lines.
     *
     * @since 1.0.0
     *
     * @param mixed $lines Stored opening hours, expected to be a list of strings.
     *
     * @return array<int, array<string, mixed>> Specifications for the valid lines.
     */
    public static function to_specification( $lines ): array {
        if ( ! is_array( $lines ) ) {
            return array();
        }

        $spec = array();
        foreach ( $lines as $line ) {
            $entry = is_string( $line ) ? self::parse_line( $line ) : array();
            if ( ! empty( $entry ) ) {
                $spec[] = $entry;
            }
        }

        return $spec;
    }

    /**
     * Parse one opening hours line.
     *
     * @since 1.0.0
     *
     * @param string $line Line such as "Mo-Fr 09:00-17:00" or "Sa,Su 10:00-14:00".
     *
     * @return array<string, mixed> Specification, or an empty array when the line is invalid.
     */
    private static function parse_line( string $line ): array {
        if ( ! preg_match( '/^\s*([A-Za-z,\-\s]+?)\s+([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-3]):([0-5]\d)\s*$/', $line, $m ) ) {
            return array();
        }

        $days = self::parse_days( $m[1] );
        if ( empty( $days ) ) {
            return array();
        }

        return array(
            '@type'     => 'OpeningHoursSpecification',
            'dayOfWeek' => $days,
            'opens'     => sprintf( '%02d:%s', (int) $m[2], $m[3] ),
            'closes'    => sprintf( '%02d:%s', (int) $m[4], $m[5] ),
        );
    }

    /**
     * Expand a day list such as "Mo-Fr" or "Mo,We,Fr" into schema.org day names.
     *
     * @since 1.0.0
     *
     * @param string $days Comma-separated day codes and day ranges.
     *
     * @return array<int, string> Day names in week order, or an empty array when any part is invalid.
     */
    private static function parse_days( string $days ): array {
        $codes  = array_keys( self::DAYS );
        $picked = array();

        foreach ( explode( ',', $days ) as $part ) {
            $range = array_map( 'trim', explode( '-', $part ) );
            $range = array_map( 'ucfirst', array_map( 'strtolower', $range ) );
            if ( count( $range ) > 2 ) {
                return array();
            }

            $from = array_search( $range[0], $codes, true );
            $to   = array_search( end( $range ), $codes, true );
            if ( false === $from || false === $to || $to < $from ) {
                return array();
            }

            for ( $i = $from; $i <= $to; $i++ ) {
                $picked[ $i ] = self::DAYS[ $codes[ $i ] ];
            }
        }

        ksort( $picked );

        return array_values( $picked );
    }
}
