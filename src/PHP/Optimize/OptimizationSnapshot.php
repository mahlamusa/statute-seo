<?php
/**
 * Pre-optimize snapshot store.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Utils\Sanitizer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Captures a post's content, featured image and SEO fields before an AI optimize and restores them on revert.
 *
 * A revision is still saved for the post history, but Revert writes back the
 * content stored in the snapshot itself, so it can never restore an autosave
 * or someone else's later revision. Revert is refused when the post changed
 * after the optimize, so it never silently overwrites newer edits.
 *
 * @since 1.0.0 Slashes saved values so backslashes survive.
 */
final class OptimizationSnapshot {

    /**
     * Transient key prefix, keyed by post ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TRANSIENT_PREFIX = 'statute_seo_pre_optimize_';

    /**
     * Error code when the post changed after the optimize.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const POST_CHANGED = 'post_changed';

    /**
     * SEO meta keys captured and restored.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const META_KEYS = array(
        'title'            => '_statute_seo_title',
        'meta_description' => '_statute_seo_meta_description',
        'focus_keywords'   => '_statute_seo_focus_keywords',
    );

    /**
     * Save a revision and snapshot the content, featured image and SEO fields.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post about to be optimized.
     *
     * @return void
     */
    public function capture( int $post_id ): void {
        wp_save_post_revision( $post_id );

        $snapshot = array(
            'content'      => (string) get_post_field( 'post_content', $post_id, 'raw' ),
            'thumbnail_id' => (int) get_post_thumbnail_id( $post_id ),
        );
        foreach ( self::META_KEYS as $field => $key ) {
            $snapshot[ $field ] = get_post_meta( $post_id, $key, true );
        }

        set_transient( self::TRANSIENT_PREFIX . $post_id, $snapshot, WEEK_IN_SECONDS );
    }

    /**
     * Remember the content the optimize left, so Revert can tell whether the post changed since.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $content Post content after the optimize.
     *
     * @return void
     */
    public function record_result( int $post_id, string $content ): void {
        $snapshot = get_transient( self::TRANSIENT_PREFIX . $post_id );
        if ( ! is_array( $snapshot ) ) {
            return;
        }
        $snapshot['result_hash'] = md5( $content );
        set_transient( self::TRANSIENT_PREFIX . $post_id, $snapshot, WEEK_IN_SECONDS );
    }

    /**
     * Keep the last optimize revertable across a plugin edit made after it.
     *
     * Inserting or undoing an internal link changes the post without being
     * an optimize. When the optimize could be reverted just before that edit,
     * its recorded result moves to the edited content, so Revert stays
     * available and still restores the post as it was before the optimize.
     * Otherwise nothing changes.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $before  Post content before the edit.
     * @param string $after   Post content after the edit.
     *
     * @return void
     */
    public function carry( int $post_id, string $before, string $after ): void {
        $snapshot = get_transient( self::TRANSIENT_PREFIX . $post_id );
        if ( ! is_array( $snapshot ) || ( $snapshot['result_hash'] ?? '' ) !== md5( $before ) ) {
            return;
        }
        $snapshot['result_hash'] = md5( $after );
        set_transient( self::TRANSIENT_PREFIX . $post_id, $snapshot, WEEK_IN_SECONDS );
    }

    /**
     * Whether the last optimize of a post can still be reverted.
     *
     * True when a snapshot exists and the post content is still what the
     * optimize left, the same rule restore() enforces.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when Revert would succeed.
     */
    public function can_revert( int $post_id ): bool {
        $snapshot = get_transient( self::TRANSIENT_PREFIX . $post_id );
        if ( ! is_array( $snapshot ) || ! isset( $snapshot['content'], $snapshot['result_hash'] ) ) {
            return false;
        }
        return md5( (string) get_post_field( 'post_content', $post_id, 'raw' ) ) === $snapshot['result_hash'];
    }

    /**
     * Restore the snapshot taken before the last optimize.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post to revert.
     *
     * @return true|WP_Error True when restored; an error when there is no snapshot or the post changed after the optimize.
     */
    public function restore( int $post_id ): bool|WP_Error {
        $snapshot = get_transient( self::TRANSIENT_PREFIX . $post_id );
        if ( ! is_array( $snapshot ) || ! isset( $snapshot['content'] ) ) {
            return new WP_Error( 'no_snapshot', __( 'There is no AI optimization to revert for this post.', 'statute-seo' ) );
        }

        $current = (string) get_post_field( 'post_content', $post_id, 'raw' );
        if ( ! isset( $snapshot['result_hash'] ) || md5( $current ) !== $snapshot['result_hash'] ) {
            return new WP_Error(
                self::POST_CHANGED,
                __( 'This post was edited after the AI optimization, so it was not reverted. Use the post revisions to restore an earlier version.', 'statute-seo' )
            );
        }

        if ( $current !== $snapshot['content'] && ! ( new PostContentWriter() )->write( $post_id, (string) $snapshot['content'] ) ) {
            return new WP_Error( 'revert_failed', __( 'The post content could not be restored.', 'statute-seo' ) );
        }

        $this->restore_meta( $post_id, self::META_KEYS['title'], Sanitizer::title( (string) ( $snapshot['title'] ?? '' ) ) );
        $this->restore_meta( $post_id, self::META_KEYS['meta_description'], Sanitizer::meta_description( (string) ( $snapshot['meta_description'] ?? '' ) ) );
        $this->restore_meta( $post_id, self::META_KEYS['focus_keywords'], Sanitizer::focus_keywords( $snapshot['focus_keywords'] ?? array() ) );

        $this->restore_thumbnail( $post_id, (int) ( $snapshot['thumbnail_id'] ?? 0 ) );

        delete_transient( self::TRANSIENT_PREFIX . $post_id );
        return true;
    }

    /**
     * Put back the featured image the post had before the optimize.
     *
     * @since 1.0.0
     *
     * @param int $post_id      Post ID.
     * @param int $thumbnail_id Attachment ID it had, or 0 for none.
     *
     * @return void
     */
    private function restore_thumbnail( int $post_id, int $thumbnail_id ): void {
        if ( (int) get_post_thumbnail_id( $post_id ) === $thumbnail_id ) {
            return;
        }
        if ( $thumbnail_id > 0 ) {
            set_post_thumbnail( $post_id, $thumbnail_id );
        } else {
            delete_post_thumbnail( $post_id );
        }
    }

    /**
     * Write a restored meta value, deleting it when empty.
     *
     * @since 1.0.0 Slashes saved values so backslashes survive.
     *
     * @param int    $post_id Post ID.
     * @param string $key     Meta key.
     * @param mixed  $value   Sanitized value.
     *
     * @return void
     */
    private function restore_meta( int $post_id, string $key, $value ): void {
        if ( empty( $value ) ) {
            delete_post_meta( $post_id, $key );
            return;
        }
        update_post_meta( $post_id, $key, wp_slash( $value ) );
    }
}
