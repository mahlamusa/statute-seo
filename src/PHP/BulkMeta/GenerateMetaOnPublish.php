<?php
/**
 * Generate a missing SEO title and description when a post is published.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Admin\BulkActions;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Jobs\GenerateMetaOnPublishJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Queues {@see GenerateMetaOnPublishJob} when a post is first published,
 * the "Generate a missing title and description on publish" setting is on
 * and the site is connected to Statute Cloud.
 *
 * Only post types with SEO enabled are covered. The job decides which fields
 * are still empty, so a title or description saved with the publish is kept.
 * The run is made as the user who published the post, who may edit it; a
 * scheduled post published by cron has no current user, so its author is used.
 *
 * @since 1.0.0
 */
class GenerateMetaOnPublish {

    /**
     * Setting (content_ai group) that turns this on.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SETTING = 'generate_meta_on_publish';

    /**
     * Register the hook.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
    }

    /**
     * Queue the job when a post moves into the published status.
     *
     * @since 1.0.0
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Previous post status.
     * @param WP_Post $post       Post.
     *
     * @return void
     */
    public function on_transition( $new_status, $old_status, $post ): void {
        if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post ) {
            return;
        }
        if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
            return;
        }
        if ( ! in_array( $post->post_type, BulkActions::get_post_types(), true ) ) {
            return;
        }
        if ( ! Settings::get( 'content_ai', self::SETTING, false ) || ! ( new CredentialStore() )->is_connected() ) {
            return;
        }

        $user_id = get_current_user_id();
        JobDispatcher::async( new GenerateMetaOnPublishJob( (int) $post->ID, $user_id > 0 ? $user_id : (int) $post->post_author ) );
    }
}
