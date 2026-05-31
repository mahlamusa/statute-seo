<?php
/**
 * Statute SEO - Real-time SSE Controller.
 *
 * Provides Server-Sent Events endpoint for real-time updates.
 */
namespace StatuteSeo\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * RealtimeController - SSE endpoint for real-time updates.
 */
class RealtimeController {

    /**
     * Register routes.
     */
    public function register_routes(): void {
        // SSE endpoint for streaming events.
        register_rest_route(
            'statute-seo/v1',
            '/realtime',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'stream_events' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        // Internal broadcast endpoint.
        register_rest_route(
            'statute-seo/v1',
            '/broadcast',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'broadcast_event' ),
                'permission_callback' => array( $this, 'verify_internal_request' ),
            )
        );

        // Bulk optimization status endpoint.
        register_rest_route(
            'statute-seo/v1',
            '/bulk-status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_bulk_status' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        // Cancel bulk operation endpoint.
        register_rest_route(
            'statute-seo/v1',
            '/bulk-cancel',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'cancel_bulk' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Stream events via SSE.
     *
     * @param WP_REST_Request $request Request object.
     */
    public function stream_events( WP_REST_Request $request ): void {
        $user_id = get_current_user_id();

        // Set headers for SSE.
        header( 'Content-Type: text/event-stream' );
        header( 'Cache-Control: no-cache' );
        header( 'Connection: keep-alive' );
        header( 'X-Accel-Buffering: no' ); // Disable nginx buffering.

        // Disable time limit for long-running connection.
        if ( ! wp_doing_ajax() ) {
            set_time_limit( 0 );
        }

        // Send initial connection event.
        $this->send_event( 'connected', array( 'user_id' => $user_id ) );

        $last_event_id      = (int) $request->get_header( 'Last-Event-ID' );
        $heartbeat_interval = 15; // Seconds.
        $start_time         = time();
        $timeout            = 300; // 5 minute max connection.

        while ( true ) {
            // Check timeout.
            if ( time() - $start_time > $timeout ) {
                $this->send_event( 'timeout', array( 'message' => 'Connection timeout' ) );
                break;
            }

            // Check for user's pending events.
            $events = $this->get_pending_events( $user_id, $last_event_id );

            foreach ( $events as $event ) {
                $this->send_event( $event['type'], $event['data'], $event['id'] );
                $last_event_id = $event['id'];
            }

            // Heartbeat to keep connection alive.
            if ( 0 === count( $events ) ) {
                $this->send_event( 'heartbeat', array( 'time' => time() ) );
            }

            // Flush output.
            if ( ob_get_level() > 0 ) {
                ob_flush();
            }
            flush();

            // Sleep before next iteration.
            sleep( 1 );

            // Check if client disconnected.
            if ( connection_aborted() ) {
                break;
            }
        }

        exit;
    }

    /**
     * Send an SSE event.
     *
     * SSE wire format: `id:`, `event:`, and `data:` lines separated by newlines.
     * $id is coerced through %d, $type through sanitize_key() (the SSE protocol
     * requires the event name be an opaque identifier), and $data is encoded
     * with wp_json_encode() which escapes control chars.
     *
     * @param string   $type Event type slug.
     * @param array    $data Event data, JSON-encoded on the wire.
     * @param int|null $id   Optional event ID.
     *
     * @return void
     */
    private function send_event( string $type, array $data, ?int $id = null ): void {
        if ( null !== $id ) {
            echo 'id: ' . (int) $id . "\n";
        }
        echo 'event: ' . sanitize_key( $type ) . "\n";
        echo 'data: ' . wp_json_encode( $data ) . "\n\n";
    }

    /**
     * Get pending events for a user.
     *
     * @param int $user_id User ID.
     * @param int $last_id Last received event ID.
     *
     * @return array Pending events.
     */
    private function get_pending_events( int $user_id, int $last_id ): array {
        $events = get_transient( "statute_seo_events_{$user_id}" );

        if ( ! is_array( $events ) ) {
            return array();
        }

        return array_filter(
            $events,
            function ( $event ) use ( $last_id ) {
                return $event['id'] > $last_id;
            }
        );
    }

    /**
     * Broadcast an event to a specific user.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function broadcast_event( WP_REST_Request $request ): WP_REST_Response {
        $user_id = (int) $request->get_param( 'user_id' );
        $type    = sanitize_text_field( $request->get_param( 'type' ) );
        $data    = $request->get_param( 'data' );

        // Validate required parameters.
        if ( ! $user_id || $user_id < 1 ) {
            return new WP_REST_Response( array( 'error' => 'Invalid user ID' ), 400 );
        }

        if ( empty( $type ) || strlen( $type ) > 50 ) {
            return new WP_REST_Response( array( 'error' => 'Invalid event type' ), 400 );
        }

        // Validate user exists.
        if ( ! get_user_by( 'id', $user_id ) ) {
            return new WP_REST_Response( array( 'error' => 'User not found' ), 404 );
        }

        // Verify internal request.
        $internal_key = $request->get_header( 'X-SEO-Maestro-Internal' );
        if ( wp_hash( 'statute_seo_internal', 'nonce' ) !== $internal_key ) {
            return new WP_REST_Response( array( 'error' => 'Unauthorized' ), 403 );
        }

        // Validate and sanitize data.
        if ( ! is_array( $data ) ) {
            $data = array();
        }

        // Limit data size to prevent memory issues (max 100 keys, recursive sanitization, max 3 levels deep).
        $data = $this->sanitize_event_data( $data, 3 );

        $events = get_transient( "statute_seo_events_{$user_id}" );

        if ( ! is_array( $events ) ) {
            $events = array();
        }

        // Generate unique event ID with more entropy.
        $event = array(
            'id'        => uniqid( 'evt_', true ),
            'type'      => $type,
            'data'      => $data,
            'timestamp' => current_time( 'mysql' ),
        );

        $events[] = $event;

        // Keep only last 100 events.
        $events = array_slice( $events, -100 );

        set_transient( "statute_seo_events_{$user_id}", $events, HOUR_IN_SECONDS );

        return new WP_REST_Response(
            array(
                'success'  => true,
                'event_id' => $event['id'],
            ),
            200
        );
    }

    /**
     * Get bulk optimization status.
     *
     * @param WP_REST_Request $request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_bulk_status( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature; user is derived from session.
        $user_id = get_current_user_id();
        $status  = get_transient( "statute_seo_bulk_status_{$user_id}" );

        if ( ! $status ) {
            return new WP_REST_Response(
                array(
                    'active'  => false,
                    'message' => 'No bulk operation in progress',
                )
            );
        }

        return new WP_REST_Response( $status );
    }

    /**
     * Cancel bulk operation.
     *
     * @param WP_REST_Request $request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function cancel_bulk( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature; user is derived from session.
        $user_id = get_current_user_id();
        $status  = get_transient( "statute_seo_bulk_status_{$user_id}" );

        if ( $status ) {
            $status['cancelled'] = true;
            $status['active']    = false;
            set_transient( "statute_seo_bulk_status_{$user_id}", $status, HOUR_IN_SECONDS );
        }

        return new WP_REST_Response( array( 'success' => true ) );
    }

    /**
     * Check permission.
     *
     * @param WP_REST_Request $request Request object (unused).
     *
     * @return bool
     */
    public function check_permission( WP_REST_Request $request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST permission_callback signature.
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Verify internal request via hash header.
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return bool
     */
    public function verify_internal_request( WP_REST_Request $request ): bool {
        $internal_key = $request->get_header( 'X-SEO-Maestro-Internal' );

        if ( empty( $internal_key ) ) {
            return false;
        }

        $expected = wp_hash( 'statute_seo_internal', 'nonce' );

        // Use hash_equals to prevent timing attacks.
        return hash_equals( $expected, $internal_key );
    }

    /**
     * Recursively sanitize event data.
     *
     * @param array $data  Data to sanitize.
     * @param int   $depth Maximum depth.
     * @param int   $level Current depth level.
     *
     * @return array Sanitized data.
     */
    private function sanitize_event_data( array $data, int $depth = 3, int $level = 0 ): array {
        if ( $level >= $depth || count( $data ) > 100 ) {
            return array();
        }

        $sanitized = array();
        $count     = 0;

        foreach ( $data as $key => $value ) {
            // Limit to 100 keys.
            if ( $count++ >= 100 ) {
                break;
            }

            // Sanitize key.
            $key = sanitize_text_field( (string) $key );

            if ( is_array( $value ) ) {
                $sanitized[ $key ] = $this->sanitize_event_data( $value, $depth, $level + 1 );
            } elseif ( is_string( $value ) ) {
                // Limit string length to 10KB.
                $sanitized[ $key ] = substr( sanitize_textarea_field( $value ), 0, 10240 );
            } elseif ( is_numeric( $value ) || is_bool( $value ) || is_null( $value ) ) {
                $sanitized[ $key ] = $value;
            }
            // Skip other types (objects, resources).
        }

        return $sanitized;
    }
}
