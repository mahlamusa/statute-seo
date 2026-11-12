<?php
/**
 * GenerateMetaOnPublishJob — asks Statute Cloud for a published post's missing title and description.
 *
 * @package StatuteSeo\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Jobs;

use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Utils\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Action Scheduler job: queue a one-post titles and descriptions run for a
 * post that was just published.
 *
 * Runs after the publish request, so fields the editor saved alongside the
 * publish are already stored and only fields that are still empty are sent.
 * The run is made as the user who published the post (the author for a
 * scheduled post), whose edit rights it checks.
 *
 * @since 1.0.0
 */
class GenerateMetaOnPublishJob extends AbstractJob {

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     */
    public const HOOK = 'statute_seo_generate_meta_on_publish';

    /**
     * Post to fill.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private int $post_id;

    /**
     * User the run is made as.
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
     * @param int $post_id Published post.
     * @param int $user_id User the run is made as: the publisher, or the author for a scheduled post.
     */
    public function __construct( int $post_id = 0, int $user_id = 0 ) {
        $this->post_id = $post_id;
        $this->user_id = $user_id;
    }

    /**
     * Action Scheduler hook name.
     *
     * @since 1.0.0
     *
     * @return string Hook name.
     */
    public function get_hook(): string {
        return self::HOOK;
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
     * @return array<int, int> Post ID and user ID.
     */
    public function get_args(): array {
        return array( $this->post_id, $this->user_id );
    }

    /**
     * Queue the run for the post's empty fields.
     *
     * Nothing is sent when both fields were filled in the meantime. Cloud
     * errors (no connection, no credits) are logged; the author did not ask
     * for this run directly, so there is nobody to show a dialog to.
     *
     * @since 1.0.0
     *
     * @param mixed ...$args Post ID and user ID from Action Scheduler.
     *
     * @return void
     */
    public function handle( ...$args ): void {
        $post_id = isset( $args[0] ) ? (int) $args[0] : 0;
        $user_id = isset( $args[1] ) ? (int) $args[1] : 0;
        if ( $post_id < 1 || $user_id < 1 ) {
            return;
        }

        // Action Scheduler runs several jobs per request, so restore the user afterwards.
        $previous_user = get_current_user_id();
        wp_set_current_user( $user_id );
        try {
            $result = ( new BulkMetaService() )->queue( array( $post_id ), $user_id, BulkMetaFields::keys(), BulkMetaFields::MODE_EMPTY );
        } finally {
            wp_set_current_user( $previous_user );
        }

        if ( is_wp_error( $result ) && 'no_valid_posts' !== $result->get_error_code() ) {
            Logger::log(
                'cloud_job',
                'error',
                array(
                    'post_id' => $post_id,
                    'type'    => 'generate_meta_on_publish',
                    'message' => $result->get_error_message(),
                )
            );
        }
    }
}
