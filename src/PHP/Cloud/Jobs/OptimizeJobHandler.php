<?php
/**
 * Statute Cloud optimize job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Services\RealtimeService;
use StatuteSeo\Meta\MetaFields;
use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Handles completed AI content optimization job callbacks from Statute Cloud.
 *
 * Receives the webhook payload (title, meta_description, h1, focus_keywords,
 * internal_links), writes the values to corresponding post meta keys, and
 * broadcasts a live update via RealtimeService.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
final class OptimizeJobHandler {

    /**
     * Handle a completed AI optimization webhook payload.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id The post that was optimized.
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return void
     */
    public static function handle( int $post_id, array $payload ): void {
        if ( ! get_post( $post_id ) ) {
            return;
        }

        $title = isset( $payload['title'] ) ? Sanitizer::title( (string) $payload['title'] ) : '';
        if ( '' !== $title ) {
            update_post_meta( $post_id, '_statute_seo_title', $title );
        }

        $meta_desc = isset( $payload['meta_description'] ) ? Sanitizer::meta_description( (string) $payload['meta_description'] ) : '';
        if ( '' !== $meta_desc ) {
            update_post_meta( $post_id, '_statute_seo_meta_description', $meta_desc );
        }

        $h1 = isset( $payload['h1'] ) ? sanitize_text_field( (string) $payload['h1'] ) : '';
        if ( '' !== $h1 ) {
            update_post_meta( $post_id, '_statute_seo_h1_tag', $h1 );
        }

        if ( ! empty( $payload['focus_keywords'] ) && is_array( $payload['focus_keywords'] ) ) {
            $keywords = MetaFields::sanitize_keywords( $payload['focus_keywords'] );
            update_post_meta( $post_id, '_statute_seo_focus_keywords', $keywords );
        }

        if ( ! empty( $payload['internal_links'] ) && is_array( $payload['internal_links'] ) ) {
            $links = array_slice( array_map( 'esc_url_raw', $payload['internal_links'] ), 0, 5 );
            update_post_meta( $post_id, '_statute_seo_internal_links', $links );
        }

        update_post_meta( $post_id, '_statute_seo_last_optimization', current_time( 'mysql' ) );

        // Broadcast live update to the post author's open editor sidebar.
        $author_id = (int) get_post_field( 'post_author', $post_id );
        if ( $author_id > 0 ) {
            RealtimeService::broadcast(
                $author_id,
                'optimization_complete',
                array(
                    'post_id' => $post_id,
                    'title'   => $title,
                )
            );
        }
    }
}
