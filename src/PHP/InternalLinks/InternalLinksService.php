<?php
/**
 * Internal link suggestions service.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Cloud\ProtectedPostRefusal;
use StatuteSeo\Optimize\SitePostsProvider;
use StatuteSeo\Utils\Sanitizer;
use StatuteSeo\Writing\VoicePreferences;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Asks Statute Cloud for internal link suggestions and reads them back.
 *
 * The request sends the post's saved title, the text of its paragraphs and
 * lists (the only blocks a link can go in, {@see LinkableText}) plus the
 * site's own published posts and pages as the only allowed link targets.
 * Results are cached per hash of everything sent, so a changed post or a newly published
 * target asks again; asking again on purpose, or after every cached
 * suggestion was used, starts a new generation with its own hash so the new
 * result is never confused with the previous one. Asking for the same
 * content again while its job still runs returns that job instead of paying
 * for a second one. The post's {@see PostJobClaims} lock is held from that check
 * until the new job is remembered, so overlapping requests (the editor
 * drawer and an AI agent, say) never both pay for it. Requesting never
 * changes the post; links are only added
 * when the user inserts a suggestion ({@see InternalLinkInserter}).
 *
 * @since 1.0.0
 */
final class InternalLinksService {

    /**
     * Job is waiting for its webhook.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PENDING = 'pending';

    /**
     * Suggestions are available.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * The job failed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Nothing was requested for the post yet.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const IDLE = 'idle';

    /**
     * Error code for a post another request is still sending a suggestion job for.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const IN_PROGRESS = 'in_progress';

    /**
     * Post-meta key of the suggestion generation, bumped whenever new suggestions are asked for on purpose.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GENERATION_META_KEY = '_statute_seo_internal_links_generation';

    /**
     * Longest candidate title Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_TITLE = 255;

    /**
     * Statute Cloud client.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api;

    /**
     * Link candidate provider.
     *
     * @since 1.0.0
     *
     * @var SitePostsProvider
     */
    private SitePostsProvider $candidates;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ApiClient         $api        Statute Cloud client.
     * @param SitePostsProvider $candidates Link candidate provider.
     */
    public function __construct( ApiClient $api, SitePostsProvider $candidates ) {
        $this->api        = $api;
        $this->candidates = $candidates;
    }

    /**
     * Return cached suggestions for the post, or queue a job for them.
     *
     * @since 1.0.0
     *
     * @param int  $post_id Post to suggest links for.
     * @param bool $force   Ask again even when suggestions for this content are cached.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>, reused?: bool}|WP_Error
     *         Completed with suggestions, or pending with the hash to poll (`reused` true when it follows a job already
     *         running for the same content); an error when the post cannot be sent, another request is sending a job for
     *         it (`in_progress`, 409) or the cloud refused.
     */
    public function request( int $post_id, bool $force ) {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return new WP_Error( 'post_not_found', __( 'Post not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }
        $refusal = ProtectedPostRefusal::for_post( $post );
        if ( null !== $refusal ) {
            return $refusal;
        }
        $context = $this->context( $post );
        if ( '' === $context['content'] ) {
            return new WP_Error( 'empty_content', __( 'Add some paragraphs to this post before asking for link suggestions.', 'statute-seo' ), array( 'status' => 422 ) );
        }
        if ( empty( $context['site_posts'] ) ) {
            return new WP_Error( 'no_link_targets', __( 'There are no other published posts or pages to link to yet.', 'statute-seo' ), array( 'status' => 422 ) );
        }

        // Suggestions already made for this content are free, so they are answered without the post's lock.
        $cached = $force ? null : $this->cached( $post_id, $this->hash( $context, (int) get_post_meta( $post_id, self::GENERATION_META_KEY, true ) ) );
        if ( null !== $cached && ! empty( $cached['suggestions'] ) ) {
            return $cached;
        }

        $claims = new PostJobClaims( InternalLinksHandler::TYPE );
        if ( ! $claims->hold( $post_id ) ) {
            return new WP_Error( self::IN_PROGRESS, __( 'Link suggestions for this post are already being requested. Wait a moment, then check their status.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        try {
            return $this->request_held( $post_id, $context, $force );
        } finally {
            $claims->release();
        }
    }

    /**
     * Return cached suggestions or queue a job, while the caller holds the post's lock.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post to suggest links for.
     * @param array<string, mixed> $context Context sent to Statute Cloud.
     * @param bool                 $force   Ask again even when suggestions for this content are cached.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>, reused?: bool}|WP_Error
     *         Completed with suggestions, or pending with the hash to poll (`reused` true when it follows a job already
     *         running for the same content); the error when the cloud refused.
     */
    private function request_held( int $post_id, array $context, bool $force ) {
        $generation = (int) get_post_meta( $post_id, self::GENERATION_META_KEY, true );
        if ( ! $force ) {
            $hash   = $this->hash( $context, $generation );
            $status = $this->cached( $post_id, $hash );
            if ( null !== $status && ! empty( $status['suggestions'] ) ) {
                return $status;
            }
            if ( null === $status && $this->in_flight( $post_id, $hash ) ) {
                return $this->pending( $hash ) + array( 'reused' => true );
            }
            $force = null !== $status;
        }
        if ( $force ) {
            // A new generation gives the new job its own hash, so polling never mistakes the previous result for it.
            ++$generation;
            update_post_meta( $post_id, self::GENERATION_META_KEY, $generation );
        }
        $hash = $this->hash( $context, $generation );

        delete_post_meta( $post_id, InternalLinksHandler::FAILED_META_KEY );
        InternalLinksHandler::expect( $post_id, $hash );
        $receipt = $this->api->suggest_internal_links( $post_id, $hash, $context );
        if ( is_wp_error( $receipt ) ) {
            return $this->unavailable_when_missing( $receipt );
        }
        LatestPostJob::remember( $post_id, InternalLinksHandler::TYPE, $receipt->job_id, $hash );

        return $this->pending( $hash );
    }

    /**
     * The completed status of the suggestions cached for the post's content.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $hash    Hash of the content and generation.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>}|null Completed status, or null when
     *                                                                                               none are cached.
     */
    private function cached( int $post_id, string $hash ): ?array {
        $cached = InternalLinksHandler::get_cached( $post_id, $hash );

        return null === $cached ? null : $this->completed( $post_id, $hash, $cached['suggestions'] ?? array() );
    }

    /**
     * Status of a requested job, or the latest stored suggestions.
     *
     * A job that is no longer in flight and left neither a result nor a
     * failure, for example one lost to a reconnect or an expired pending
     * record, reads as failed, since no result can arrive for it any more.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $hash    Hash returned when the job was queued; empty for the job requested last while it
     *                        runs, otherwise the latest stored suggestions.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>, message?: string} Status.
     */
    public function status( int $post_id, string $hash ): array {
        if ( '' === $hash ) {
            $requested = (string) get_post_meta( $post_id, InternalLinksHandler::REQUESTED_META_KEY, true );
            if ( '' !== $requested && $this->in_flight( $post_id, $requested ) ) {
                return $this->pending( $requested );
            }

            $latest = InternalLinksHandler::latest( $post_id );
            return null === $latest
                ? array(
                    'status'      => self::IDLE,
                    'hash'        => '',
                    'suggestions' => array(),
                )
                : $this->completed( $post_id, $latest['hash'], $latest['suggestions'] );
        }

        $cached = InternalLinksHandler::get_cached( $post_id, $hash );
        if ( null !== $cached ) {
            return $this->completed( $post_id, $hash, $cached['suggestions'] ?? array() );
        }

        $failure = InternalLinksHandler::failure( $post_id, $hash );
        if ( null !== $failure ) {
            return array(
                'status'      => self::FAILED,
                'hash'        => $hash,
                'suggestions' => array(),
                'message'     => $failure,
            );
        }

        if ( ! $this->in_flight( $post_id, $hash ) ) {
            // No result arrived and the job is gone (expired, or lost to a reconnect), so none will.
            return array(
                'status'      => self::FAILED,
                'hash'        => $hash,
                'suggestions' => array(),
                'message'     => __( 'Statute Cloud did not return a result. Try again.', 'statute-seo' ),
            );
        }

        return $this->pending( $hash );
    }

    /**
     * Whether the job requested last for the post runs for this hash.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $hash    Request hash.
     *
     * @return bool True while a job for the hash waits for its webhook.
     */
    private function in_flight( int $post_id, string $hash ): bool {
        $job = LatestPostJob::in_flight( $post_id, InternalLinksHandler::TYPE );
        return null !== $job && $job['hash'] === $hash;
    }

    /**
     * A pending status.
     *
     * @since 1.0.0
     *
     * @param string $hash Hash of the job to poll.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>} Pending status.
     */
    private function pending( string $hash ): array {
        return array(
            'status'      => self::PENDING,
            'hash'        => $hash,
            'suggestions' => array(),
        );
    }

    /**
     * A completed status with the suggestions that can still be inserted.
     *
     * Adds each target's current title and local URL and drops targets that
     * are no longer published posts or pages of this site, and suggestions
     * whose anchor is not in a paragraph or list of the saved post. The
     * context shown is the sentence of the post that holds the anchor.
     *
     * @since 1.0.0
     *
     * @param int                              $post_id     Post ID.
     * @param string                           $hash        Hash the suggestions were made for.
     * @param array<int, array<string, mixed>> $suggestions Stored suggestions.
     *
     * @return array{status: string, hash: string, suggestions: array<int, array<string, mixed>>} Completed status.
     */
    private function completed( int $post_id, string $hash, array $suggestions ): array {
        $post     = get_post( $post_id );
        $linkable = new LinkableText();
        $texts    = $post instanceof WP_Post ? $linkable->texts( (string) $post->post_content ) : array();

        $list = array();
        foreach ( $suggestions as $suggestion ) {
            $target = (int) ( $suggestion['target_post_id'] ?? 0 );
            $url    = $target > 0 ? LinkTarget::url( $post_id, $target ) : null;
            $quote  = $linkable->quote( $texts, (string) ( $suggestion['anchor_text'] ?? '' ) );
            if ( null === $url || null === $quote ) {
                continue;
            }
            $list[] = array_merge(
                $suggestion,
                array(
                    'context_excerpt' => $quote,
                    'target_title'    => html_entity_decode( get_the_title( $target ), ENT_QUOTES, 'UTF-8' ),
                    'target_url'      => $url,
                )
            );
        }

        return array(
            'status'      => self::COMPLETED,
            'hash'        => $hash,
            'suggestions' => $list,
        );
    }

    /**
     * Context sent to Statute Cloud, also the input of the cache hash.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<string, mixed> Context.
     */
    private function context( WP_Post $post ): array {
        $site_posts = array();
        foreach ( $this->candidates->list( (int) $post->ID ) as $candidate ) {
            $site_posts[] = array(
                'id'    => $candidate['id'],
                'title' => Sanitizer::truncate( '' !== $candidate['title'] ? $candidate['title'] : $candidate['url'], self::MAX_TITLE ),
                'url'   => $candidate['url'],
            );
        }

        return array(
            'title'          => Sanitizer::truncate( (string) $post->post_title, self::MAX_TITLE ),
            'content'        => implode( "\n\n", ( new LinkableText() )->texts( (string) $post->post_content ) ),
            'focus_keywords' => Sanitizer::cloud_focus_keywords( get_post_meta( (int) $post->ID, '_statute_seo_focus_keywords', true ) ),
            'tone'           => VoicePreferences::tone(),
            'language'       => VoicePreferences::LANGUAGE_AUTO,
            'site_posts'     => $site_posts,
        );
    }

    /**
     * Cache key of a request.
     *
     * Covers the voice preferences sent with the request, so a changed voice
     * asks Statute Cloud again instead of showing the earlier suggestions.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $context    Context sent to Statute Cloud.
     * @param int                  $generation Suggestion generation of the post.
     *
     * @return string SHA-256 hash.
     */
    private function hash( array $context, int $generation ): string {
        return hash( 'sha256', $generation . '|' . wp_json_encode( array( $context, VoicePreferences::read() ) ) );
    }

    /**
     * Report a cloud without the internal links endpoint as not available yet.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the cloud client.
     *
     * @return WP_Error The same error, or `not_available` when the endpoint does not exist.
     */
    private function unavailable_when_missing( WP_Error $error ): WP_Error {
        $data = $error->get_error_data();
        if ( 'api_error' === $error->get_error_code() && is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 ) ) {
            return new WP_Error( 'not_available', __( 'Internal link suggestions are not available on Statute Cloud yet.', 'statute-seo' ), array( 'status' => 501 ) );
        }
        return $error;
    }
}
