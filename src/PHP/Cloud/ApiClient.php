<?php
/**
 * Statute Cloud API client.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Faq\FaqRequestBuilder;
use StatuteSeo\Cloud\Jobs\AnalyzeReadabilityHandler;
use StatuteSeo\Cloud\Jobs\ContentBriefHandler;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Utils\TimeLimit;
use StatuteSeo\Writing\VoicePreferences;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP client for all Statute Cloud async-job endpoints.
 *
 * Every method submits a job and returns a JobReceipt immediately. The actual
 * result arrives later via webhook callback handled by WebhookReceiver.
 * Every AI job request carries the default voice profile as its top-level
 * `preferences` object ({@see VoicePreferences}), once per batch.
 *
 * On 401 the client auto-refreshes the access token once via OAuthClient. On
 * network errors, timeouts or 5xx responses without a coded Statute error body
 * a 5-minute "cloud unreachable" transient is set so the UI can show a
 * meaningful error without hammering the cloud. A timeout on a call that was
 * given longer than the default timeout (AI images, a writing ticket) means
 * Statute Cloud is slow, not down, so it returns
 * `cloud_timeout` and does not set the transient; so does a 504 or 524
 * without a coded body on such a call, which is a proxy in front of Statute
 * Cloud giving up while Statute Cloud is still working. Before such a call
 * the PHP time limit is raised to its timeout plus a margin
 * ({@see TimeLimit}), so a host that stops requests after 30 seconds does not
 * stop the request right after the answer arrives. Batch submissions under
 * `/v1/jobs/` keep setting it: the cloud may already have charged for the
 * batch, and the flag holds back an immediate second submission. A 5xx that carries a coded error (for example
 * no provider available) means the cloud answered, so it is returned as that
 * error and does not set the transient.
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
     * Request timeout in seconds (fail-closed at 5s).
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMEOUT = 5;

    /**
     * Request timeout in seconds for calls that upload image data.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const UPLOAD_TIMEOUT = 30;

    /**
     * Request timeout in seconds for writing tickets and background writing jobs.
     *
     * Statute Cloud validates the plan and reserves the credits for the run
     * before it answers.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const WRITE_TIMEOUT = 10;

    /**
     * HTTP statuses a proxy in front of Statute Cloud answers when it stops waiting.
     *
     * 504 is the gateway timeout of the web server and 524 the timeout of the
     * Cloudflare proxy.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private const PROXY_TIMEOUT_STATUSES = array( 504, 524 );

    /**
     * Request timeout in seconds for AI image generation.
     *
     * Statute Cloud generates the images before it answers, which takes 40
     * to 55 seconds for an image and is kept under 90 seconds for the whole
     * request. Waiting 95 seconds lets that answer arrive and stays under the
     * 100 second limit of the Cloudflare proxy in front of Statute Cloud.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const IMAGE_TIMEOUT = 95;

    /**
     * Request timeout in seconds for batch job submissions.
     *
     * A batch carries up to 50 posts of content, and Statute Cloud validates
     * and reserves credits for the whole batch before it answers. A timeout
     * here would lose the job IDs of a batch the cloud already queued and
     * charged for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const BATCH_TIMEOUT = 30;

    /**
     * Request timeout in seconds for Search Console calls that wait on Google.
     *
     * Statute Cloud answers these after calling Google, which it allows 20
     * seconds, plus 15 seconds when it first refreshes the access token.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const GSC_TIMEOUT = 30;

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
     * Remembers the site address Statute Cloud reports, which the job
     * submission guard in {@see self::request()} compares with this site's.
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

        CloudSiteUrl::remember( $response );

        return $response;
    }

    /**
     * Ask for a branded social (Open Graph) image.
     *
     * Statute Cloud renders on a queue and answers at once: `{url, width,
     * height, cached: true}` for inputs it rendered before, otherwise
     * `{job_id, status, eta_seconds, cached: false}`. The result of a queued
     * render arrives by the `og_image` webhook and from {@see self::og_image_job()}.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $body Request built by OgImageRequestBuilder (title, template, post_id, site_name, brand, featured_image_url).
     *
     * @return array<string, mixed>|WP_Error Decoded response or error.
     */
    public function og_image_generate( array $body ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/og-image/generate', $body );
    }

    /**
     * Read a social image render job (`GET /v1/jobs/{id}`).
     *
     * @since 1.0.0
     *
     * @param string $job_id Job ID from og_image_generate().
     *
     * @return array<string, mixed>|WP_Error `{job_id, type, status, result: {url, width, height}|null, error_code}` or error.
     */
    public function og_image_job( string $job_id ): array|WP_Error {
        return $this->request( 'GET', $this->get_base_url() . '/v1/jobs/' . rawurlencode( $job_id ) );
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
     * Sends the voice preferences with the request. Records the job as pending
     * and as the post's latest optimize job, so another optimize for the post
     * is not sent while this one runs.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Optimize request built by OptimizeRequestBuilder (carries post_id).
     * @param array<string, mixed> $job     Extra fields kept on the pending job (content hash, user, sent link targets).
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function optimize_post( array $payload, array $job ): JobReceipt|WP_Error {
        $result = $this->request( 'POST', $this->get_base_url() . '/v1/jobs/optimize', $payload + array( 'preferences' => VoicePreferences::read() ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $post_id = (int) ( $payload['post_id'] ?? 0 );
        $this->store_pending_job( $receipt->job_id, $post_id, 'optimize', $job );
        LatestPostJob::remember( $post_id, 'optimize', $receipt->job_id, (string) ( $job['content_hash'] ?? '' ) );

        return $receipt;
    }

    /**
     * Enqueue a bulk optimization batch: one optimize job per post.
     *
     * The voice preferences are sent once, next to the posts. Each returned job
     * is stored as its own pending `optimize` job carrying
     * the batch ID and the user who started it, so each per-post webhook
     * applies its result and updates that user's batch progress. Each job is
     * also the post's latest optimize job, so another optimize for the post is
     * not sent while it runs.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $posts   Optimize requests built by OptimizeRequestBuilder.
     * @param array<int, array<string, mixed>> $jobs    Extra pending-job fields per post ID (content hash, sent link targets).
     * @param int                              $user_id User who started the batch.
     *
     * @return BatchReceipt|WP_Error The batch receipt or a WP_Error on failure.
     */
    public function bulk_optimize( array $posts, array $jobs, int $user_id ): BatchReceipt|WP_Error {
        $result = $this->request(
            'POST',
            $this->get_base_url() . '/v1/jobs/bulk-optimize',
            array(
                'posts'       => $posts,
                'preferences' => VoicePreferences::read(),
            ),
            false,
            self::BATCH_TIMEOUT
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = BatchReceipt::from_response( $result, array_map( 'intval', array_column( $posts, 'post_id' ) ) );
        $records = array();
        foreach ( $receipt->jobs as $post_id => $job_id ) {
            $records[ $job_id ] = array_merge(
                $jobs[ $post_id ] ?? array(),
                array(
                    'post_id'  => $post_id,
                    'type'     => 'optimize',
                    'batch_id' => $receipt->batch_id,
                    'user_id'  => $user_id,
                )
            );
            LatestPostJob::remember( $post_id, 'optimize', $job_id, (string) ( $jobs[ $post_id ]['content_hash'] ?? '' ) );
        }
        $this->store_pending_jobs( $records );

        return $receipt;
    }

    /**
     * Enqueue an AI keyword research job for a user.
     *
     * Sends the voice preferences with the seed. The pending job keeps the user,
     * so the webhook stores the result for the user who asked whatever the
     * cloud echoes back.
     *
     * @since 1.0.0
     *
     * @param string $seed    The seed keyword or phrase.
     * @param int    $user_id User who started the research.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function keyword_research( string $seed, int $user_id ): JobReceipt|WP_Error {
        return $this->submit_user_job(
            'keyword-research',
            'keyword_research',
            array(
                'seed'        => $seed,
                'user_id'     => $user_id,
                'preferences' => VoicePreferences::read(),
            ),
            $user_id
        );
    }

    /**
     * Enqueue a DataForSEO keyword ideas job for a user.
     *
     * Returns live search volume, difficulty and intent for keywords related
     * to the seed. The cloud gates it by plan and refunds the credits when
     * the lookup fails.
     *
     * @since 1.0.0
     *
     * @param string $seed    The seed keyword.
     * @param int    $user_id User who started the research.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function dataforseo_keyword_ideas( string $seed, int $user_id ): JobReceipt|WP_Error {
        return $this->submit_user_job(
            'dataforseo-keyword-ideas',
            'dataforseo_keyword_ideas',
            array( 'seed_keyword' => $seed ),
            $user_id
        );
    }

    /**
     * Enqueue a content brief job for a user.
     *
     * Statute Cloud reads the live search results for the keyword and writes
     * an outline, questions, a target length and related terms from them,
     * following the voice preferences sent with the request. The top-level
     * language picks the language of the search results. The cloud gates it by plan
     * and answers 503 `serp_not_configured` before reserving credits when
     * live search data is not set up.
     *
     * @since 1.0.0
     *
     * @param string $keyword  Target keyword.
     * @param string $country  ISO 3166-1 alpha-2 country code of the search results.
     * @param string $language Two-letter language code of the search results.
     * @param int    $user_id  User who asked for the brief.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function content_brief( string $keyword, string $country, string $language, int $user_id ): JobReceipt|WP_Error {
        return $this->submit_user_job(
            'content-brief',
            ContentBriefHandler::TYPE,
            array(
                'keyword'     => $keyword,
                'country'     => $country,
                'language'    => $language,
                'preferences' => VoicePreferences::read(),
            ),
            $user_id
        );
    }

    /**
     * Submit a user-scoped job and record it as pending for that user.
     *
     * @since 1.0.0
     *
     * @param string               $endpoint URL segment under /v1/jobs.
     * @param string               $type     Job type slug the webhook receiver routes on.
     * @param array<string, mixed> $body     Request body.
     * @param int                  $user_id  User who started the job.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    private function submit_user_job( string $endpoint, string $type, array $body, int $user_id ): JobReceipt|WP_Error {
        $result = $this->request( 'POST', $this->get_base_url() . '/v1/jobs/' . $endpoint, $body );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $this->store_pending_job(
            $receipt->job_id,
            0,
            $type,
            array(
                'job_id'  => $receipt->job_id,
                'user_id' => $user_id,
            )
        );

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
     * Enqueue a FAQ generator job for a post.
     *
     * Sends the voice preferences with the request. Records the job as pending
     * and as the post's latest FAQ job, so the same request is not sent
     * again while this one runs.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $body Request built by FaqRequestBuilder (post_id, content, title, focus_keyword).
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function faq( array $body ): JobReceipt|WP_Error {
        $result = $this->request( 'POST', $this->get_base_url() . '/v1/jobs/faq', $body + array( 'preferences' => VoicePreferences::read() ) );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $receipt = $this->parse_receipt( $result );
        $post_id = (int) ( $body['post_id'] ?? 0 );
        $this->store_pending_job( $receipt->job_id, $post_id, FaqJobHandler::TYPE );
        LatestPostJob::remember( $post_id, FaqJobHandler::TYPE, $receipt->job_id, FaqRequestBuilder::hash( $body ) );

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
     * Enqueue an AI internal link suggestion job for a post.
     *
     * The context carries the candidate target posts (`site_posts`); Statute
     * Cloud only suggests targets from that list.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post to suggest links for.
     * @param string               $content_hash Hash of the inputs, used as the cache key.
     * @param array<string, mixed> $context      Title, content, focus keywords, tone, language and site_posts.
     *
     * @return JobReceipt|WP_Error The job receipt or a WP_Error on failure.
     */
    public function suggest_internal_links( int $post_id, string $content_hash, array $context ): JobReceipt|WP_Error {
        return $this->submit_ai_job( 'internal-links', InternalLinksHandler::TYPE, $post_id, $content_hash, $context );
    }

    /**
     * Submit any Content AI job to the cloud and record the receipt.
     *
     * Shared boilerplate for {@see generate_meta()}, {@see suggest_keywords()},
     * {@see analyze_readability()} and {@see suggest_internal_links()}. Sends
     * the voice preferences next to the context. The supplied $content_hash is echoed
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
                'preferences'  => VoicePreferences::read(),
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
     * Submit a batch job request body to a Statute Cloud jobs endpoint.
     *
     * For the batch job clients that live in their own class (for example the
     * bulk titles and descriptions client) and record their own pending jobs.
     * Uses the longer batch timeout.
     *
     * @since 1.0.0
     *
     * @param string               $endpoint URL segment under /v1/jobs, for example `generate-meta/batch`.
     * @param array<string, mixed> $body     Request body.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    public function post_batch_job( string $endpoint, array $body ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/jobs/' . $endpoint, $body, false, self::BATCH_TIMEOUT );
    }

    /**
     * Cancel the jobs of a batch that Statute Cloud has not started yet.
     *
     * Statute Cloud refunds each cancelled job and sends no webhook for it.
     * Jobs already running finish, are charged and still send their result.
     * A Statute Cloud version without the endpoint answers 404, which the
     * caller treats as cancel not being available.
     *
     * @since 1.0.0
     *
     * @param string $batch_id Batch ID from the batch submission.
     *
     * @return array<string, mixed>|WP_Error Decoded response ({batch_id, cancelled, running, completed}) or error.
     */
    public function cancel_batch( string $batch_id ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/jobs/batches/' . rawurlencode( $batch_id ) . '/cancel' );
    }

    /**
     * Report that an optimize job's content edits were not applied, so Statute Cloud refunds them.
     *
     * Statute Cloud refunds the content-edit part of the job once: a repeat
     * call, a job without content edits and a job served from the cache
     * answer `refunded: 0`. It answers 404 `job_not_found` for an unknown
     * job and 409 `job_not_completed` or `refund_window_closed` when the job
     * cannot be refunded. A Statute Cloud version without the endpoint also
     * answers 404.
     *
     * @since 1.0.0
     *
     * @param string $job_id Statute Cloud job ID of the optimize result.
     *
     * @return array<string, mixed>|WP_Error Decoded response ({job_id, refunded}) or error.
     */
    public function report_unapplied_edits( string $job_id ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/jobs/' . rawurlencode( $job_id ) . '/unapplied' );
    }

    /**
     * Call a Statute Cloud rank tracking endpoint.
     *
     * Rank tracking answers at once instead of through a job, so the rank
     * tracking client gets the decoded response. GET parameters go in the
     * query string, other methods send them as the JSON body.
     *
     * @since 1.0.0
     *
     * @param string               $method HTTP method: GET, POST or DELETE.
     * @param string               $path   URL segment under /v1/rankings, for example `track`.
     * @param array<string, mixed> $params Query parameters or request body.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    public function rankings( string $method, string $path, array $params = array() ): array|WP_Error {
        $url = $this->get_base_url() . '/v1/rankings/' . $path;
        if ( 'GET' === $method ) {
            return $this->request( 'GET', empty( $params ) ? $url : $url . '?' . http_build_query( $params, '', '&' ) );
        }

        return $this->request( $method, $url, $params );
    }

    /**
     * Submit a batch of image alt text jobs.
     *
     * Only sends the request, with the voice preferences once for the whole
     * batch; the bulk alt text tool builds the images and stores the pending
     * jobs. Base64 image data makes the body up to a few
     * megabytes, so the request gets a longer timeout than the other calls.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $images Image bodies: attachment_id plus image_url or image_data, focus_keyword and language.
     *
     * @return array<string, mixed>|WP_Error Decoded response ({batch_id, jobs: [{attachment_id, job_id}], status}) or error.
     */
    public function image_alt_batch( array $images ): array|WP_Error {
        return $this->request(
            'POST',
            $this->get_base_url() . '/v1/jobs/image-alt/batch',
            array(
                'images'      => $images,
                'preferences' => VoicePreferences::read(),
            ),
            false,
            self::UPLOAD_TIMEOUT
        );
    }

    /**
     * Call a Statute Cloud writing endpoint.
     *
     * Writing requests answer at once with a stream ticket or a background job
     * receipt, so the writing ticket client gets the decoded response and
     * records the pending job itself.
     *
     * @since 1.0.0
     *
     * @param string               $path Segment under /v1/write, for example `tickets` or `jobs`.
     * @param array<string, mixed> $body Request body.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    public function write( string $path, array $body ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/write/' . $path, $body, false, self::WRITE_TIMEOUT );
    }

    /**
     * Generate AI images (`POST /v1/images/generate`).
     *
     * Synchronous: the answer carries the generated options with their
     * short-lived signed URLs, so the request gets the image timeout (95
     * seconds).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $body Request body: `style`, `aspect_ratio`, `count` and `prompt` or `context`, with optional `mode`, `exact`, `house_style` and `language`.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    public function generate_images( array $body ): array|WP_Error {
        return $this->request( 'POST', $this->get_base_url() . '/v1/images/generate', $body, false, self::IMAGE_TIMEOUT );
    }

    /**
     * Fetch the built-in writing tool catalogue (`GET /v1/write/tools`).
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    public function write_tools(): array|WP_Error {
        return $this->request( 'GET', $this->get_base_url() . '/v1/write/tools' );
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
     * Build the error returned while Statute Cloud is marked unreachable.
     *
     * Names no wait time: the flag lasts five minutes after a failed call but
     * only {@see OAuthClient::REFRESH_RETRY_SECONDS} after a failed token
     * refresh, and a check before a call cannot tell which one set it.
     *
     * @since 1.0.0
     *
     * @return WP_Error The `cloud_unreachable` error.
     */
    public static function unreachable_error(): WP_Error {
        return new WP_Error(
            'cloud_unreachable',
            __( 'Statute Cloud unreachable — retry shortly. Check status at status.statuteseo.com.', 'statute-seo' )
        );
    }

    /**
     * Request a Google Search Console OAuth authorize URL from Connect.
     *
     * The return_url is where the browser is sent after the user grants
     * (or denies) Google consent. Connect bounces back with
     * `statute_gsc_status=ok&statute_gsc_session=...`, or with
     * `statute_gsc_status=error&error_code=...`, appended.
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
            array( 'session' => $session ),
            false,
            self::GSC_TIMEOUT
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
            array( 'site_url' => $site_url ),
            false,
            self::GSC_TIMEOUT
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
            ),
            false,
            self::GSC_TIMEOUT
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
            $this->get_base_url() . '/v1/gsc/disconnect',
            array(),
            false,
            self::GSC_TIMEOUT
        );
    }

    /**
     * List the connected Google account's Search Console properties again.
     *
     * Same list as the session exchange returns, each with `coversSite` for
     * this site, without connecting again.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Response body with `properties`, or an error.
     */
    public function gsc_properties(): array|WP_Error {
        return $this->request(
            'GET',
            $this->get_base_url() . '/v1/gsc/properties',
            array(),
            false,
            self::GSC_TIMEOUT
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
            $this->get_base_url() . '/v1/gsc/coverage',
            array(),
            false,
            self::GSC_TIMEOUT
        );
    }

    /**
     * Execute a signed HTTP request against the cloud API.
     *
     * Handles token refresh on 401 (once per call) and sets the unreachable
     * transient on network failures, timeouts and 5xx responses whose body
     * carries no Statute error code. A timeout on a call given more than the
     * default timeout, other than a batch under `/v1/jobs/`, returns
     * `cloud_timeout` (504) without the transient: a slow image must not
     * block every other AI button for five minutes. A 504 or 524 without a
     * coded body on such a call is a proxy that stopped waiting, so it
     * returns `cloud_timeout` too. Before such a call the PHP time limit is
     * raised to the timeout plus {@see TimeLimit::MARGIN}. A 429 `rate_limited`
     * answer carries `retry_after` when Statute Cloud sends a `Retry-After`
     * header in seconds. A 5xx with a coded error body returns a
     * WP_Error whose code is that error code and does not set the transient,
     * because Statute Cloud answered. WP_Errors raised from
     * an HTTP-status response (>= 400, including 426 / 5xx) carry a
     * structured data payload with `status` (int HTTP status code) and,
     * when the body decoded to JSON containing one, `code` (the API-side
     * error code string) — so callers like cloud_audit() can branch on the
     * documented 422 / 426 / 429 / 503 envelopes. 4xx errors also carry
     * `credit_balance`, `current_plan` and `required_plan` when the body
     * reports them, for CloudErrorMapper. Transport-level errors
     * (`not_connected`, `cloud_unreachable` from a wp_remote_request
     * failure, `invalid_response`) are left bare so existing controller
     * error-status fallback maps (ContentAiController::ERROR_STATUS_MAP,
     * GscController::wp_error_status) still resolve the correct HTTP status.
     *
     * An expired token is not refreshed while Statute Cloud is marked
     * unreachable ({@see OAuthClient::refresh_expired_token()}): the request
     * returns `cloud_unreachable` without an HTTP call. The refresh after a
     * 401 is not held back, because Statute Cloud just answered.
     *
     * A job submission is not sent while the site address or callback
     * address differs from the one Statute Cloud has
     * ({@see self::is_job_submission()}): its result would go to the old
     * address after the credits were spent. It returns a
     * bare `site_moved` error that CloudErrorMapper turns into a reconnect
     * prompt.
     *
     * @since 1.0.0
     *
     * @param string               $method  HTTP method (GET | POST | DELETE).
     * @param string               $url     Full request URL.
     * @param array<string, mixed> $body    Request body (JSON-encoded for every method but GET).
     * @param bool                 $retry   Whether this is a retry after token refresh.
     * @param int                  $timeout Request timeout in seconds.
     *
     * @return array<string, mixed>|WP_Error Decoded response body or error.
     */
    private function request( string $method, string $url, array $body = array(), bool $retry = false, int $timeout = self::TIMEOUT ): array|WP_Error {
        $account = $this->store->get_account();
        if ( ! $account ) {
            return new WP_Error(
                'not_connected',
                __( 'Statute Cloud is not connected.', 'statute-seo' )
            );
        }

        if ( $this->is_job_submission( $method, $url ) && CloudSiteUrl::has_moved() ) {
            return new WP_Error(
                CloudErrorMapper::SITE_MOVED,
                __( 'This site’s address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI.', 'statute-seo' )
            );
        }

        // Proactively refresh an expired token before sending, avoiding a wasted
        // round-trip, unless Statute Cloud is marked unreachable. The 401
        // auto-refresh below is preserved as a fallback for clock-skew
        // situations where the local expiry timestamp is stale.
        if ( ! $retry && $account->is_token_expired() ) {
            $refreshed = $this->oauth->refresh_expired_token( $account );
            if ( is_wp_error( $refreshed ) ) {
                return $refreshed;
            }
            $account = $refreshed;
        }

        $args = array(
            'method'    => $method,
            'timeout'   => $timeout,
            'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
            'headers'   => array(
                'Authorization'       => 'Bearer ' . $account->get_access_token(),
                'Content-Type'        => 'application/json',
                'Statute-API-Version' => '1',
            ),
        );

        if ( 'GET' !== $method && ! empty( $body ) ) {
            $args['body'] = wp_json_encode( $body );
        }

        $slow_call = $this->is_slow_call( $url, $timeout );
        // Every longer call raises the limit, batches too: is_slow_call() only decides how a timeout is reported.
        if ( $timeout > self::TIMEOUT ) {
            TimeLimit::allow_wait( $timeout );
        }

        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            if ( $slow_call && $this->is_timeout( $response ) ) {
                return $this->timeout_error();
            }

            set_transient( self::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );
            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );

        if ( $status >= 500 ) {
            $parsed = $this->parse_error_body( wp_remote_retrieve_body( $response ) );

            // A coded error means Statute Cloud answered: pass it on without marking the cloud unreachable.
            if ( '' !== $parsed['code'] ) {
                return new WP_Error(
                    $parsed['code'],
                    '' !== $parsed['message'] ? $parsed['message'] : __( 'Statute Cloud returned an error.', 'statute-seo' ),
                    array_merge(
                        array(
                            'status' => $status,
                            'code'   => $parsed['code'],
                        ),
                        $parsed['details']
                    )
                );
            }

            // A proxy gave up waiting for a slow call: Statute Cloud was still working.
            if ( $slow_call && in_array( $status, self::PROXY_TIMEOUT_STATUSES, true ) ) {
                return $this->timeout_error();
            }

            set_transient( self::UNREACHABLE_TRANSIENT, 1, 5 * MINUTE_IN_SECONDS );

            return new WP_Error(
                'cloud_unreachable',
                __( 'Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com.', 'statute-seo' ),
                array(
                    'status' => $status,
                    'code'   => '',
                )
            );
        }

        // Handle 426 Upgrade Required — outdated connector or plan-tier gate.
        if ( 426 === $status ) {
            $parsed = $this->parse_error_body( wp_remote_retrieve_body( $response ) );

            return new WP_Error(
                'upgrade_required',
                __( 'Please update Statute SEO to use the latest Statute Cloud features.', 'statute-seo' ),
                array_merge(
                    array(
                        'status' => 426,
                        'code'   => $parsed['code'],
                    ),
                    $parsed['details']
                )
            );
        }

        // Auto-refresh token on 401, but only once.
        if ( 401 === $status && ! $retry ) {
            $refreshed = $this->oauth->refresh_token( $account );
            if ( is_wp_error( $refreshed ) ) {
                return $refreshed;
            }
            return $this->request( $method, $url, $body, true, $timeout );
        }

        if ( $status >= 400 ) {
            $parsed = $this->parse_error_body( wp_remote_retrieve_body( $response ) );
            if ( 429 === $status && 'rate_limited' === $parsed['code'] ) {
                $retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
                $retry_after = trim( (string) ( is_array( $retry_after ) ? end( $retry_after ) : $retry_after ) );
                if ( ctype_digit( $retry_after ) ) {
                    $parsed['details']['retry_after'] = (int) $retry_after;
                }
            }

            return new WP_Error(
                'api_error',
                '' !== $parsed['message'] ? $parsed['message'] : __( 'Statute Cloud returned an error.', 'statute-seo' ),
                array_merge(
                    array(
                        'status' => $status,
                        'code'   => $parsed['code'],
                    ),
                    $parsed['details']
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
     * Whether a call may take long enough that a timeout means Statute Cloud is slow, not down.
     *
     * True for a call given more than the default timeout, other than a batch
     * submission under `/v1/jobs/`: the cloud may already have charged for
     * the batch, and the unreachable flag holds back a second submission.
     *
     * @since 1.0.0
     *
     * @param string $url     Full request URL.
     * @param int    $timeout Request timeout in seconds.
     *
     * @return bool True for a slow call.
     */
    private function is_slow_call( string $url, int $timeout ): bool {
        return $timeout > self::TIMEOUT && ! str_starts_with( $url, $this->get_base_url() . '/v1/jobs/' );
    }

    /**
     * Build the error for a slow call that ran out of time.
     *
     * Does not mark Statute Cloud unreachable, so the user can try again at once.
     *
     * @since 1.0.0
     *
     * @return WP_Error The `cloud_timeout` error (504).
     */
    private function timeout_error(): WP_Error {
        return new WP_Error(
            'cloud_timeout',
            __( 'Statute Cloud took too long to answer. Try again in a moment.', 'statute-seo' ),
            array( 'status' => 504 )
        );
    }

    /**
     * Whether a transport error is a timeout while waiting for the answer.
     *
     * WordPress reports it as `http_request_failed` with the message of the
     * transport, such as `cURL error 28: Operation timed out after …`. A
     * connect or name lookup timeout means the cloud cannot be reached, so it
     * does not count.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Transport error from wp_remote_request().
     *
     * @return bool True when the request timed out.
     */
    private function is_timeout( WP_Error $error ): bool {
        return 1 === preg_match( '/Operation timed out/i', $error->get_error_message() );
    }

    /**
     * Whether a request submits work that reserves credits for a result sent to this site.
     *
     * Covers every POST under /v1/jobs, the cloud audit and every POST under
     * /v1/write (stream tickets, which are bound to the site address, and
     * background writing jobs, whose result comes back by webhook), but not the batch
     * routes under /v1/jobs/batches or a job's unapplied report: cancelling a
     * batch and reporting dropped edits refund credits and must keep working.
     *
     * @since 1.0.0
     *
     * @param string $method HTTP method.
     * @param string $url    Full request URL.
     *
     * @return bool True for a job submission.
     */
    private function is_job_submission( string $method, string $url ): bool {
        if ( 'POST' !== $method ) {
            return false;
        }
        $base = $this->get_base_url();

        return $base . '/v1/audit' === $url
            || str_starts_with( $url, $base . '/v1/write/' )
            || ( str_starts_with( $url, $base . '/v1/jobs/' ) && ! str_starts_with( $url, $base . '/v1/jobs/batches/' ) && ! str_ends_with( $url, '/unapplied' ) );
    }

    /**
     * Read the error code, message and billing details from an error response body.
     *
     * Statute Cloud uses three envelopes: a flat `{code, message}`, a nested
     * `{error: {code, message, ...}}` (credits exhausted, enriched audit plan
     * gate) and a bare `{error: "code", ...}` (plan gate middleware). The
     * credit balance and the current / required plan are kept so the cloud
     * error mapper can tell the user what to buy or upgrade to, the status of
     * a locked organization and the support email sent with it so it can say
     * why the organization is locked and whom to contact, and the plan,
     * keyword limit and active keyword count of the rank tracking limit answer
     * so the rank tracking tool can show the limit. The names of the fields
     * a validation answer rejected are kept as `invalid_fields`, so a feature
     * can tell an action Statute Cloud does not offer yet (the `action` field
     * is rejected) from input it did not accept.
     *
     * @since 1.0.0
     *
     * @param string $body Raw response body.
     *
     * @return array{code: string, message: string, details: array<string, int|string|string[]>} Parsed error; empty strings when absent.
     */
    private function parse_error_body( string $body ): array {
        $decoded = json_decode( $body, true );
        $parsed  = array(
            'code'    => '',
            'message' => '',
            'details' => array(),
        );

        if ( ! is_array( $decoded ) ) {
            return $parsed;
        }

        $nested = isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : array();

        if ( isset( $decoded['code'] ) && is_string( $decoded['code'] ) ) {
            $parsed['code'] = $decoded['code'];
        } elseif ( isset( $nested['code'] ) && is_string( $nested['code'] ) ) {
            $parsed['code'] = $nested['code'];
        } elseif ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
            $parsed['code'] = $decoded['error'];
        }

        if ( ! empty( $nested['message'] ) ) {
            $parsed['message'] = (string) $nested['message'];
        } elseif ( ! empty( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
            $parsed['message'] = $decoded['message'];
        } elseif ( ! empty( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
            $parsed['message'] = ucwords( str_replace( '_', ' ', $decoded['error'] ) );
        }

        $fields = array_merge( $decoded, $nested );
        if ( isset( $fields['credit_balance'] ) && is_numeric( $fields['credit_balance'] ) ) {
            $parsed['details']['credit_balance'] = (int) $fields['credit_balance'];
        }
        foreach ( array( 'current_plan', 'required_plan', 'plan', 'organization_status', 'support_email' ) as $key ) {
            if ( isset( $fields[ $key ] ) && is_string( $fields[ $key ] ) ) {
                $parsed['details'][ $key ] = $fields[ $key ];
            }
        }
        // The rank tracking keyword limit answer reports the plan's limit and the keywords tracked.
        foreach ( array( 'limit', 'current_active' ) as $key ) {
            if ( isset( $fields[ $key ] ) && is_numeric( $fields[ $key ] ) ) {
                $parsed['details'][ $key ] = (int) $fields[ $key ];
            }
        }
        if ( isset( $decoded['errors'] ) && is_array( $decoded['errors'] ) ) {
            $parsed['details']['invalid_fields'] = array_map( 'strval', array_keys( $decoded['errors'] ) );
        }

        return $parsed;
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
     * Persist a job receipt as a pending job for later webhook lookup.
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
     * Persist several pending-job records, one record per job.
     *
     * @since 1.0.0
     *
     * @param array<string, array<string, mixed>> $records Records keyed by job ID (post_id, type and extras).
     *
     * @return void
     */
    private function store_pending_jobs( array $records ): void {
        foreach ( $records as $job_id => $record ) {
            PendingJobs::add( (string) $job_id, $record );
        }
    }

    /**
     * Retrieve the Statute Cloud base URL (filtered by statute-connect mock when active).
     *
     * @since 1.0.0
     *
     * @return string Base URL without trailing slash.
     */
    public function get_base_url(): string {
        $default = defined( 'STATUTE_SEO_API_BASE_URL' ) ? STATUTE_SEO_API_BASE_URL : 'https://api.statuteseo.com';
        $url     = apply_filters( 'statute_seo_api_base_url', $default );
        return rtrim( (string) $url, '/' );
    }
}
