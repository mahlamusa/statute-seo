<?php
/**
 * Body text and excerpt of a post as visitors may see them.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the body of a password protected post out of front-end output
 * and Statute Cloud requests.
 *
 * Every output a visitor can read (head tags, JSON-LD, llms.txt and
 * llms-full.txt, sitemaps) reads the body and excerpt of a post through
 * this class. A post with a password gives an empty body and excerpt,
 * whether or not the visitor entered the password: these outputs are
 * cached and shared (page caches, link previews, llms files), so they must
 * not depend on the password cookie. The title and SEO fields set on the
 * post stay usable. The AI tools use it too, so the body never leaves the
 * site.
 *
 * @since 1.0.0
 */
final class ProtectedPost {

    /**
     * Whether a post has a password.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return bool True when the post has a password.
     */
    public static function is_protected( WP_Post $post ): bool {
        return '' !== (string) $post->post_password;
    }

    /**
     * Raw body content of a post, empty when the post has a password.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return string Raw post content.
     */
    public static function content( WP_Post $post ): string {
        return self::is_protected( $post ) ? '' : (string) $post->post_content;
    }

    /**
     * Manual excerpt of a post, empty when the post has a password.
     *
     * WordPress hides even a manual excerpt of a protected post, so it is
     * treated as body text too.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return string Raw post excerpt.
     */
    public static function excerpt( WP_Post $post ): string {
        return self::is_protected( $post ) ? '' : (string) $post->post_excerpt;
    }

    /**
     * Whether the post with the given ID has a password.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the post exists and has a password.
     */
    public static function is_protected_id( int $post_id ): bool {
        $post = $post_id > 0 ? get_post( $post_id ) : null;

        return $post instanceof WP_Post && self::is_protected( $post );
    }
}
