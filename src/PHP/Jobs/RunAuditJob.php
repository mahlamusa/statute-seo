<?php
namespace SeoMaestro\Jobs;

use SeoMaestro\Plugin;
use SeoMaestro\Utils\Logger;

/**
 * Background job: run local SEO audit and fire Content AI webhook (fire-and-forget).
 */
class RunAuditJob {

    /**
     * Run audit for a single post (local audit + webhook).
     *
     * @param int $post_id Post ID.
     */
    public static function execute( $post_id ): void {
        if ( ! get_post( $post_id ) ) {
            Logger::log( 'audit', 'error', array( 'post_id' => $post_id, 'message' => 'Post not found' ) );
            return;
        }

        $lock_key = 'seo_maestro_audit_lock_' . $post_id;
        if ( get_transient( $lock_key ) ) {
            Logger::log( 'audit', 'skipped', array( 'post_id' => $post_id, 'message' => 'Audit already running' ) );
            return;
        }
        set_transient( $lock_key, 1, 120 );

        Logger::log( 'audit', 'start', array( 'post_id' => $post_id ) );

        $audit = Plugin::get_instance()->get_audit_service()->run_quick_audit( $post_id );
        if ( ! empty( $audit['error'] ) ) {
            delete_transient( $lock_key );
            Logger::log( 'audit', 'error', array( 'post_id' => $post_id, 'message' => $audit['error'] ) );
            return;
        }

        update_post_meta( $post_id, '_seo_maestro_audit_data', $audit );
        update_post_meta( $post_id, '_seo_maestro_last_audit', current_time( 'mysql' ) );
        if ( isset( $audit['score'] ) ) {
            update_post_meta( $post_id, '_seo_maestro_score', (int) $audit['score'] );
        }
        Logger::log( 'audit', 'success', array( 'post_id' => $post_id, 'score' => isset( $audit['score'] ) ? $audit['score'] : null ) );
        delete_transient( $lock_key );

        $webhook_url = apply_filters( 'seo_maestro_content_ai_webhook_url', 'http://localhost:5678/webhook/seo-audit' );
        if ( is_string( $webhook_url ) && '' !== $webhook_url ) {
            $callback_url = rest_url( 'seo-maestro/v1/posts/' . $post_id . '/ai-audit' );
            Logger::log( 'audit_webhook', 'sent', array( 'post_id' => $post_id, 'webhook_url' => $webhook_url ) );
            $url_to_audit = get_permalink( $post_id );
            wp_remote_post(
                $webhook_url,
                array(
                    'blocking' => false,
                    'body'     => wp_json_encode(
                        array(
                            'url'          => $url_to_audit ? $url_to_audit : home_url(),
                            'post_id'      => $post_id,
                            'callback_url' => $callback_url,
                        )
                    ),
                    'headers'  => array( 'Content-Type' => 'application/json' ),
                    'timeout'  => 0.01,
                )
            );
        } else {
            Logger::log( 'audit_webhook', 'skipped', array( 'post_id' => $post_id, 'reason' => 'No webhook URL configured' ) );
        }
    }
}
