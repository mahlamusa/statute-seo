<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Services\LinkExtractor;
use StatuteSeo\Settings;
use WP_Post;

/**
 * Link Counter module: records the number of internal and external links
 * for posts on save.
 */
class LinkCounter {

    const META_INTERNAL_LINKS = '_statute_seo_internal_links';
    const META_EXTERNAL_LINKS = '_statute_seo_external_links';

    /**
     * Register hooks.
     */
    public function register_hooks(): void {
        add_action( 'save_post', array( $this, 'on_save_post' ), 20, 2 );
        add_action( 'delete_post', array( $this, 'on_delete_post' ) );
    }

    /**
     * Extract and store link counts when a post is saved.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function on_save_post( int $post_id, WP_Post $post ): void {
        if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
            return;
        }

        $post_types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) || ! in_array( $post->post_type, $post_types, true ) ) {
            return;
        }

        $content   = $this->get_post_content( $post_id, $post );
        $link_data = LinkExtractor::extract( $content );

        update_post_meta( $post_id, self::META_INTERNAL_LINKS, $link_data['internal_count'] );
        update_post_meta( $post_id, self::META_EXTERNAL_LINKS, $link_data['external_count'] );
    }

    /**
     * Clean up link count meta when a post is deleted.
     *
     * @param int $post_id Post ID.
     */
    public function on_delete_post( int $post_id ): void {
        delete_post_meta( $post_id, self::META_INTERNAL_LINKS );
        delete_post_meta( $post_id, self::META_EXTERNAL_LINKS );
    }

    /**
     * Get post content, preferring unsaved editor content when user can edit.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     * @return string Post content.
     */
    private function get_post_content( int $post_id, WP_Post $post ): string {
        if ( current_user_can( 'edit_post', $post_id ) && isset( $_POST['post_content'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            return sanitize_textarea_field( wp_unslash( $_POST['post_content'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
        }
        return $post->post_content;
    }
}
