<?php
namespace StatuteSeo\Jobs;

use StatuteSeo\Plugin;
use StatuteSeo\Utils\Logger;

/**
 * Action Scheduler job: run on-site audit for a single post.
 *
 * Stores the new _statute_seo_audit_data array shape produced by AuditEngine.
 * The legacy AI webhook dispatch was removed in Phase B; AI audit results now
 * arrive via the Statute Cloud webhook callback handled by Cloud\WebhookReceiver.
 *
 * @since 1.0.0 Refactored to call AuditEngine via Plugin::get_audit_service();
 *              removed legacy AI webhook dispatch (replaced by Cloud connector).
 */
class RunAuditJob {

    /**
     * Execute the audit for a single post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public static function execute( $post_id ): void {
        if ( ! get_post( $post_id ) ) {
            Logger::log(
                'audit',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => 'Post not found',
                )
            );
            return;
        }

        $lock_key = 'statute_seo_audit_lock_' . $post_id;
        if ( get_transient( $lock_key ) ) {
            Logger::log(
                'audit',
                'skipped',
                array(
                    'post_id' => $post_id,
                    'message' => 'Audit already running',
                )
            );
            return;
        }
        set_transient( $lock_key, 1, 120 );

        Logger::log( 'audit', 'start', array( 'post_id' => $post_id ) );

        $audit = Plugin::get_instance()->get_audit_service()->run_quick_audit( (int) $post_id );
        if ( ! empty( $audit['error'] ) ) {
            delete_transient( $lock_key );
            Logger::log(
                'audit',
                'error',
                array(
                    'post_id' => $post_id,
                    'message' => $audit['error'],
                )
            );
            return;
        }

        // Storage is JSON-encoded because _statute_seo_audit_data meta is registered as type=string with wp_kses_post sanitize.
        // Readers in ContentController::get_audit_details/audit_post decode on access.
        update_post_meta( $post_id, '_statute_seo_audit_data', wp_json_encode( $audit ) );
        update_post_meta( $post_id, '_statute_seo_last_audit', current_time( 'mysql' ) );
        if ( isset( $audit['score'] ) ) {
            update_post_meta( $post_id, '_statute_seo_score', (int) $audit['score'] );
        }
        Logger::log(
            'audit',
            'success',
            array(
                'post_id' => $post_id,
                'score'   => isset( $audit['score'] ) ? $audit['score'] : null,
            )
        );
        delete_transient( $lock_key );
    }
}
