<?php
/**
 * Statute SEO - Realtime Service.
 *
 * Static service for broadcasting real-time events to users.
 */
namespace StatuteSeo\Services;

/**
 * RealtimeService class for broadcasting events.
 */
class RealtimeService {

    /**
     * Broadcast an event to a specific user.
     *
     * @param int    $user_id User ID to broadcast to.
     * @param string $type    Event type.
     * @param array  $data    Event data.
     * @return bool True if broadcast was attempted successfully, false otherwise.
     */
    public static function broadcast( int $user_id, string $type, array $data ): bool {
        // Validate user ID.
        if ( $user_id < 1 ) {
            return false;
        }

        // Validate event type.
        if ( empty( $type ) || strlen( $type ) > 50 ) {
            return false;
        }

        // Limit data size to prevent memory issues.
        if ( count( $data, COUNT_RECURSIVE ) > 1000 ) {
            return false;
        }

        // Use WordPress HTTP to post to internal endpoint.
        $url = rest_url( 'statute-seo/v1/broadcast' );

        // Validate URL was generated correctly.
        if ( empty( $url ) ) {
            return false;
        }

        $result = wp_remote_post(
            $url,
            array(
                'blocking' => false, // Fire and forget.
                'timeout'  => 5, // 5 second timeout even for non-blocking.
                'headers'  => array(
                    'X-SEO-Maestro-Internal' => wp_hash( 'statute_seo_internal', 'nonce' ),
                    'Content-Type'           => 'application/json',
                ),
                'body'     => wp_json_encode(
                    array(
                        'user_id' => $user_id,
                        'type'    => $type,
                        'data'    => $data,
                    )
                ),
            )
        );

        // For non-blocking requests, we can't check the result.
        // But wp_remote_post returns a WP_Error on configuration issues.
        return ! is_wp_error( $result );
    }

    /**
     * Broadcast bulk optimization progress.
     *
     * @param int   $user_id    User ID.
     * @param int   $total     Total items.
     * @param int   $completed Completed items.
     * @param int   $failed    Failed items.
     * @param array $statuses  Post-specific statuses.
     * @param bool  $active    Whether operation is still active.
     */
    public static function broadcast_bulk_progress(
        int $user_id,
        int $total,
        int $completed,
        int $failed,
        array $statuses = array(),
        bool $active = true
    ): void {
        self::broadcast(
            $user_id,
            'bulk_progress',
            array(
                'total'         => $total,
                'completed'     => $completed,
                'failed'        => $failed,
                'post_statuses' => $statuses,
                'active'        => $active,
            )
        );
    }

    /**
     * Broadcast SEO score update.
     *
     * @param int $user_id User ID.
     * @param int $post_id Post ID.
     * @param int $score   SEO score.
     */
    public static function broadcast_score_update( int $user_id, int $post_id, int $score ): void {
        self::broadcast(
            $user_id,
            'score_update',
            array(
                'post_id' => $post_id,
                'score'   => $score,
            )
        );
    }

    /**
     * Broadcast audit completion.
     *
     * @param int   $user_id User ID.
     * @param int   $post_id Post ID.
     * @param array $results Audit results.
     */
    public static function broadcast_audit_complete( int $user_id, int $post_id, array $results ): void {
        self::broadcast(
            $user_id,
            'audit_complete',
            array(
                'post_id'  => $post_id,
                'score'    => $results['score'] ?? 0,
                'criteria' => $results['criteria'] ?? array(),
            )
        );
    }

    /**
     * Store bulk status in transient.
     *
     * @param int   $user_id User ID.
     * @param array $status  Status data.
     * @return bool True if set successfully, false otherwise.
     */
    public static function set_bulk_status( int $user_id, array $status ): bool {
        if ( $user_id < 1 ) {
            return false;
        }

        // Limit status data size.
        if ( count( $status, COUNT_RECURSIVE ) > 100 ) {
            return false;
        }

        // Transient name is within WordPress limits (max 172 chars for non-site-wide).
        $transient_key = "statute_seo_bulk_status_{$user_id}";
        if ( strlen( $transient_key ) > 172 ) {
            return false;
        }

        return set_transient( $transient_key, $status, HOUR_IN_SECONDS );
    }

    /**
     * Get bulk status from transient.
     *
     * @param int $user_id User ID.
     * @return array|null Status data or null if not found.
     */
    public static function get_bulk_status( int $user_id ): ?array {
        if ( $user_id < 1 ) {
            return null;
        }

        $status = get_transient( "statute_seo_bulk_status_{$user_id}" );

        return is_array( $status ) ? $status : null;
    }

    /**
     * Clear bulk status.
     *
     * @param int $user_id User ID.
     * @return bool True if deleted, false otherwise.
     */
    public static function clear_bulk_status( int $user_id ): bool {
        if ( $user_id < 1 ) {
            return false;
        }

        return delete_transient( "statute_seo_bulk_status_{$user_id}" );
    }
}
