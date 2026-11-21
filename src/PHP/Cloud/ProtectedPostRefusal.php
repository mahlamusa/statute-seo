<?php
/**
 * Refusal to send a password protected post to Statute Cloud.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Frontend\ProtectedPost;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * The error an AI tool returns instead of sending a password protected post.
 *
 * The body and excerpt of a post with a password never leave the site: the
 * AI tools that work from them (titles and descriptions, keywords,
 * readability, FAQ, optimize, internal link suggestions) refuse the post
 * with this error, whatever the editor sent.
 *
 * @since 1.0.0
 */
final class ProtectedPostRefusal {

    /**
     * Error code of the refusal.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CODE = 'password_protected';

    /**
     * The refusal for a post with a password.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post the AI tool was asked to read.
     *
     * @return WP_Error|null Error (422) when the post has a password, null otherwise.
     */
    public static function for_post( WP_Post $post ): ?WP_Error {
        if ( ! ProtectedPost::is_protected( $post ) ) {
            return null;
        }

        return new WP_Error(
            self::CODE,
            __( 'This post is password protected, so its content is not sent to Statute Cloud. Remove the password to use the AI tools on it.', 'statute-seo' ),
            array( 'status' => 422 )
        );
    }
}
