<?php
/**
 * Per-post access rules for the SEO data of a post.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current user may read or change the SEO data of one post.
 *
 * A published post of a public post type without a password is public, so
 * its SEO data needs `read_post`. Any other post (draft, pending, private,
 * scheduled, password protected, or of a type the public cannot view such
 * as a reusable block) needs `edit_post`, as does every change. A post ID
 * that does not exist is refused like a post the user may not read, so the
 * answer never tells whether the ID exists.
 *
 * @since 1.0.0
 */
final class PostAccess {

    /**
     * Whether the current user may read the SEO data of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the post exists and the user may read it.
     */
    public static function can_read( int $post_id ): bool {
        $post = $post_id > 0 ? get_post( $post_id ) : null;
        if ( ! $post ) {
            return false;
        }

        if ( 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type ) ) {
            return current_user_can( 'read_post', $post->ID );
        }

        return current_user_can( 'edit_post', $post->ID );
    }

    /**
     * Whether the current user may change the SEO data of a post or audit it.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the post exists and the user may edit it.
     */
    public static function can_edit( int $post_id ): bool {
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }
}
