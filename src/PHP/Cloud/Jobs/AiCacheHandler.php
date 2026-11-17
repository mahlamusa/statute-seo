<?php
/**
 * Base class for Content AI webhook job handlers.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Shared structure for Statute Cloud AI cache handlers.
 *
 * Each concrete handler is responsible for shaping the webhook payload into a
 * cacheable array via {@see build_cache_value()}. The base class handles the
 * post existence check, the cache write, and exposes a {@see get_cached()}
 * read path. Cache storage is intentionally one-row-per-endpoint-per-post
 * (key has no hash suffix); the latest hash is stored inside the value so
 * stale rows do not accumulate as content changes.
 *
 * Subclasses MUST override:
 *   - const META_KEY — the single post-meta key used for storage.
 *   - const TYPE     — the job-type slug used by ApiClient and WebhookReceiver.
 *
 * @since 1.0.0
 */
abstract class AiCacheHandler {

    /**
     * Per-post post-meta key used for storage. Subclasses MUST override.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META_KEY = '';

    /**
     * Job-type slug used by ApiClient/WebhookReceiver. Subclasses MUST override.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = '';

    /**
     * Persist a completed AI webhook payload to the per-post cache row.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id      The post the result belongs to.
     * @param array<string, mixed> $payload      Decoded webhook JSON body from the cloud.
     * @param string               $content_hash Content hash captured at submission (cache key).
     *
     * @return void
     */
    public static function handle( int $post_id, array $payload, string $content_hash ): void {
        // Prefer the submitted hash; fall back to the hash Connect echoed back in the payload.
        // If neither is available there is no cache key, so the result cannot be stored.
        if ( '' === $content_hash ) {
            $content_hash = isset( $payload['content_hash'] ) ? (string) $payload['content_hash'] : '';
        }

        if ( ! get_post( $post_id ) || '' === $content_hash ) {
            return;
        }

        $data = static::build_cache_value( $payload );
        if ( null === $data ) {
            return;
        }

        update_post_meta(
            $post_id,
            static::META_KEY,
            wp_slash(
                array(
                    'hash'         => $content_hash,
                    'data'         => $data,
                    'generated_at' => current_time( 'mysql' ),
                )
            )
        );
    }

    /**
     * Retrieve a previously cached result, if it matches the supplied content hash.
     *
     * Returns null on cache miss, hash mismatch, or empty/invalid storage.
     *
     * @since 1.0.0
     *
     * @param int    $post_id      Post ID.
     * @param string $content_hash Content hash the caller derived from current inputs.
     *
     * @return array<string, mixed>|null Cached payload data, or null when no fresh result is stored.
     */
    public static function get_cached( int $post_id, string $content_hash ): ?array {
        $row = get_post_meta( $post_id, static::META_KEY, true );
        if ( ! is_array( $row ) || empty( $row['hash'] ) || empty( $row['data'] ) ) {
            return null;
        }
        if ( (string) $row['hash'] !== $content_hash ) {
            return null;
        }
        return is_array( $row['data'] ) ? $row['data'] : null;
    }

    /**
     * Shape the raw webhook payload into the array to be cached.
     *
     * Return null to skip caching entirely (e.g. when the payload is empty
     * or unusable — the next user click will re-submit instead of returning
     * a useless empty result).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Decoded webhook JSON body.
     *
     * @return array<string, mixed>|null
     */
    abstract protected static function build_cache_value( array $payload ): ?array;
}
