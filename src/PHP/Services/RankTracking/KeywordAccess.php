<?php
/**
 * Who may stop tracking a keyword.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

use StatuteSeo\Services\PostAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current user may start or stop tracking a keyword.
 *
 * Shared by the rank tracking REST routes and the rank tracking abilities.
 * Adding a keyword for a post needs `edit_post` on that post, as the
 * overview shows that post's title. Removing follows the rule for adding: a keyword added for a post needs
 * `edit_post` on that post or `manage_options`; a keyword added for no post
 * needs only rank tracking access, which the caller checks. A keyword whose
 * post was permanently deleted can also be removed by users who may edit
 * other users' posts, so it does not keep costing daily checks.
 *
 * @since 1.0.0
 */
final class KeywordAccess {

    /**
     * Whether the current user may start tracking keywords for a post.
     *
     * The caller checks rank tracking access itself.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post the keywords are added for, 0 for none.
     *
     * @return bool True for no post, or a post the user may edit.
     */
    public static function can_add( int $post_id ): bool {
        return $post_id <= 0 || PostAccess::can_edit( $post_id );
    }

    /**
     * Whether the current user may stop tracking a keyword added for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post the keyword was added for, 0 for none.
     *
     * @return bool True when the user may remove the keyword.
     */
    public static function can_remove( int $post_id ): bool {
        if ( $post_id <= 0 || current_user_can( 'manage_options' ) || PostAccess::can_edit( $post_id ) ) {
            return true;
        }

        return null === get_post( $post_id ) && current_user_can( 'edit_others_posts' );
    }
}
