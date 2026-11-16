<?php
/**
 * Per-post social image preview.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Cloud\ConnectionStamp;

defined( 'ABSPATH' ) || exit;

/**
 * Records the social image a user is previewing in the SEO panel, before they use or discard it.
 *
 * A preview is a render that is not in the Media Library and not set as the
 * Facebook or Twitter image: the panel shows it from its Statute Cloud URL.
 * It is `queued` with its job ID until the result arrives, then `ready` with
 * that URL, or `failed` with a message. It remembers the background and
 * template it was drawn with, which are saved for the post only when the user
 * uses the image ({@see OgImagePreviewService::use_preview()}).
 *
 * Kept apart from OgImageStatus, which records the renders the post uses, so
 * a preview never counts as a change for the automatic re-render and a
 * re-render never replaces a preview.
 *
 * @since 1.0.0
 */
final class OgImagePreview {

    /**
     * Post meta holding the preview.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_social_image_preview';

    /**
     * Status while Statute Cloud renders.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUEUED = 'queued';

    /**
     * Status once the image can be shown.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const READY = 'ready';

    /**
     * Status after the render failed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FAILED = 'failed';

    /**
     * Record a queued preview.
     *
     * @since 1.0.0
     *
     * @param int    $post_id    Post ID.
     * @param string $job_id     Statute Cloud job ID.
     * @param string $hash       Hash of the render request.
     * @param string $background Background it is drawn over.
     * @param string $template   Template it is drawn with.
     * @param int    $image_id   Attachment ID of the background image it is drawn over, or 0.
     *
     * @return void
     */
    public static function queued( int $post_id, string $job_id, string $hash, string $background, string $template, int $image_id ): void {
        self::set(
            $post_id,
            array(
                'status'     => self::QUEUED,
                'job_id'     => $job_id,
                'hash'       => $hash,
                'background' => $background,
                'template'   => $template,
                'image_id'   => $image_id,
            )
        );
    }

    /**
     * Record a preview that can be shown.
     *
     * @since 1.0.0
     *
     * @param int    $post_id    Post ID.
     * @param string $url        Image URL Statute Cloud returned.
     * @param string $hash       Hash of the render request.
     * @param string $background Background it is drawn over.
     * @param string $template   Template it is drawn with.
     * @param int    $image_id   Attachment ID of the background image it is drawn over, or 0.
     *
     * @return void
     */
    public static function ready( int $post_id, string $url, string $hash, string $background, string $template, int $image_id ): void {
        self::set(
            $post_id,
            array(
                'status'     => self::READY,
                'url'        => $url,
                'hash'       => $hash,
                'background' => $background,
                'template'   => $template,
                'image_id'   => $image_id,
            )
        );
    }

    /**
     * Record a failed preview.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $message Message to show.
     *
     * @return void
     */
    public static function failed( int $post_id, string $message ): void {
        $last = self::get( $post_id );
        self::set(
            $post_id,
            array(
                'status'     => self::FAILED,
                'message'    => $message,
                'background' => null !== $last ? $last['background'] : '',
                'template'   => null !== $last ? $last['template'] : '',
            )
        );
    }

    /**
     * The preview of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{status: string, job_id: string, hash: string, url: string, background: string, template: string, image_id: int, message: string}|null The preview, or null when there is none. A queued preview whose result can no longer arrive is returned as failed.
     */
    public static function get( int $post_id ): ?array {
        $value = get_post_meta( $post_id, self::META_KEY, true );
        if ( ! is_array( $value ) || empty( $value['status'] ) ) {
            return null;
        }
        $preview = array(
            'status'     => (string) $value['status'],
            'job_id'     => (string) ( $value['job_id'] ?? '' ),
            'hash'       => (string) ( $value['hash'] ?? '' ),
            'url'        => (string) ( $value['url'] ?? '' ),
            'background' => (string) ( $value['background'] ?? '' ),
            'template'   => (string) ( $value['template'] ?? '' ),
            'image_id'   => (int) ( $value['image_id'] ?? 0 ),
            'message'    => (string) ( $value['message'] ?? '' ),
        );
        $lost    = self::QUEUED === $preview['status'] ? OgImageStatus::lost_message( $value ) : '';
        if ( '' !== $lost ) {
            $preview['status']  = self::FAILED;
            $preview['message'] = $lost;
        }

        return $preview;
    }

    /**
     * Drop the preview of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public static function clear( int $post_id ): void {
        delete_post_meta( $post_id, self::META_KEY );
    }

    /**
     * Save a post's preview record.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $fields  Fields of the preview, with its status.
     *
     * @return void
     */
    private static function set( int $post_id, array $fields ): void {
        if ( $post_id < 1 ) {
            return;
        }
        update_post_meta(
            $post_id,
            self::META_KEY,
            array_merge(
                $fields,
                array(
                    'at'         => time(),
                    'connection' => ConnectionStamp::current(),
                )
            )
        );
    }
}
