<?php
namespace StatuteSeo\Jobs;

use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Utils\Logger;
use Throwable;

/**
 * Background batch job for site-wide SEO audit.
 * Registered on the statute_seo_site_audit_batch hook.
 */
class SiteAuditBatchJob {

    /**
     * Execute a batch of the site audit.
     *
     * @param int $offset     Offset into the post list.
     * @param int $batch_size Number of posts to process.
     */
    public static function execute( $offset, $batch_size ): void {
        $offset     = (int) $offset;
        $batch_size = (int) $batch_size;

        Logger::log(
            'site_audit_batch',
            'start',
            array(
                'offset'     => $offset,
                'batch_size' => $batch_size,
            )
        );

        try {
            $service = new SiteAuditEngine();
            $service->process_batch( $offset, $batch_size );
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
