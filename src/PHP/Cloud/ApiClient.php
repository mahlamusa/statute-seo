<?php
/**
 * Statute Cloud API client.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Jobs\AnalyzeReadabilityHandler;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for all Statute Cloud async-job endpoints.
 *
 * Every method submits a job and returns a JobReceipt immediately. The actual
 * result arrives later via webhook callback handled by WebhookReceiver.
 *
 * On 401 the client auto-refreshes the access token once via OAuthClient. On
 * network errors or 5xx responses a 5-minute "cloud unreachable" transient is
 * set so the UI can show a meaningful error without hammering the cloud.
 *
 * @since 1.0.0
 */
class ApiClient {

    /**
     * Transient key used to signal that the cloud is currently unreachable.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const UNREACHABLE_TRANSIENT = 'statute_seo_cloud_unreachable';

    /**
     * WordPress option key for pending jobs, keyed by job_id.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PENDING_JOBS_OPTION = 'statute_seo_pending_jobs';

    /**
     * Request timeout in seconds (fail-closed at 5s).
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMEOUT = 5;

    /**
     * Credential store for reading/writing account tokens.
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

    /**
     * OAuth client for token refresh.
     *
     * @since 1.0.0
     *
     * @var OAuthClient
     */
    private OAuthClient $oauth;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $store Credential store instance.
     * @param OAuthClient     $oauth OAuth client for token refresh.
     */
    public function __construct( CredentialStore $store, OAuthClient $oauth ) {
        $this->store = $store;
        $this->oauth = $oauth;
    }

    /**
     * Retrieve current account information from the cloud.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Account data or error.
     */
    public function get_account(): array|WP_Error {
        $base_url = $this->get_base_url();
        $response = $this->request( 'GET', $base_url . '/v1/account' );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        return $response;
    }

    /**
     * Enqueue an AI audit job for a post.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id The post to audit.
     * @param array<string, mixed> $context Additional context (title, excerpt, content) for the cloud.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function audit_post( int $post_id, array $context = array() ): JobReceipt|WP_Error {
        $base_url = $this->get_base_url();
        $result   = $this->request(
            'POST',
            $base_url . '/v1/jobs/audit',
            array(
                'post_id' => $post_id,
                'context' => $context,
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job( $receipt->job_id, $post_id, 'audit' );

        return $receipt;
    }

    /**
     * Enqueue an AI content optimization job for a post.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload      Optimize request built by OptimizeRequestBuilder (carries post_id).
     * @param string               $content_hash Hash of the post content the request was built from.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function optimize_post( array $payload, string $content_hash ): JobReceipt|WP_Error {
        $result = $this->request( 'POST', $this->get_base_url() . '/v1/jobs/optimize', $payload );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job( $receipt->job_id, (int) ( $payload['post_id'] ?? 0 ), 'optimize', array( 'content_hash' => $content_hash ) );

        return $receipt;
    }

    /**
     * Enqueue a bulk optimization batch: one optimize job per post.
     *
     * Each returned job is stored as its own pending `optimize` job carrying
     * the batch ID and the user who started it, so each per-post webhook
     * applies its result and updates that user's batch progress.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $posts          Optimize requests built by OptimizeRequestBuilder.
     * @param array<int, string>               $content_hashes Content hash per post ID the requests were built from.
     * @param int                              $user_id        User who started the batch.
     *
     * @return BatchReceipt|WP_Error The batch receipt or a WP_Error on failure.
     */
    public function bulk_optimize( array $posts, array $content_hashes, int $user_id ): BatchReceipt|WP_Error {
        $result = $this->request( 'POST', $this->get_base_url() . '/v1/jobs/bulk-optimize', array( 'posts' => $posts ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = BatchReceipt::from_response( $result );
        $records = array();
        foreach ( $receipt->jobs as $post_id => $job_id ) {
            $records[ $job_id ] = array(
                'post_id'      => $post_id,
                'type'         => 'optimize',
                'content_hash' => $content_hashes[ $post_id ] ?? '',
                'batch_id'     => $receipt->batch_id,
                'user_id'      => $user_id,
            );
        }
        $this->store_pending_jobs( $records );

        return $receipt;
    }

    /**
     * Enqueue a keyword research job.
     *
     * @since 1.0.0
     *
     * @param string               $seed    The seed keyword or phrase.
     * @param array<string, mixed> $options Additional research options.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function keyword_research( string $seed, array $options = array() ): JobReceipt|WP_Error {
        $base_url = $this->get_base_url();
        $result   = $this->request(
            'POST',
            $base_url . '/v1/jobs/keyword-research',
            array(
                'seed'    => $seed,
                'options' => $options,
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job( $receipt->job_id, 0, 'keyword_research' );

        return $receipt;
    }

    /**
     * Enqueue a service-agnostic cloud audit job via Statute Connect.
     *
     * Connect performs all third-party provider routing internally;
     * the plugin sees a
     * single endpoint, a single job type (`cloud_audit`), and a single
     * normalised webhook payload. Callers MUST NOT attempt to select a
     * provider — Connect is the sole authority.
     *
     * Submission body:
     *   - site_url (required string URL)
     *   - post_id  (optional int; defaults to 0 for site-level audits)
     *   - options  (optional array; depth | include_backlinks | max_keywords)
     *
     * On HTTP 202 the receipt is parsed and a pending-job row is stored
     * under type `cloud_audit` so the webhook receiver can route the
     * eventual callback. On any non-2xx response the WP_Error carries the
     * HTTP status code and the API error code in its data payload so the
     * caller can branch on the documented error envelope (422
     * validation, 426 plan_upgrade_required, 429 rate-limit / credit
     * depletion, 503 no_provider_available transient).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Submission body (see method docblock).
     *
     * @return JobReceipt|WP_Error Receipt on success, WP_Error on failure.
     */
    public function cloud_audit( array $params ): JobReceipt|WP_Error {
        $post_id = isset( $params['post_id'] ) ? (int) $params['post_id'] : 0;

        $base_url = $this->get_base_url();
        $result   = $this->request( 'POST', $base_url . '/v1/audit', $params );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job( $receipt->job_id, $post_id, 'cloud_audit' );

        return $receipt;
    }

    /**
     * Enqueue an AI meta-generation job for a post.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post to generate meta for.
     * @param string               $content_hash SHA-256 hash of the inputs used to derive the cache key.
     * @param array<string, mixed> $context      Additional context (focus_keywords, tone, language) for the cloud.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function generate_meta( int $post_id, string $content_hash, array $context = array() ): JobReceipt|WP_Error {
        return $this->submit_ai_job( 'generate-meta', GenerateMetaHandler::TYPE, $post_id, $content_hash, $context );
    }

    /**
     * Enqueue an AI related-keyword suggestion job for a post.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post to analyze.
     * @param string               $content_hash SHA-256 hash of the inputs used to derive the cache key.
     * @param array<string, mixed> $context      Additional context (focus_keywords, tone, language) for the cloud.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function suggest_keywords( int $post_id, string $content_hash, array $context = array() ): JobReceipt|WP_Error {
        return $this->submit_ai_job( 'suggest-keywords', SuggestKeywordsHandler::TYPE, $post_id, $content_hash, $context );
    }

    /**
     * Enqueue an AI readability analysis job for a post.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post to analyze.
     * @param string               $content_hash SHA-256 hash of the inputs used to derive the cache key.
     * @param array<string, mixed> $context      Additional context (focus_keywords, tone, language) for the cloud.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function analyze_readability( int $post_id, string $content_hash, array $context = array() ): JobReceipt|WP_Error {
        return $this->submit_ai_job( 'analyze-readability', AnalyzeReadabilityHandler::TYPE, $post_id, $content_hash, $context );
    }

    /**
     * Submit any Content AI job to the cloud and record the receipt.
     *
     * Shared boilerplate for {@see generate_meta()}, {@see suggest_keywords()},
     * and {@see analyze_readability()}. The supplied $content_hash is echoed
     * back in the webhook payload so the local cache can be keyed correctly,
     * and is also stashed on the pending-job record as a fallback for the
     * webhook dispatcher.
     *
     * @since 1.0.0
     *
     * @param string               $endpoint     URL segment under /v1/jobs (e.g. 'generate-meta').
     * @param string               $type         Job-type slug used by WebhookReceiver to route the callback.
     * @param int                  $post_id      Target post ID.
     * @param string               $content_hash Content hash used as the cache key.
     * @param array<string, mixed> $context      Additional context fields sent to the cloud.
     *
     * @return JobReceipt|WP_Error
     */
    private function submit_ai_job( string $endpoint, string $type, int $post_id, string $content_hash, array $context ): JobReceipt|WP_Error {
        $result = $this->request(
            'POST',
            $this->get_base_url() . '/v1/jobs/' . $endpoint,
            array(
                'post_id'      => $post_id,
                'content_hash' => $content_hash,
                'context'      => $context,
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job(
            $receipt->job_id,
            $post_id,
            $type,
            array( 'content_hash' => $content_hash )
        );

        return $receipt;
    }

    /**
     * Check whether the cloud is marked as unreachable.
     *
     * @since 1.0.0
     *
     * @return bool True when the unreachable transient is set.
     */
    public function is_cloud_unreachable(): bool {
        return (bool) get_transient( self::UNREACHABLE_TRANSIENT );
    }

    /**
     * Request a Google Search Console OAuth authorize URL from Connect.
     *
     * The return_url is where the browser is sent after the user grants
     * (or denies) Google consent. Connect bounces back with
     * `statute_gsc=1&session=...` appended.
     *
     * @since 1.0.0
     *
     * @param string $return_url Absolute admin URL on the WP site.
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_auth_url( string $return_url ): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/gsc/auth-url',
            array( 'return_url' => $return_url )
        );
    }

    /**
     * Exchange a one-shot session token for the connected account + properties.
     *
     * @since 1.0.0
     *
     * @param string $session Session token issued by Connect after consent.
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_exchange_session( string $session ): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/gsc/exchange-session',
            array( 'session' => $session )
        );
    }

    /**
     * Persist the user's chosen GSC property on the Connect side.
     *
     * @since 1.0.0
     *
     * @param string $site_url The selected property (URL-prefix or sc-domain).
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_select_property( string $site_url ): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/gsc/property',
            array( 'site_url' => $site_url )
        );
    }

    /**
     * Proxy a Google Search Console API call through Connect.
     *
     * Connect resolves the Google access token for the account, refreshes
     * if needed, and forwards the request to Google. Returns Google's
     * response verbatim.
     *
     * @since 1.0.0
     *
     * @param string               $endpoint Allowlisted GSC endpoint name (e.g. webmasters.searchanalytics.query).
     * @param array<string, mixed> $params   Endpoint-specific parameters.
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_proxy( string $endpoint, array $params = array() ): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/gsc/proxy',
            array(
                'endpoint' => $endpoint,
                'params'   => $params,
            )
        );
    }

    /**
     * Revoke the GSC connection for this account on Connect.
     *
     * Connect calls Google's revoke endpoint and removes the stored
     * refresh token. The plugin still needs to clear its own option
     * (`statute_seo_gsc_connection`) and cache table after this returns.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_disconnect(): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/gsc/disconnect'
        );
    }

    /**
     * Fetch the cached index-coverage summary maintained on Connect.
     *
     * Connect samples Google's URL Inspection API on a daily budget and
     * returns the latest snapshot. May 404 when no snapshot has been
     * computed yet for a newly-connected site.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Response body or error.
     */
    public function gsc_coverage(): array|WP_Error {
        return $this->request(
            'GET',
            $this->get_base_url() . '/v1/gsc/coverage'
        );
    }

    /**
     * Execute a signed HTTP request against the cloud API.
     *
     * Handles token refresh on 401 (once per call) and sets the unreachable
     * transient on network failures or 5xx responses. WP_Errors raised from
     * an HTTP-status response (>= 400, including 426 / 5xx) carry a
     * structured data payload with `status` (int HTTP status code) and,
     * when the body decoded to JSON containing one, `code` (the API-side
     * error code string) — so callers like cloud_audit() can branch on the
     * documented 422 / 426 / 429 / 503 envelopes. Transport-level errors
     * (`not_connected`, `cloud_unreachable` from a wp_remote_request
     * failure, `invalid_response`) are left bare so existing controller
     * error-status fallback maps (ContentAiController::ERROR_STATUS_MAP,
     * GscController::wp_error_status) still resolve the correct HTTP status.
     *
     * @since 1.0.0
     *
     * @param string               $method HTTP method (GET | POST).
     * @param string               $url    Full request URL.
     * @param array<string, mixed> $body   Request body (JSON-encoded for POST).
     * @param bool                 $retry  Whether this is a retry after token refresh.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    private function request( string $method, string $url, array $body = array(), bool $retry = false ): array|WP_Error {
        $account = $this->store->get_account();
        if ( ! $account ) {
            return new WP_Error(
                'not_connected',
                __( 'Statute Cloud is not connected.', 'statute-seo' )
            );
        }

        // Proactively refresh an expired token before sending, avoiding a wasted
        // round-trip. The 401 auto-refresh below is preserved as a fallback for
        // clock-skew situations where the local expiry timestamp is stale.
        if ( ! $retry && $account->is_token_expired() ) {
            $refreshed = $this->oauth->refresh_token( $account );
            if ( is_wp_error( $refreshed ) ) {
                return $refreshed;
            }
            $account = $refreshed;
        }

        $args = array(
            'method'    => $method,
            'timeout'   => self::TIMEOUT,
            'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
            'headers'   => array(
                'Authorization'       => 'Bearer ' . $account->get_access_token(),
                'Content-Type'        => 'application/json',
                'Statute-API-Version' => '1',
            ),
        );

        if ( 'POST' === $method && ! empty( $body ) ) {
            $args['body'] = wp_json_encode( $body );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            set_transient( self::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );

        if ( $status >= 500 ) {
            set_transient( self::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

            $body_content = wp_remote_retrieve_body( $response );
            $decoded      = json_decode( $body_content, true );
            $api_code     = ( is_array( $decoded ) && isset( $decoded['code'] ) && is_string( $decoded['code'] ) )
                ? $decoded['code']
                : '';

            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' ),
                array(
                    'status' => $status,
                    'code'   => $api_code,
                )
            );
        }

        // Handle 426 Upgrade Required — outdated connector or plan-tier gate.
        if ( 426 === $status ) {
            $body_content = wp_remote_retrieve_body( $response );
            $decoded      = json_decode( $body_content, true );
            $api_code     = ( is_array( $decoded ) && isset( $decoded['code'] ) && is_string( $decoded['code'] ) )
                ? $decoded['code']
                : '';

            return new WP_Error(
                'upgrade_required',
                __( 'Please update Statute SEO to use the latest cloud features.', 'statute-seo' ),
                array(
                    'status' => 426,
                    'code'   => $api_code,
                )
            );
        }

        // Auto-refresh token on 401, but only once.
        if ( 401 === $status && ! $retry ) {
            $refreshed = $this->oauth->refresh_token( $account );
            if ( is_wp_error( $refreshed ) ) {
                return $refreshed;
            }
            return $this->request( $method, $url, $body, true );
        }

        if ( $status >= 400 ) {
            $body_content = wp_remote_retrieve_body( $response );
            $decoded      = json_decode( $body_content, true );
            $api_code     = '';
            $message      = __( 'Statute Cloud returned an error.', 'statute-seo' );

            if ( is_array( $decoded ) ) {
                if ( isset( $decoded['code'] ) && is_string( $decoded['code'] ) ) {
                    $api_code = $decoded['code'];
                } elseif ( ! empty( $decoded['error'] ) && is_array( $decoded['error'] ) && isset( $decoded['error']['code'] ) && is_string( $decoded['error']['code'] ) ) {
                    $api_code = $decoded['error']['code'];
                } elseif ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
                    $api_code = $decoded['error'];
                }

                if ( ! empty( $decoded['error'] ) && is_array( $decoded['error'] ) && ! empty( $decoded['error']['message'] ) ) {
                    $message = (string) $decoded['error']['message'];
                } elseif ( ! empty( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
                    $message = $decoded['message'];
                } elseif ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
                    $message = ucwords( str_replace( '_', ' ', $decoded['error'] ) );
                }
            }

            return new WP_Error(
                'api_error',
                $message,
                array(
                    'status' => $status,
                    'code'   => $api_code,
                )
            );
        }

        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $decoded ) ) {
            return new WP_Error(
                'invalid_response',
                __( 'Statute Cloud returned an unexpected response.', 'statute-seo' )
            );
        }

        return $decoded;
    }

    /**
     * Parse a raw API response array into a JobReceipt.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $data Decoded API response body.
     *
     * @return JobReceipt Parsed job receipt.
     */
    private function parse_receipt( array $data ): JobReceipt {
        return new JobReceipt(
            $data['job_id'] ?? '',
            $data['status'] ?? 'queued',
            isset( $data['eta_seconds'] ) ? (int) $data['eta_seconds'] : null
        );
    }

    /**
     * Persist a job receipt to the pending-jobs option for later webhook lookup.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID from the cloud.
     * @param int                  $post_id Related post ID (0 for non-post jobs).
     * @param string               $type    Job type slug.
     * @param array<string, mixed> $extra   Optional additional fields merged into the record (e.g. content_hash).
     *
     * @return void
     */
    private function store_pending_job( string $job_id, int $post_id, string $type, array $extra = array() ): void {
        $this->store_pending_jobs(
            array(
                $job_id => array_merge(
                    $extra,
                    array(
                        'post_id' => $post_id,
                        'type'    => $type,
                    )
                ),
            )
        );
    }

    /**
     * Persist several pending-job records in one option write.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $records Records keyed by job ID (post_id, type and extras).
     *
     * @return void
     */
    private function store_pending_jobs( array $records ): void {
        unset( $records[''] );
        if ( empty( $records ) ) {
            return;
        }

        // Opportunistic pruning: remove stale jobs that never received a callback.
        // The prune_stale_jobs() method is self-throttled by a transient.
        $this->prune_stale_jobs();

        $jobs = get_option( self::PENDING_JOBS_OPTION, array() );
        if ( ! is_array( $jobs ) ) {
            $jobs = array();
        }

        foreach ( $records as $job_id => $record ) {
            $record['submitted_at'] = time();
            $jobs[ $job_id ]        = $record;
        }

        update_option( self::PENDING_JOBS_OPTION, $jobs, false );
    }

    /**
     * Transient key for the pruning-lock that prevents repeated scans.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const PRUNE_LOCK_TRANSIENT = 'statute_seo_pending_jobs_pruned';

    /**
     * Default maximum age (in seconds) before a pending job is considered stale.
     *
     * Filterable via 'statute_seo_pending_job_ttl'.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PENDING_JOB_TTL = 2 * HOUR_IN_SECONDS;

    /**
     * Retrieve the Statute Cloud base URL (filtered by statute-connect mock when active).
     *
     * @since 1.0.0
     *
     * @return string Base URL without trailing slash.
     */
    private function get_base_url(): string {
        $default = defined( 'STATUTE_SEO_API_BASE_URL' ) ? STATUTE_SEO_API_BASE_URL : 'https://api.statuteseo.com';
        $url     = apply_filters( 'statute_seo_api_base_url', $default );
        return rtrim( (string) $url, '/' );
    }

    /**
     * Remove pending-job rows whose submitted_at is older than the TTL.
     *
     * Runs with a 1-hour cooldown transient so a single slow site does not
     * re-scan on every job submission. Jobs that lack a submitted_at field
     * are pruned unconditionally (they are pre-1.0.0 orphans).
     *
     * The TTL is filterable via 'statute_seo_pending_job_ttl' so integration
     * tests can set it to 0 and exercise the pruning path without sleeping.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function prune_stale_jobs(): void {
        if ( get_transient( self::PRUNE_LOCK_TRANSIENT ) ) {
            return;
        }

        $ttl = (int) apply_filters( 'statute_seo_pending_job_ttl', self::PENDING_JOB_TTL );
        $now = time();

        $jobs = get_option( self::PENDING_JOBS_OPTION, array() );
        if ( ! is_array( $jobs ) || empty( $jobs ) ) {
            set_transient( self::PRUNE_LOCK_TRANSIENT, 1, HOUR_IN_SECONDS );
            return;
        }

        $pruned = false;
        foreach ( $jobs as $job_id => $job ) {
            $submitted_at = isset( $job['submitted_at'] ) ? (int) $job['submitted_at'] : 0;
            if ( 0 === $submitted_at || ( $now - $submitted_at ) > $ttl ) {
                unset( $jobs[ $job_id ] );
                $pruned = true;
                do_action( 'statute_seo_pending_job_pruned', $job_id, $job );
            }
        }

        if ( $pruned ) {
            update_option( self::PENDING_JOBS_OPTION, $jobs, false );
        }

        set_transient( self::PRUNE_LOCK_TRANSIENT, 1, HOUR_IN_SECONDS );
    }
}
