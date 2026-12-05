<?php
/**
 * Site-level cloud audit for the Site Auditor.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Jobs\CloudAuditHandler;
use StatuteSeo\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the site-level cloud audit and reports its state and stored result.
 *
 * The cloud audit asks Statute Cloud for the site's authority, backlinks
 * and referring domains, from DataForSEO backlink data. The result
 * arrives by webhook and the cloud audit handler stores it in the
 * `statute_seo_cloud_audit` option. This service submits the job, remembers
 * the run and turns the stored result into the shape the Site Auditor shows.
 *
 * @since 1.0.0
 */
class SiteCloudAudit {

    /**
     * Option name of the lock held while a cloud audit is submitted.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const START_LOCK = 'statute_seo_cloud_audit_start_lock';

    /**
     * Error code of a start refused because a cloud audit is already running.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RUNNING = 'cloud_audit_running';

    /**
     * Seconds after which the start lock counts as left behind by a request that died.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const START_LOCK_STALE_AFTER = MINUTE_IN_SECONDS;

    /**
     * Maximum rows of top pages and top keywords returned to the browser.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ROWS = 10;

    /**
     * Summary metrics Statute Cloud reports, each an integer or null.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const SUMMARY_KEYS = array(
        'authority',
        'backlinks',
        'referring_domains',
        'organic_traffic_estimate',
        'organic_keywords_estimate',
    );

    /**
     * Cloud API client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Latest run record.
     *
     * @since 1.0.0
     *
     * @var CloudAuditRun
     */
    private CloudAuditRun $run;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient     $api Cloud API client.
     * @param CloudAuditRun $run Latest run record.
     */
    public function __construct( ApiClient $api, CloudAuditRun $run ) {
        $this->api = $api;
        $this->run = $run;
    }

    /**
     * Build the service with the plugin's shared API client.
     *
     * @since 1.0.0
     *
     * @return self Service.
     */
    public static function create(): self {
        return new self( Plugin::get_instance()->get_cloud_api(), new CloudAuditRun() );
    }

    /**
     * Submit a site-level cloud audit.
     *
     * Refuses while the previous run is still waiting for its result, or
     * while another request is submitting one (an {@see OptionLock} held
     * from the check until the run is recorded), so a second click or a
     * second tab does not spend credits twice.
     *
     * @since 1.0.0
     *
     * @return array{status: string, message: string, started_at: string, audit: array<string, mixed>|null}|WP_Error State after submitting, or the error.
     */
    public function start(): array|WP_Error {
        $lock = OptionLock::acquire( self::START_LOCK, self::START_LOCK_STALE_AFTER );
        if ( null === $lock ) {
            return $this->running_error();
        }

        // This request may have cached the run before the lock, so read the run another request recorded meanwhile.
        wp_cache_delete( CloudAuditRun::OPTION_KEY, 'options' );
        wp_cache_delete( 'notoptions', 'options' );

        try {
            return $this->start_locked();
        } finally {
            OptionLock::release( self::START_LOCK, $lock );
        }
    }

    /**
     * Submit a site-level cloud audit, while the caller holds the start lock.
     *
     * @since 1.0.0
     *
     * @return array{status: string, message: string, started_at: string, audit: array<string, mixed>|null}|WP_Error State after submitting, or the error.
     */
    private function start_locked(): array|WP_Error {
        if ( 'pending' === $this->state()['status'] ) {
            return $this->running_error();
        }

        $receipt = $this->api->cloud_audit(
            array(
                'site_url' => home_url( '/' ),
                'post_id'  => 0,
                'options'  => array(
                    'depth'             => 'site',
                    'include_backlinks' => true,
                ),
            )
        );

        if ( is_wp_error( $receipt ) ) {
            return $this->unavailable_error( $receipt );
        }

        if ( '' === $receipt->job_id ) {
            return new WP_Error(
                'invalid_response',
                __( 'Statute Cloud returned an unexpected response.', 'statute-seo' ),
                array( 'status' => 502 )
            );
        }

        $this->run->begin( $receipt->job_id );

        return $this->state();
    }

    /**
     * The error for a start while a cloud audit is already running.
     *
     * @since 1.0.0
     *
     * @return WP_Error 409 error.
     */
    private function running_error(): WP_Error {
        return new WP_Error(
            self::RUNNING,
            __( 'A cloud audit is already running. Its result appears here when it is ready.', 'statute-seo' ),
            array( 'status' => 409 )
        );
    }

    /**
     * State of the latest run and the stored result.
     *
     * Status is `pending` while the latest run waits for its webhook,
     * `failed` when it failed or never reported back, `completed` when a
     * stored result exists and `idle` otherwise. The stored result is
     * returned whatever the status, so the previous audit stays visible
     * while a new one runs.
     *
     * @since 1.0.0
     *
     * @return array{status: string, message: string, started_at: string, audit: array<string, mixed>|null} State.
     */
    public function state(): array {
        $stored    = get_option( CloudAuditHandler::SITE_OPTION_KEY, array() );
        $stored    = is_array( $stored ) ? $stored : array();
        $audit     = $this->present( $stored );
        $run       = $this->run->get();
        $stored_id = isset( $stored['job_id'] ) ? (string) $stored['job_id'] : '';

        $state = array(
            'status'     => null === $audit ? 'idle' : 'completed',
            'message'    => '',
            'started_at' => $this->iso_date( $run['started_at'] ),
            'audit'      => $audit,
        );

        if ( '' === $run['job_id'] || $run['job_id'] === $stored_id ) {
            return $state;
        }

        if ( '' !== $run['error'] ) {
            $state['status']  = 'failed';
            $state['message'] = $run['error'];
        } elseif ( null !== PendingJobs::get( $run['job_id'] ) ) {
            $state['status'] = 'pending';
        } else {
            $state['status']  = 'failed';
            $state['message'] = __( 'The cloud audit did not return a result. Try again later.', 'statute-seo' );
        }

        return $state;
    }

    /**
     * Turn a failed submission into the error the Site Auditor shows.
     *
     * When none of Statute Cloud's authority data providers is available the
     * cloud answers 503 `no_provider_available` before charging, and the API
     * client returns that coded answer as a `no_provider_available` error;
     * that is reported as authority data being unavailable instead of the
     * cloud being down. A 404 means the cloud does not offer the cloud audit
     * yet. Any other error, including `cloud_unreachable`, is returned as is.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the API client.
     *
     * @return WP_Error The error to return.
     */
    private function unavailable_error( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        if ( is_array( $data ) && 404 === ( $data['status'] ?? 0 ) ) {
            return new WP_Error(
                'cloud_audit_unavailable',
                __( 'The cloud audit is not available yet.', 'statute-seo' ),
                array( 'status' => 501 )
            );
        }

        if ( 'no_provider_available' === $error->get_error_code() ) {
            return new WP_Error(
                'authority_data_unavailable',
                __( 'Authority data is not available right now. No credits were used. Try again later.', 'statute-seo' ),
                array( 'status' => 503 )
            );
        }

        return $error;
    }

    /**
     * Shape the stored webhook payload for the browser.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $stored Stored webhook payload with its `result` envelope.
     *
     * @return array{audited_at: string, site_url: string, summary: array<string, int|null>, top_pages: array<int, array<string, mixed>>, top_keywords: array<int, array<string, mixed>>}|null Audit, or null when nothing usable is stored.
     */
    private function present( array $stored ): ?array {
        $result = isset( $stored['result'] ) && is_array( $stored['result'] ) ? $stored['result'] : array();
        if ( ! isset( $result['summary'] ) || ! is_array( $result['summary'] ) ) {
            return null;
        }

        $summary = array();
        foreach ( self::SUMMARY_KEYS as $key ) {
            $summary[ $key ] = $this->int_or_null( $result['summary'], $key );
        }

        $audited_at = isset( $result['audited_at'] ) && is_string( $result['audited_at'] ) ? $result['audited_at'] : '';
        if ( '' === $audited_at && isset( $stored['received_at'] ) ) {
            $audited_at = $this->iso_date( (string) $stored['received_at'] );
        }

        return array(
            'audited_at'   => sanitize_text_field( $audited_at ),
            'site_url'     => $this->http_url( $result['site_url'] ?? '' ),
            'summary'      => $summary,
            'top_pages'    => $this->top_pages( $result['top_pages'] ?? array() ),
            'top_keywords' => $this->top_keywords( $result['top_keywords'] ?? array() ),
        );
    }

    /**
     * Top pages with a URL, their estimated traffic and top keyword.
     *
     * @since 1.0.0
     *
     * @param mixed $rows Rows from the stored result.
     *
     * @return array<int, array{url: string, traffic: int|null, keyword: string}> Rows.
     */
    private function top_pages( $rows ): array {
        $pages = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $url = is_array( $row ) ? $this->http_url( $row['url'] ?? '' ) : '';
            if ( '' === $url ) {
                continue;
            }
            $pages[] = array(
                'url'     => $url,
                'traffic' => $this->int_or_null( $row, 'estimated_traffic' ),
                'keyword' => isset( $row['top_keyword'] ) && is_string( $row['top_keyword'] ) ? sanitize_text_field( $row['top_keyword'] ) : '',
            );
            if ( count( $pages ) >= self::MAX_ROWS ) {
                break;
            }
        }

        return $pages;
    }

    /**
     * Top keywords with their position, estimated traffic and ranking URL.
     *
     * @since 1.0.0
     *
     * @param mixed $rows Rows from the stored result.
     *
     * @return array<int, array{keyword: string, position: int|null, traffic: int|null, url: string}> Rows.
     */
    private function top_keywords( $rows ): array {
        $keywords = array();
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $keyword = is_array( $row ) && isset( $row['keyword'] ) && is_string( $row['keyword'] ) ? sanitize_text_field( $row['keyword'] ) : '';
            if ( '' === $keyword ) {
                continue;
            }
            $keywords[] = array(
                'keyword'  => $keyword,
                'position' => $this->int_or_null( $row, 'position' ),
                'traffic'  => $this->int_or_null( $row, 'estimated_traffic' ),
                'url'      => $this->http_url( $row['url'] ?? '' ),
            );
            if ( count( $keywords ) >= self::MAX_ROWS ) {
                break;
            }
        }

        return $keywords;
    }

    /**
     * A URL from the stored result, kept only when it is http or https.
     *
     * The Site Auditor renders these URLs as links, so any other scheme is
     * dropped.
     *
     * @since 1.0.0
     *
     * @param mixed $url URL from the stored result.
     *
     * @return string Sanitized http(s) URL, or empty when missing or another scheme.
     */
    private function http_url( $url ): string {
        return is_string( $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
    }

    /**
     * A numeric value as an integer, or null when missing.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Values.
     * @param string               $key    Key to read.
     *
     * @return int|null Integer, or null when missing or not numeric.
     */
    private function int_or_null( array $values, string $key ): ?int {
        return isset( $values[ $key ] ) && is_numeric( $values[ $key ] ) ? (int) $values[ $key ] : null;
    }

    /**
     * A stored UTC MySQL date as ISO 8601, so the browser reads it as UTC.
     *
     * @since 1.0.0
     *
     * @param string $mysql_date UTC date as `Y-m-d H:i:s`.
     *
     * @return string ISO 8601 date, or empty when missing or invalid.
     */
    private function iso_date( string $mysql_date ): string {
        $time = '' !== $mysql_date ? strtotime( $mysql_date . ' UTC' ) : false;
        return false !== $time ? gmdate( 'c', $time ) : '';
    }
}
