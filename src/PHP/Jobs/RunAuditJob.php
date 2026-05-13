<?php
/**
 * RunAuditJob — runs the on-site audit for a single post.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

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
 * @since 1.0.0 Refactored onto JobInterface/AbstractJob; handler is now an
 *              instance method (handle()), not a static execute().
 */
class RunAuditJob extends AbstractJob {

    /**
     * Args holder so get_args() and the actual handler agree on shape.
     *
     * Set by the constructor when this job instance is created for dispatch;
     * unused for the singleton instance registered at bootstrap.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $post_id = 0;

    /**
     * Construct a job instance for dispatch.
     *
     * Pass the post_id to enqueue an audit; pass nothing to obtain the
     * registration-time singleton.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post to audit. Defaults to 0 for the registration singleton.
     */
    public function __construct( int $post_id = 0 ) {
        $this->post_id = $post_id;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_run_audit_post';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return 'statute-seo-audit';
    }

    /**
     * Arguments for this job instance.
     *
     * @since 1.0.0
     *
     * @return array<int, int>
     */
    public function get_args(): array {
        return array( $this->post_id );
    }

    /**
     * Execute the audit for a single post.
     *
     * Acquires a per-post execution lock via transient to prevent two AS
     * workers from running adjacent audits of the same post concurrently.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Variadic [post_id] from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $post_id = isset( $args[0] ) ? (int) $args[0] : 0;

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

        $this->with_lock(
            'statute_seo_audit_lock_' . $post_id,
            120,
            function () use ( $post_id ): void {
                $this->audit_post( $post_id );
            },
            static function () use ( $post_id ): void {
                Logger::log(
                    'audit',
                    'skipped',
                    array(
                        'post_id' => $post_id,
                        'message' => 'Audit already running',
                    )
                );
            }
        );
    }

    /**
     * Run the audit and persist results.
     *
     * Extracted from handle() so the lock helper can wrap exactly the work
     * that must be serialized per post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private function audit_post( int $post_id ): void {
        Logger::log( 'audit', 'start', array( 'post_id' => $post_id ) );

        $audit = Plugin::get_instance()->get_audit_service()->run_quick_audit( $post_id );
        if ( ! empty( $audit['error'] ) ) {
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

        // _statute_seo_audit_data meta is registered as type=string with wp_kses_post sanitize,
        // so the array shape from AuditEngine has to be JSON-encoded for storage. Readers in
        // ContentController::get_audit_details/audit_post decode on access.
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
    }
}
