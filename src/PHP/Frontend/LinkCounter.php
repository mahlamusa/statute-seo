<?php
/**
 * Records the number of internal and external links in each post.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Services\LinkExtractor;
use StatuteSeo\TrackedPostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Link Counter module: records the number of internal and external links
 * for posts on save.
 *
 * @since 1.0.0
 */
class LinkCounter {

    const META_INTERNAL_LINKS = '_statute_seo_internal_links';
    const META_EXTERNAL_LINKS = '_statute_seo_external_links';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
        add_action( 'delete_post', array( $this, 'on_delete_post' ) );
    }

    /**
     * Extract and store link counts when a post is saved.
     *
     * Counts the content WordPress just saved, not the raw request body:
     * save_post fires after the post is written, so the saved content is the
     * same text, already filtered by WordPress.
     *
     * @since 1.0.0
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     *
     * @return void
     */
    public function on_save_post( int $post_id, WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        if ( ! in_array( $post->post_type, TrackedPostTypes::get(), true ) ) {
            return;
        }

        $link_data = LinkExtractor::extract( $post->post_content );

        update_post_meta( $post_id, self::META_INTERNAL_LINKS, $link_data['internal_count'] );
        update_post_meta( $post_id, self::META_EXTERNAL_LINKS, $link_data['external_count'] );
    }

    /**
     * Clean up link count meta when a post is deleted.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    public function on_delete_post( int $post_id ): void {
        delete_post_meta( $post_id, self::META_INTERNAL_LINKS );
        delete_post_meta( $post_id, self::META_EXTERNAL_LINKS );
    }
}
