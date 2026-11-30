<?php
/**
 * Who may open the SEO drawer.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\RoleManager\AiActionsCapability;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the current user gets a drawer trigger for a post or term.
 *
 * The drawer reads and saves through routes that need the Content Optimizer
 * capability or manage_options, so a trigger shows only to users who have
 * one of them and may edit the object. Everyone else gets the read-only
 * score chip.
 *
 * @since 1.0.0
 */
final class DrawerAccess {

    /**
     * Whether the current user has the Content Optimizer capability or manage_options.
     *
     * The same rule as the drawer routes' permission check. Other plugins'
     * screens, which take one capability name, name it as
     * {@see AiActionsCapability::NAME}.
     *
     * @since 1.0.0
     *
     * @return bool True when the user may use the drawer at all.
     */
    public static function can_optimize(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may read the SEO data of one post.
     *
     * The check of the posts list routes that read one post, and of the
     * post SEO read ability for AI agents.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the user may use the drawer and read the post.
     */
    public static function can_read_post( int $post_id ): bool {
        return self::can_optimize() && PostAccess::can_read( $post_id );
    }

    /**
     * Whether the current user may open the drawer for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the user may edit the post and use the drawer.
     */
    public static function can_open_post( int $post_id ): bool {
        return PostAccess::can_edit( $post_id ) && self::can_optimize();
    }

    /**
     * Whether the current user may open the drawer for a term.
     *
     * @since 1.0.0
     *
     * @param int $term_id Term ID.
     *
     * @return bool True when the user may edit the term and use the drawer.
     */
    public static function can_open_term( int $term_id ): bool {
        return $term_id > 0 && current_user_can( 'edit_term', $term_id ) && self::can_optimize();
    }
}
