<?php
namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only log stored in options (action, status, data).
 */
class Logger {

    const OPTION_KEY  = 'statute_seo_logs';
    const MAX_ENTRIES = 500;

    /**
     * Append one log entry.
     *
     * The timestamp is an ISO 8601 UTC time with its offset, so the Logs page
     * shows the right relative time whatever the site and browser time zones.
     *
     * @since 1.0.0
     *
     * @param string $action Action name (e.g. optimize, migrate).
     * @param string $status Status (e.g. success, error).
     * @param array  $data   Optional payload.
     *
     * @return void
     */
    public static function log( $action, $status, $data = array() ): void {
        $logs = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $logs ) ) {
            $logs = array();
        }
        $logs[] = array(
            'action'    => $action,
            'status'    => $status,
            'timestamp' => gmdate( 'c' ),
            'data'      => $data,
        );
        update_option( self::OPTION_KEY, array_slice( $logs, -self::MAX_ENTRIES ) );
    }

    /**
     * Get most recent log entries (newest first).
     *
     * @param int $limit Max entries to return.
     * @return array<int, array{action: string, status: string, timestamp: string, data: array}>
     */
    public static function get_recent( $limit = 50 ) {
        $logs = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $logs ) ) {
            return array();
        }
        return array_slice( array_reverse( $logs ), 0, $limit );
    }

    /**
     * Remove every log entry.
     *
     * @since 1.0.0
     *
     * @return int Number of entries removed.
     */
    public static function clear() {
        $logs    = get_option( self::OPTION_KEY, array() );
        $removed = is_array( $logs ) ? count( $logs ) : 0;
        update_option( self::OPTION_KEY, array(), false );
        return $removed;
    }

    /**
     * Remove log entries older than the given number of days.
     *
     * Entries with an unparseable timestamp are kept; only entries whose
     * timestamp is reliably older than the cutoff are dropped.
     *
     * @since 1.0.0
     *
     * @param int $days Cutoff in days. Must be >= 1.
     *
     * @return int Number of entries removed.
     */
    public static function purge_older_than( $days ) {
        $days = (int) $days;
        if ( $days < 1 ) {
            return 0;
        }
        $logs = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $logs ) || empty( $logs ) ) {
            return 0;
        }
        $cutoff = time() - ( $days * DAY_IN_SECONDS );
        $kept   = array();
        $before = count( $logs );
        foreach ( $logs as $entry ) {
            if ( empty( $entry['timestamp'] ) ) {
                $kept[] = $entry;
                continue;
            }
            $ts = strtotime( (string) $entry['timestamp'] );
            if ( false === $ts ) {
                $kept[] = $entry;
                continue;
            }
            if ( $ts >= $cutoff ) {
                $kept[] = $entry;
            }
        }
        if ( count( $kept ) !== $before ) {
            update_option( self::OPTION_KEY, $kept, false );
        }
        return $before - count( $kept );
    }
}
