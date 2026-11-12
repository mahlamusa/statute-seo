<?php
/**
 * Statute Cloud image alt text job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Jobs\ImageAltContentJob;
use StatuteSeo\Jobs\JobDispatcher;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the alt text a bulk alt text job generated for an image.
 *
 * The attachment comes from the pending job, never from the payload, and the
 * payload must name the same attachment. The alt text is written only while
 * the image still has none and the user who started the run may still edit
 * it: if someone added alt text while the job ran, theirs is kept. When the
 * run asked for it, a background job then fills the alt text into the posts
 * that show the image and that user may edit, so the webhook never scans
 * posts itself.
 *
 * @since 1.0.0
 */
final class ImageAltHandler {

    /**
     * Job-type slug shared with the alt text client and WebhookReceiver.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'image_alt';

    /**
     * Longest alt text kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_LENGTH = 125;

    /**
     * Handle a completed image alt text job.
     *
     * @since 1.0.0
     *
     * @param int                  $attachment_id Attachment the job was queued for.
     * @param array<string, mixed> $result        Webhook result: {attachment_id, alt_text}.
     * @param array<string, mixed> $job           Pending job record.
     *
     * @return bool False when the result is unusable, the image is gone or the user may no longer edit it.
     */
    public static function handle( int $attachment_id, array $result, array $job ): bool {
        if ( $attachment_id < 1 || (int) ( $result['attachment_id'] ?? 0 ) !== $attachment_id ) {
            return false;
        }

        $alt     = mb_substr( trim( sanitize_text_field( (string) ( $result['alt_text'] ?? '' ) ) ), 0, self::MAX_LENGTH, 'UTF-8' );
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( '' === $alt || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) || ! user_can( $user_id, 'edit_post', $attachment_id ) ) {
            return false;
        }

        if ( ImageAltService::has_alt( $attachment_id ) ) {
            return true;
        }

        update_post_meta( $attachment_id, ImageAltService::ALT_META_KEY, wp_slash( $alt ) );

        if ( ! empty( $job['update_content'] ) ) {
            JobDispatcher::async( new ImageAltContentJob( $attachment_id, $user_id ) );
        }

        return true;
    }
}
