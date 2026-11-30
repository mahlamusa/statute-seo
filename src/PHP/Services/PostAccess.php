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

    /**
     * Published, password protected posts of other users that the current user may not read.
     *
     * Lists of published posts leave these out in the query, so a page is
     * never shorter for a post the user cannot see. Only post types whose
     * `edit_others_posts` capability the user lacks are looked up, so for
     * editors and administrators this runs no query.
     *
     * @since 1.0.0
     *
     * @param string[] $post_types Post types the list queries.
     *
     * @return int[] Post IDs to leave out.
     */
    public static function hidden_password_post_ids( array $post_types ): array {
        return self::unreadable_post_ids(
            $post_types,
            array(
                'post_status'  => 'publish',
                'has_password' => true,
            )
        );
    }

    /**
     * Unpublished posts of other users (drafts, pending, scheduled, private) that the current user may not read.
     *
     * The find posts ability for AI agents lists posts of any status and
     * leaves these out in the query, so a page is never shorter and a total
     * never counts a post the user cannot see. Like
     * {@see self::hidden_password_post_ids()}, it runs no query for editors
     * and administrators.
     *
     * @since 1.0.0
     *
     * @param string[] $post_types Post types the list queries.
     * @param string[] $statuses   Post statuses the list queries; `publish` is ignored.
     *
     * @return int[] Post IDs to leave out.
     */
    public static function hidden_unpublished_post_ids( array $post_types, array $statuses ): array {
        $statuses = array_values( array_diff( $statuses, array( 'publish' ) ) );
        if ( empty( $statuses ) ) {
            return array();
        }

        return self::unreadable_post_ids( $post_types, array( 'post_status' => $statuses ) );
    }

    /**
     * Posts of other users matching a query that the current user may not read.
     *
     * Only post types whose `edit_others_posts` capability the user lacks
     * are looked up.
     *
     * @since 1.0.0
     *
     * @param string[]             $post_types Post types the list queries.
     * @param array<string, mixed> $query      Status and other `get_posts()` arguments.
     *
     * @return int[] Post IDs.
     */
    private static function unreadable_post_ids( array $post_types, array $query ): array {
        $types = array_values(
            array_filter(
                $post_types,
                static function ( string $type ): bool {
                    $object = get_post_type_object( $type );
                    return $object && ! current_user_can( $object->cap->edit_others_posts );
                }
            )
        );
        if ( empty( $types ) ) {
            return array();
        }

        $ids = get_posts(
            array_merge(
                array(
                    'post_type'        => $types,
                    'author__not_in'   => array( get_current_user_id() ),
                    'fields'           => 'ids',
                    'posts_per_page'   => -1,
                    'no_found_rows'    => true,
                    'suppress_filters' => false,
                ),
                $query
            )
        );

        return array_values(
            array_filter(
                array_map( 'intval', (array) $ids ),
                static function ( int $post_id ): bool {
                    return ! self::can_read( $post_id );
                }
            )
        );
    }
}
