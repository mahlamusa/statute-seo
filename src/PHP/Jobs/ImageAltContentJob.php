<?php
/**
 * ImageAltContentJob — fills an image's new alt text into the posts that show it.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\ImageAlt\ImageAltContentUpdater;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Optimize\PostContentWriter;

defined( 'ABSPATH' ) || exit;

/**
 * Action Scheduler job: copy an image's alt text into the img tags of the
 * posts that show it.
 *
 * Queued by the image alt text webhook once it saved the attachment alt
 * text, so finding and saving the posts never runs inside the webhook
 * request. The alt text is read when the job runs, and only posts the user
 * who started the run may edit are changed.
 *
 * @since 1.0.0
 */
class ImageAltContentJob extends AbstractJob {

    /**
     * Image whose alt text is filled in.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $attachment_id;

    /**
     * User who started the run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $user_id;

    /**
     * Construct a job instance for dispatch, or the registration singleton without arguments.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Image whose alt text is filled in.
     * @param int $user_id       User who started the run.
     */
    public function __construct( int $attachment_id = 0, int $user_id = 0 ) {
        $this->attachment_id = $attachment_id;
        $this->user_id       = $user_id;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string Hook name.
     */
    public function get_hook(): string {
        return 'statute_seo_image_alt_fill_content';
    }

    /**
     * Action Scheduler group.
     *
     * @since 1.0.0
     *
     * @return string Group name.
     */
    public function get_group(): string {
        return JobDispatcher::GROUP_AI;
    }

    /**
     * Arguments for this job instance.
     *
     * @since 1.0.0
     *
     * @return array<int, int> Attachment ID and user ID.
     */
    public function get_args(): array {
        return array( $this->attachment_id, $this->user_id );
    }

    /**
     * Fill the image's current alt text into the posts that show it.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Attachment ID and user ID from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $attachment_id = isset( $args[0] ) ? (int) $args[0] : 0;
        $user_id       = isset( $args[1] ) ? (int) $args[1] : 0;
        if ( $attachment_id < 1 || $user_id < 1 ) {
            return;
        }

        $alt = trim( (string) get_post_meta( $attachment_id, ImageAltService::ALT_META_KEY, true ) );
        if ( '' === $alt ) {
            return;
        }

        ( new ImageAltContentUpdater( new PostContentWriter() ) )->apply( $attachment_id, $alt, $user_id );
    }
}
