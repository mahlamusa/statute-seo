<?php
/**
 * Article wizard drafts.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves the draft the article wizard writes into.
 *
 * The wizard saves the post after the article is written and after each
 * extra. The block editor saves through its own store; the classic editor
 * has no save that keeps the page open, so it saves through this class.
 * Only a draft (or a post waiting for review) is saved: the wizard never
 * publishes and never changes a published post. Content is saved only to a
 * post type that has the editor, and nothing is saved while another user
 * has the post open.
 *
 * @since 1.0.0
 */
class ArticleDrafts {

    /**
     * Statuses of a post the wizard may save.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const EDITABLE_STATUSES = array( 'auto-draft', 'draft', 'pending' );

    /**
     * Most characters of content saved.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const CONTENT_MAX = 400000;

    /**
     * The draft as the editor needs it.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{id: int, title: string, content: string, status: string}|WP_Error The post, or `post_not_found` (404).
     */
    public function get( int $post_id ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return $this->not_found();
        }

        return array(
            'id'      => (int) $post->ID,
            'title'   => (string) $post->post_title,
            'content' => (string) $post->post_content,
            'status'  => (string) $post->post_status,
        );
    }

    /**
     * Save the wizard's article to the draft.
     *
     * An auto-draft becomes a draft; a post waiting for review stays so.
     * The content is filtered to what post content may hold, unless the
     * user may post any HTML. The article in it was already sanitized in the
     * browser before it went into the editor.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $fields  `title`, `content` and `slug`; a field that is missing is left as it is.
     *
     * @return array{id: int, title: string, content: string, status: string}|WP_Error The saved post, `post_not_found` (404),
     *         `not_a_draft` (409), `no_editor` (409), `post_locked` (423), `content_too_long` (400) or the save error.
     */
    public function save( int $post_id, array $fields ): array|WP_Error {
        $post = get_post( $post_id );
        if ( ! $post instanceof WP_Post ) {
            return $this->not_found();
        }
        if ( ! in_array( $post->post_status, self::EDITABLE_STATUSES, true ) ) {
            return new WP_Error( 'not_a_draft', __( 'This post is not a draft, so the wizard does not save it. Write the article in a new draft instead.', 'statute-seo' ), array( 'status' => 409 ) );
        }
        if ( isset( $fields['content'] ) && ! post_type_supports( $post->post_type, 'editor' ) ) {
            return new WP_Error( 'no_editor', __( 'This type of post has no content editor, so the article cannot be saved to it.', 'statute-seo' ), array( 'status' => 409 ) );
        }
        if ( $this->locked( $post_id ) ) {
            return new WP_Error( 'post_locked', __( 'Someone else is editing this post, so the draft was not saved.', 'statute-seo' ), array( 'status' => 423 ) );
        }

        $update = array(
            'ID'          => $post_id,
            'post_status' => 'pending' === $post->post_status ? 'pending' : 'draft',
        );
        if ( isset( $fields['title'] ) && is_string( $fields['title'] ) ) {
            $update['post_title'] = sanitize_text_field( $fields['title'] );
        }
        if ( isset( $fields['content'] ) && is_string( $fields['content'] ) ) {
            if ( strlen( $fields['content'] ) > self::CONTENT_MAX ) {
                return new WP_Error( 'content_too_long', __( 'The article is too long to save.', 'statute-seo' ), array( 'status' => 400 ) );
            }
            // The content holds what the author had before the article too, so an author allowed to post any HTML keeps it, as on a normal save.
            $update['post_content'] = current_user_can( 'unfiltered_html' ) ? $fields['content'] : wp_kses_post( $fields['content'] );
        }
        if ( isset( $fields['slug'] ) && is_string( $fields['slug'] ) && '' !== trim( $fields['slug'] ) ) {
            $update['post_name'] = sanitize_title( $fields['slug'] );
        }

        $saved = wp_update_post( wp_slash( $update ), true );
        if ( is_wp_error( $saved ) ) {
            return $saved;
        }

        return $this->get( $post_id );
    }

    /**
     * Whether another user has the post open in the editor.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True while another user holds the post lock.
     */
    private function locked( int $post_id ): bool {
        if ( ! function_exists( 'wp_check_post_lock' ) ) {
            require_once ABSPATH . 'wp-admin/includes/post.php';
        }

        return false !== wp_check_post_lock( $post_id );
    }

    /**
     * The error for a post that does not exist.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error.
     */
    private function not_found(): WP_Error {
        return new WP_Error( 'post_not_found', __( 'The post was not found.', 'statute-seo' ), array( 'status' => 404 ) );
    }
}
