<?php
/**
 * Statute Cloud internal-links job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Stores internal link suggestions from Statute Cloud until the user acts on them.
 *
 * The webhook only stores the suggestions; nothing is written to the post
 * until the user inserts one. Each stored suggestion keeps the target post ID,
 * never a URL from the cloud: the link URL is always built locally when a
 * suggestion is shown or inserted. A failed job is remembered per content hash
 * so the polling browser can stop and say so.
 *
 * @since 1.0.0
 */
final class InternalLinksHandler extends AiCacheHandler {

    /**
     * Single per-post post-meta key used for storage.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '_statute_seo_ai_cache_internal_links';

    /**
     * Job-type slug shared with ApiClient and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'internal_links';

    /**
     * Post-meta key of the last failed job.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED_META_KEY = '_statute_seo_internal_links_failed';

    /**
     * Longest anchor text Statute Cloud may suggest.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ANCHOR = 80;

    /**
     * Impact values a suggestion may carry.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const IMPACTS = array( 'high', 'medium', 'low' );

    /**
     * Build the cache value from a webhook payload.
     *
     * Keeps one suggestion per target post. Whether the target is still a
     * published post or page of this site is checked again whenever a
     * suggestion is shown or inserted.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Decoded webhook result.
     *
     * @return array<string, mixed>|null Cache value, or null when the payload yields no usable suggestion.
     */
    protected static function build_cache_value( array $payload ): ?array {
        $raw = isset( $payload['suggestions'] ) && is_array( $payload['suggestions'] ) ? $payload['suggestions'] : array();

        $suggestions = array();
        foreach ( $raw as $entry ) {
            $suggestion = self::sanitize_suggestion( $entry );
            if ( null === $suggestion || isset( $suggestions[ $suggestion['target_post_id'] ] ) ) {
                continue;
            }
            $suggestions[ $suggestion['target_post_id'] ] = $suggestion;
        }

        return empty( $suggestions ) ? null : array( 'suggestions' => array_values( $suggestions ) );
    }

    /**
     * Sanitize one suggestion from the cloud.
     *
     * @since 1.0.0
     *
     * @param mixed $entry Raw suggestion.
     *
     * @return array{target_post_id: int, anchor_text: string, context_excerpt: string, impact: string, confidence: float}|null Suggestion, or null when unusable.
     */
    private static function sanitize_suggestion( $entry ): ?array {
        if ( ! is_array( $entry ) || ! isset( $entry['target_post_id'] ) || ! is_numeric( $entry['target_post_id'] ) ) {
            return null;
        }

        $target = (int) $entry['target_post_id'];
        $anchor = isset( $entry['anchor_text'] ) && is_string( $entry['anchor_text'] ) ? sanitize_text_field( $entry['anchor_text'] ) : '';
        if ( $target < 1 || '' === $anchor || mb_strlen( $anchor ) > self::MAX_ANCHOR ) {
            return null;
        }

        $impact = isset( $entry['impact'] ) && is_string( $entry['impact'] ) ? strtolower( $entry['impact'] ) : '';

        return array(
            'target_post_id'  => $target,
            'anchor_text'     => $anchor,
            'context_excerpt' => isset( $entry['context_excerpt'] ) && is_string( $entry['context_excerpt'] ) ? sanitize_text_field( $entry['context_excerpt'] ) : '',
            'impact'          => in_array( $impact, self::IMPACTS, true ) ? $impact : 'medium',
            'confidence'      => isset( $entry['confidence'] ) && is_numeric( $entry['confidence'] ) ? max( 0.0, min( 1.0, (float) $entry['confidence'] ) ) : 0.5,
        );
    }

    /**
     * The latest stored suggestions, whatever content they were made for.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{hash: string, suggestions: array<int, array<string, mixed>>}|null Stored row, or null when there is none.
     */
    public static function latest( int $post_id ): ?array {
        $row = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $row ) || ! isset( $row['data']['suggestions'] ) || ! is_array( $row['data']['suggestions'] ) ) {
            return null;
        }
        return array(
            'hash'        => (string) ( $row['hash'] ?? '' ),
            'suggestions' => $row['data']['suggestions'],
        );
    }

    /**
     * Drop one suggestion once the user inserted or dismissed it.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post ID.
     * @param int $target_post_id Target of the suggestion to drop.
     *
     * @return void
     */
    public static function forget( int $post_id, int $target_post_id ): void {
        $row = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $row ) || ! isset( $row['data']['suggestions'] ) || ! is_array( $row['data']['suggestions'] ) ) {
            return;
        }

        $row['data']['suggestions'] = array_values(
            array_filter(
                $row['data']['suggestions'],
                static function ( $suggestion ) use ( $target_post_id ): bool {
                    return ! is_array( $suggestion ) || (int) ( $suggestion['target_post_id'] ?? 0 ) !== $target_post_id;
                }
            )
        );
        update_post_meta( $post_id, self::META_KEY, $row );
    }

    /**
     * Remember a failed internal-links job so the polling browser can stop.
     *
     * Hooked to `statute_seo_cloud_job_failed`; other job types are ignored.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job that failed.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Error payload.
     *
     * @return void
     */
    public static function failed( string $job_id, array $job, array $payload ): void {
        unset( $job_id );
        $post_id = (int) ( $job['post_id'] ?? 0 );
        $hash    = (string) ( $job['content_hash'] ?? '' );
        if ( self::TYPE !== ( $job['type'] ?? '' ) || $post_id < 1 || '' === $hash ) {
            return;
        }

        $message = isset( $payload['error']['message'] ) && is_string( $payload['error']['message'] ) ? sanitize_text_field( $payload['error']['message'] ) : '';
        update_post_meta(
            $post_id,
            self::FAILED_META_KEY,
            array(
                'hash'    => $hash,
                'message' => '' !== $message ? $message : __( 'Statute Cloud could not suggest internal links for this post.', 'statute-seo' ),
            )
        );
    }

    /**
     * Failure message of the job run for a content hash.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $hash    Content hash the job was submitted with.
     *
     * @return string|null Message, or null when that job did not fail.
     */
    public static function failure( int $post_id, string $hash ): ?string {
        $row = get_post_meta( $post_id, self::FAILED_META_KEY, true );
        if ( ! is_array( $row ) || '' === $hash || (string) ( $row['hash'] ?? '' ) !== $hash ) {
            return null;
        }
        return (string) ( $row['message'] ?? '' );
    }
}
