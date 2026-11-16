<?php
namespace StatuteSeo\Services;

use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Queues IndexNow submissions when a post is published, updated or unpublished.
 *
 * Submissions only make sense while the Instant Indexing module is on, because
 * the module also serves the key file that IndexNow uses to verify them.
 *
 * @since 1.0.0
 */
class IndexNowAutoSubmit {

    /**
     * Register WordPress hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'transition_post_status', array( $this, 'on_post_status_transition' ), 10, 3 );
    }

    /**
     * Queue the post URL for IndexNow when it enters, stays in or leaves the published state.
     *
     * @since 1.0.0
     *
     * @param string  $new_status New post status.
     * @param string  $old_status Old post status.
     * @param WP_Post $post       Post object.
     *
     * @return void
     */
    public function on_post_status_transition( string $new_status, string $old_status, WP_Post $post ): void {
        if ( ! ModuleRegistry::is_enabled( 'instant-indexing' ) || ! Settings::get( 'instant_indexing', 'enabled', true ) ) {
            return;
        }

        if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
            return;
        }

        $allowed_types = Settings::get( 'instant_indexing', 'auto_submit_post_types', TrackedPostTypes::DEFAULTS );
        if ( ! is_array( $allowed_types ) || ! in_array( $post->post_type, $allowed_types, true ) ) {
            return;
        }

        // Published, updated while published, or moved away from published.
        if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
            return;
        }

        ( new IndexNowService() )->queue_url_for_submission( get_permalink( $post->ID ) );
    }
}
