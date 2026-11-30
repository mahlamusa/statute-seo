<?php
/**
 * BulkAuditFanOutJob — queues the SEO audits of a bulk audit.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Background job that queues one {@see RunAuditJob} per post of a bulk audit.
 *
 * Queueing hundreds of audit jobs takes seconds, so the bulk audit ability
 * queues this one job instead and returns at once. The posts were already
 * checked when the ability ran (the user may edit them and Statute SEO
 * tracks their type), so this job queues them as given.
 *
 * @since 1.0.0
 */
class BulkAuditFanOutJob extends AbstractJob {

    /**
     * Posts to audit.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private array $post_ids;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Posts to audit. Leave empty when registering the hook handler.
     */
    public function __construct( array $post_ids = array() ) {
        $this->post_ids = $post_ids;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_bulk_audit_fan_out';
    }

    /**
     * Action Scheduler group, the one of the audits it queues.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_group(): string {
        return ( new RunAuditJob() )->get_group();
    }

    /**
     * Arguments passed to Action Scheduler.
     *
     * @since 1.0.0
     *
     * @return array{0: int[]}
     */
    public function get_args(): array {
        return array( $this->post_ids );
    }

    /**
     * Queue the audit of each post.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args First arg is the list of post IDs.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        foreach ( array_filter( array_map( 'absint', (array) ( $args[0] ?? array() ) ) ) as $post_id ) {
            JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
        }
    }
}
