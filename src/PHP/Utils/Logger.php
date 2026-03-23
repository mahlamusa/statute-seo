<?php
namespace SeoMaestro\Utils;

/**
 * Append-only log stored in options (action, status, data).
 */
class Logger {

    const OPTION_KEY  = 'seo_maestro_logs';
    const MAX_ENTRIES = 500;

    /**
     * Append one log entry.
     *
     * @param string $action Action name (e.g. optimize, migrate).
     * @param string $status Status (e.g. success, error).
     * @param array  $data   Optional payload.
     */
    public static function log( $action, $status, $data = array() ): void {
        $logs = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $logs ) ) {
            $logs = array();
        }
        $logs[] = array(
            'action'    => $action,
            'status'    => $status,
            'timestamp' => current_time( 'mysql' ),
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
}
