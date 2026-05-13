<?php
namespace StatuteSeo\Services\Audit;

/**
 * Common interface for all audit service clients (built-in and external).
 */
interface AuditClientInterface {

    /**
     * Start an audit for a post URL.
     *
     * @param string $url          The URL to audit.
     * @param string $callback_url Webhook callback URL for async results.
     * @return array{audit_id?: string, error?: string, results?: array}
     */
    public function start_audit( string $url, string $callback_url ): array;

    /**
     * Check audit status by ID (for async services).
     *
     * @param string $audit_id External audit identifier.
     * @return array{status: string, results?: array, error?: string}
     */
    public function get_status( string $audit_id ): array;

    /**
     * Parse incoming webhook/callback results into normalized audit format.
     *
     * @param array $payload Raw payload from the external service.
     * @return array{score?: int, criteria?: array, date?: string, findings?: array, source?: string}
     */
    public function parse_results( array $payload ): array;
}
