<?php
/**
 * Statute Cloud bulk-optimize job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed bulk-optimize job callbacks from Statute Cloud.
 *
 * Iterates over per-post results in the payload and delegates each to
 * OptimizeJobHandler so post meta is updated consistently.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
final class BulkOptimizeHandler {

    /**
     * Handle a completed bulk-optimize webhook payload.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return void
     */
    public static function handle( array $payload ): void {
        if ( empty( $payload['results'] ) || ! is_array( $payload['results'] ) ) {
            return;
        }

        foreach ( $payload['results'] as $result ) {
            if ( ! is_array( $result ) || empty( $result['post_id'] ) ) {
                continue;
            }
            $post_id = (int) $result['post_id'];
            if ( $post_id < 1 ) {
                continue;
            }
            OptimizeJobHandler::handle( $post_id, $result );
        }
    }
}
