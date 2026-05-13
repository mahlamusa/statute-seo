<?php
/**
 * SiteAuditBatchJob — processes one batch of the site-wide audit.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Utils\Logger;
use Throwable;

/**
 * Background batch job for site-wide SEO audit.
 *
 * Each batch processes a fixed number of posts; on completion the engine
 * enqueues the next batch via the dispatcher, forming a self-extending chain
 * that terminates when all posts have been audited.
 *
 * @since 1.0.0 Refactored onto JobInterface/AbstractJob.
 */
class SiteAuditBatchJob extends AbstractJob {

    /**
     * Offset into the post list for this batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $offset = 0;

    /**
     * Number of posts to process in this batch.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $batch_size = 0;

    /**
     * Construct a job instance for dispatch.
     *
     * @since 1.0.0
     *
     * @param int $offset     Offset into the post list.
     * @param int $batch_size Number of posts to process.
     */
    public function __construct( int $offset = 0, int $batch_size = 0 ) {
        $this->offset     = $offset;
        $this->batch_size = $batch_size;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_hook(): string {
        return 'statute_seo_site_audit_batch';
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
        return array( $this->offset, $this->batch_size );
    }

    /**
     * Execute one batch of the site audit.
     *
     * Catches and logs Throwable so a single bad batch doesn't break the chain;
     * the next batch is enqueued by SiteAuditEngine after each successful pass.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Variadic [offset, batch_size] from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $offset     = isset( $args[0] ) ? (int) $args[0] : 0;
        $batch_size = isset( $args[1] ) ? (int) $args[1] : 0;

        Logger::log(
            'site_audit_batch',
            'start',
            array(
                'offset'     => $offset,
                'batch_size' => $batch_size,
            )
        );

        try {
            $engine = new SiteAuditEngine();
            $engine->process_batch( $offset, $batch_size );
        } catch ( Throwable $e ) {
            Logger::log(
                'site_audit_batch',
                'error',
                array(
                    'offset'  => $offset,
                    'message' => $e->getMessage(),
                )
            );
        }
    }
}
