<?php
/**
 * Content AI service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\JobReceipt;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\Jobs\AiCacheHandler;
use StatuteSeo\Cloud\Jobs\AnalyzeReadabilityHandler;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Settings;
use StatuteSeo\Utils\Sanitizer;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Caching wrapper around the Statute Cloud content-AI endpoints.
 *
 * Each public method derives a SHA-256 fingerprint of the inputs that should
 * invalidate the cache (post content, focus keywords, tone, language) and
 * asks the matching handler for a stored result. On hit, the cached payload
 * is returned immediately. On miss, an async job is submitted via ApiClient
 * and the resulting JobReceipt is surfaced. The webhook handler persists
 * the result under the same content hash when the cloud completes.
 *
 * @since 1.0.0
 */
class ContentAiService {

    /**
     * Cache handler of each job type.
     *
     * @since 1.0.0
     *
     * @var array<string, class-string<AiCacheHandler>>
     */
    private const HANDLERS = array(
        'generate_meta'       => GenerateMetaHandler::class,
        'suggest_keywords'    => SuggestKeywordsHandler::class,
        'analyze_readability' => AnalyzeReadabilityHandler::class,
    );

    /**
     * Longest title the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TITLE_MAX = 255;

    /**
     * Longest focus keyword the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const KEYWORD_MAX = 120;

    /**
     * Most focus keywords sent, matching the five the editor allows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const KEYWORDS_LIMIT = 5;

    /**
     * Cloud API client used to submit jobs.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api_client;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient $api_client Cloud API client. Inject the shared client from the controller.
     */
    public function __construct( ApiClient $api_client ) {
        $this->api_client = $api_client;
    }

    /**
     * Generate or fetch cached SEO meta suggestions for a post.
     *
     * @since 1.0.0
     *
     * @param int   $post_id   The post to generate suggestions for.
     * @param array $overrides Optional draft overrides.
     *
     * @return array{cached: bool, hash: string, data?: array, receipt?: JobReceipt}|WP_Error
     */
    public function generate_meta( int $post_id, array $overrides = array() ) {
        return $this->dispatch_ai( $post_id, GenerateMetaHandler::class, 'generate_meta', $overrides );
    }

    /**
     * Generate or fetch cached related-keyword suggestions for a post.
     *
     * @since 1.0.0
     *
     * @param int   $post_id   The post to generate suggestions for.
     * @param array $overrides Optional draft overrides.
     *
     * @return array{cached: bool, hash: string, data?: array, receipt?: JobReceipt}|WP_Error
     */
    public function suggest_keywords( int $post_id, array $overrides = array() ) {
        return $this->dispatch_ai( $post_id, SuggestKeywordsHandler::class, 'suggest_keywords', $overrides );
    }

    /**
     * Run or fetch cached readability analysis for a post.
     *
     * @since 1.0.0
     *
     * @param int   $post_id   The post to analyze.
     * @param array $overrides Optional draft overrides.
     *
     * @return array{cached: bool, hash: string, data?: array, receipt?: JobReceipt}|WP_Error
     */
    public function analyze_readability( int $post_id, array $overrides = array() ) {
        return $this->dispatch_ai( $post_id, AnalyzeReadabilityHandler::class, 'analyze_readability', $overrides );
    }

    /**
     * Status of a queued suggestions job.
     *
     * The job is still running while its pending record exists. The webhook
     * forgets the record just before it stores the result, so once the record
     * is gone the result is either in the cache under the submitted hash or
     * the job failed. A pending record of another post or tool is reported as
     * failed, so a job ID never reads another request.
     *
     * @since 1.0.0
     *
     * @param string $type    Job type (generate_meta | suggest_keywords | analyze_readability).
     * @param int    $post_id Post the job was submitted for.
     * @param string $job_id  Job ID from the submission receipt.
     * @param string $hash    Content hash from the submission response.
     *
     * @return array{status: string, data?: array, message?: string} Status `queued`, `completed` with `data`, or `failed` with `message`.
     */
    public function job_status( string $type, int $post_id, string $job_id, string $hash ): array {
        if ( ! isset( self::HANDLERS[ $type ] ) ) {
            return array(
                'status'  => 'failed',
                'message' => __( 'Unknown AI tool.', 'statute-seo' ),
            );
        }

        $pending = PendingJobs::get( $job_id );
        if ( null !== $pending ) {
            if ( (int) ( $pending['post_id'] ?? 0 ) !== $post_id || ( $pending['type'] ?? '' ) !== $type ) {
                return array(
                    'status'  => 'failed',
                    'message' => __( 'This AI request belongs to another post or tool. Run it again.', 'statute-seo' ),
                );
            }
            return array( 'status' => 'queued' );
        }

        $handler_class = self::HANDLERS[ $type ];
        $cached        = $handler_class::get_cached( $post_id, $hash );
        if ( null !== $cached ) {
            return array(
                'status' => 'completed',
                'data'   => $cached,
            );
        }

        return array(
            'status'  => 'failed',
            'message' => __( 'The AI could not finish this request. Try again.', 'statute-seo' ),
        );
    }

    /**
     * The latest job of a tool, so a panel that opens again can pick it up.
     *
     * Reports the job still running, or the stored result when it is the
     * result of that job. Anything else (no job yet, a failed or forgotten
     * job, a result of other content) reads as idle, so an old failure is
     * not shown again.
     *
     * @since 1.0.0
     *
     * @param string $type    Job type (generate_meta | suggest_keywords | analyze_readability).
     * @param int    $post_id Post ID.
     *
     * @return array{status: string, job_id?: string, hash?: string, data?: array} Status `queued` with `job_id` and `hash`, `completed` with `data`, or `idle`.
     */
    public function latest_job( string $type, int $post_id ): array {
        if ( ! isset( self::HANDLERS[ $type ] ) ) {
            return array( 'status' => 'idle' );
        }

        $running = LatestPostJob::in_flight( $post_id, $type );
        if ( null !== $running ) {
            return array(
                'status' => 'queued',
                'job_id' => $running['job_id'],
                'hash'   => $running['hash'],
            );
        }

        $handler_class = self::HANDLERS[ $type ];
        $latest        = LatestPostJob::get( $post_id, $type );
        $cached        = null === $latest ? null : $handler_class::get_cached( $post_id, $latest['hash'] );
        if ( null !== $cached ) {
            return array(
                'status' => 'completed',
                'data'   => $cached,
            );
        }

        return array( 'status' => 'idle' );
    }

    /**
     * Compute a stable SHA-256 fingerprint of the cache inputs for a post.
     *
     * Exposed publicly to keep the hashing rule discoverable to tests and to
     * the cloud team. Internally most callers should use {@see dispatch_ai()}
     * which already computes the hash once per request.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post      Post the request is for.
     * @param array   $overrides Editor draft overrides, as sent to the AI endpoints.
     *
     * @return string 64-character hex SHA-256 hash.
     */
    public function content_hash( WP_Post $post, array $overrides ): string {
        return $this->content_hash_from( $this->build_context( $post, $overrides ) );
    }

    /**
     * Shared cache-or-submit pipeline for the three AI endpoints.
     *
     * A request identical to a job that is still running gets that job
     * back instead of paying for a second one. A forced request skips the
     * cache and the running job, sends `force` to Statute Cloud so it skips
     * its own cached response, and, once the job is queued, deletes the
     * stored result, so the job status reports a failed regenerate as failed
     * instead of returning the previous result. A submission the cloud
     * rejects (for example out of credits) keeps the stored result.
     *
     * @since 1.0.0
     *
     * @param int    $post_id       Target post.
     * @param string $handler_class Class name of a concrete {@see AiCacheHandler}. Must be a class-string.
     * @param string $api_method    ApiClient method name to invoke on a cache miss.
     * @param array  $overrides     Optional editor draft overrides.
     *
     * @return array{cached: bool, hash: string, data?: array, receipt?: JobReceipt}|WP_Error
     */
    private function dispatch_ai( int $post_id, string $handler_class, string $api_method, array $overrides = array() ) {
        static $allowed_methods = array( 'generate_meta', 'suggest_keywords', 'analyze_readability' );
        if ( ! in_array( $api_method, $allowed_methods, true ) ) {
            return new WP_Error(
                'invalid_ai_method',
                sprintf( 'Unsupported AI method: %s', $api_method ),
                array( 'status' => 500 )
            );
        }

        $post = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'post_not_found', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $context = $this->build_context( $post, $overrides );
        if ( '' === $context['content'] ) {
            return new WP_Error( 'empty_content', __( 'This post has no content for the AI to read yet. Add some content, then try again.', 'statute-seo' ), array( 'status' => 400 ) );
        }
        $hash = $this->content_hash_from( $context );

        $force = ! empty( $overrides['force'] );
        if ( ! $force ) {
            $cached = $handler_class::get_cached( $post_id, $hash );
            if ( null !== $cached ) {
                return array(
                    'cached' => true,
                    'hash'   => $hash,
                    'data'   => $cached,
                );
            }

            $running = LatestPostJob::in_flight( $post_id, $handler_class::TYPE );
            if ( null !== $running && $running['hash'] === $hash ) {
                return array(
                    'cached'  => false,
                    'hash'    => $hash,
                    'receipt' => new JobReceipt( $running['job_id'], 'queued', null ),
                );
            }
        }

        if ( $force ) {
            // Added after hashing, so a forced result is stored under the same
            // hash; tells Statute Cloud to skip its own cached response too.
            $context['force'] = true;
        }

        $receipt = $this->api_client->{$api_method}( $post_id, $hash, $context );
        if ( is_wp_error( $receipt ) ) {
            return $receipt;
        }
        LatestPostJob::remember( $post_id, $handler_class::TYPE, $receipt->job_id, $hash );

        if ( $force ) {
            // Drop the previous result once the job is queued: the content hash
            // is unchanged, so a forced job that fails would otherwise look
            // completed with it. A rejected submission keeps it.
            delete_post_meta( $post_id, $handler_class::META_KEY );
        }

        return array(
            'cached'  => false,
            'hash'    => $hash,
            'receipt' => $receipt,
        );
    }

    /**
     * Build the context payload used both as the cache-hash input and as the
     * request body sent alongside the job submission.
     *
     * Includes every Content AI setting that should invalidate cached results
     * when the user changes it. The cloud is responsible for translating these
     * fields into provider-appropriate prompts and sampling parameters
     * (Gemini, GPT-4o, Anthropic).
     *
     * @since 1.0.0
     *
     * @param WP_Post $post      Post the request is for.
     * @param array   $overrides Editor draft overrides.
     *
     * @return array<string, mixed> Context payload.
     */
    private function build_context( WP_Post $post, array $overrides ): array {
        $focus_keywords = $overrides['focus_keywords'] ?? get_post_meta( $post->ID, '_statute_seo_focus_keywords', true );
        $title          = isset( $overrides['post_title'] ) && is_scalar( $overrides['post_title'] ) ? (string) $overrides['post_title'] : (string) $post->post_title;

        $context = array(
            'title'             => Sanitizer::truncate( trim( $title ), self::TITLE_MAX ),
            'content'           => $this->content_text( $post, $overrides ),
            'focus_keywords'    => self::focus_keywords( $focus_keywords ),
            'tone'              => (string) Settings::get( 'content_ai', 'tone', 'professional' ),
            'language'          => (string) Settings::get( 'content_ai', 'language', 'auto' ),
            'creativity'        => (string) Settings::get( 'content_ai', 'creativity', 'balanced' ),
            'audience'          => Sanitizer::truncate( trim( (string) Settings::get( 'content_ai', 'audience', '' ) ), 300 ),
            'reading_level'     => (string) Settings::get( 'content_ai', 'reading_level', 'general' ),
            'brand_voice'       => Sanitizer::truncate( trim( (string) Settings::get( 'content_ai', 'brand_voice', '' ) ), 500 ),
            'required_terms'    => self::split_terms( (string) Settings::get( 'content_ai', 'required_terms', '' ), 10 ),
            'avoid_terms'       => self::split_terms( (string) Settings::get( 'content_ai', 'avoid_terms', '' ), 20 ),
            'suggestion_count'  => max( 3, min( 10, (int) Settings::get( 'content_ai', 'suggestion_count', 3 ) ) ),
            'length_preference' => (string) Settings::get( 'content_ai', 'length_preference', 'balanced' ),
            'include_emoji'     => (bool) Settings::get( 'content_ai', 'include_emoji', false ),
        );

        if ( isset( $overrides['post_slug'] ) && is_scalar( $overrides['post_slug'] ) ) {
            $context['slug'] = (string) $overrides['post_slug'];
        }
        // $overrides['force'] is left out: it must not change the content hash.
        // dispatch_ai() adds it to the context after hashing.

        return $context;
    }


    /**
     * Plain text of the post content, as the audit reads it.
     *
     * Renders blocks and page builder content and strips the markup, so the
     * cloud reads what visitors read. The editor draft content, when sent,
     * is used instead of the saved content.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post      Post the request is for.
     * @param array   $overrides Editor draft overrides.
     *
     * @return string Plain text, empty when the post has no content.
     */
    private function content_text( WP_Post $post, array $overrides ): string {
        if ( isset( $overrides['post_content'] ) && is_scalar( $overrides['post_content'] ) ) {
            $post               = clone $post;
            $post->post_content = (string) $overrides['post_content'];
        }

        return ( new AuditContext( $post ) )->content_text;
    }

    /**
     * Focus keywords as the list of strings the cloud accepts.
     *
     * Takes the stored array or the comma-separated draft value; drops empty
     * entries, which the cloud rejects, and caps the length of each keyword.
     *
     * @since 1.0.0
     *
     * @param mixed $value Stored focus keywords (array) or a comma-separated string.
     *
     * @return array<int, string> Keywords.
     */
    private static function focus_keywords( $value ): array {
        $list = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
        $list = array_filter( $list, 'is_scalar' );

        return array_map(
            static function ( string $keyword ): string {
                return Sanitizer::truncate( $keyword, self::KEYWORD_MAX );
            },
            Sanitizer::string_list( $list, self::KEYWORDS_LIMIT )
        );
    }

    /**
     * Split a comma-separated settings string into a clean, capped array.
     *
     * Trims each entry, drops empties, deduplicates, and caps at $limit. Built
     * on {@see Sanitizer::string_list()} so all list-shaped settings flow
     * through one sanitizer.
     *
     * @since 1.0.0
     *
     * @param string $value Raw comma-separated string from the settings textarea.
     * @param int    $limit Maximum number of entries to retain.
     *
     * @return array<int, string>
     */
    private static function split_terms( string $value, int $limit ): array {
        if ( '' === trim( $value ) ) {
            return array();
        }
        return Sanitizer::string_list( array_map( 'trim', explode( ',', $value ) ), $limit );
    }

    /**
     * Derive the cache hash from a content string and an already-computed context.
     *
     * Kept separate from {@see build_context()} so the dispatcher can read
     * focus keywords and settings exactly once per request. Every field in
     * the context contributes to the hash so any tuning change invalidates
     * previously cached suggestions.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $context Pre-built context, including the content.
     *
     * @return string 64-character hex SHA-256 hash.
     */
    private function content_hash_from( array $context ): string {
        return hash( 'sha256', (string) wp_json_encode( $context ) );
    }
}
