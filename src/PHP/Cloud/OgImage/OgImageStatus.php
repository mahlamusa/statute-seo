<?php
/**
 * Per-post social image render status.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\PendingJobs;

defined( 'ABSPATH' ) || exit;

/**
 * Records the latest social image render of a post, so the SEO panel can poll it.
 *
 * Statute Cloud renders on a queue: a new render is `queued` with its job ID
 * until the result webhook arrives or a status poll finds it finished, then
 * `completed` with the image in the Media Library, or `failed` with a
 * message. A queued render older than the pending-job lifetime, or queued
 * before the site last disconnected, is read as failed.
 *
 * The hash of the request of the last completed render is kept apart, so the
 * automatic re-render can tell whether anything drawn changed since.
 *
 * @since 1.0.0
 */
final class OgImageStatus {

    /**
     * Post meta holding the latest render.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_social_image_status';

    /**
     * Post meta holding the request hash of the last completed render.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const RENDERED_META = '_statute_seo_social_image_hash';

    /**
     * Status while Statute Cloud renders.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUEUED = 'queued';

    /**
     * Status once the image is in the Media Library.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const COMPLETED = 'completed';

    /**
     * Status after the render failed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Record a queued render.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $job_id  Statute Cloud job ID.
     * @param string $hash    Hash of the render request.
     *
     * @return void
     */
    public static function queued( int $post_id, string $job_id, string $hash ): void {
        self::set(
            $post_id,
            self::QUEUED,
            array(
                'job_id' => $job_id,
                'hash'   => $hash,
            )
        );
    }

    /**
     * Record a finished render and remember its request hash.
     *
     * @since 1.0.0
     *
     * @param int                                                             $post_id Post ID.
     * @param string                                                          $hash    Hash of the render request.
     * @param array{attachment_id: int, url: string, width: int, height: int} $image   The image in the Media Library.
     *
     * @return void
     */
    public static function completed( int $post_id, string $hash, array $image ): void {
        self::set(
            $post_id,
            self::COMPLETED,
            array(
                'hash'          => $hash,
                'attachment_id' => $image['attachment_id'],
                'url'           => $image['url'],
            )
        );
        update_post_meta( $post_id, self::RENDERED_META, $hash );
    }

    /**
     * Record a failed render.
     *
     * The last image stays in the record, so the panel can still show it. A
     * request Statute Cloud refused for good (an unsupported title, an image
     * it cannot use) keeps its hash, so the same request is not sent again
     * until something changes; a failure worth retrying keeps none.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $message Message to show.
     * @param string $hash    Hash of a request refused for good, or an empty string.
     *
     * @return void
     */
    public static function failed( int $post_id, string $message, string $hash ): void {
        $last = self::get( $post_id );
        self::set(
            $post_id,
            self::FAILED,
            array(
                'message'       => $message,
                'hash'          => $hash,
                'attachment_id' => null !== $last ? $last['attachment_id'] : 0,
                'url'           => null !== $last ? $last['url'] : '',
            )
        );
    }

    /**
     * The latest render of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, job_id: string, hash: string, message: string, attachment_id: int, url: string, at: int}|null The render, or null when none ran. A queued render whose result can no longer arrive is returned as failed.
     */
    public static function get( int $post_id ): ?array {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $value ) || empty( $value['status'] ) ) {
            return null;
        }
        $status = array(
            'status'        => (string) $value['status'],
            'job_id'        => (string) ( $value['job_id'] ?? '' ),
            'hash'          => (string) ( $value['hash'] ?? '' ),
            'message'       => (string) ( $value['message'] ?? '' ),
            'attachment_id' => (int) ( $value['attachment_id'] ?? 0 ),
            'url'           => (string) ( $value['url'] ?? '' ),
            'at'            => (int) ( $value['at'] ?? 0 ),
        );
        $lost   = self::QUEUED === $status['status'] ? self::lost_message( $value ) : '';
        if ( '' !== $lost ) {
            $status['status']  = self::FAILED;
            $status['message'] = $lost;
            $status['hash']    = '';
        }

        return $status;
    }

    /**
     * Why the result of a queued render can no longer arrive.
     *
     * Shared with OgImagePreview, whose queued previews expire the same way.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $record Saved record of a queued render, with its `at` time and connection stamp.
     *
     * @return string The message to show, or an empty string while the result can still arrive.
     */
    public static function lost_message( array $record ): string {
        if ( ! ConnectionStamp::matches( $record ) ) {
            return ConnectionStamp::disconnected_message();
        }
        if ( PendingJobs::outlived( (int) ( $record['at'] ?? 0 ) ) ) {
            return __( 'No social image arrived from Statute Cloud. Create it again.', 'statute-seo' );
        }

        return '';
    }

    /**
     * Request hash of the last completed render of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Hash, or an empty string when no render completed.
     */
    public static function rendered_hash( int $post_id ): string {
        $hash = get_post_meta( $post_id, self::RENDERED_META, true );

        return is_string( $hash ) ? $hash : '';
    }

    /**
     * Save a post's render record.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param string               $status  QUEUED, COMPLETED or FAILED.
     * @param array<string, mixed> $fields  Fields of that status.
     *
     * @return void
     */
    private static function set( int $post_id, string $status, array $fields ): void {
        if ( $post_id < 1 ) {
            return;
        }
        update_post_meta(
            $post_id,
            self::META_KEY,
            array_merge(
                $fields,
                array(
                    'status'     => $status,
                    'at'         => time(),
                    'connection' => ConnectionStamp::current(),
                )
            )
        );
    }
}
