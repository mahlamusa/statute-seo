<?php
/**
 * Post content writer for optimize and revert.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

defined( 'ABSPATH' ) || exit;

/**
 * Saves optimized or reverted post content from a webhook or REST context.
 *
 * Webhooks run with no logged-in user, so WordPress would run the content
 * through KSES and strip markup the author was allowed to use (embeds, custom
 * HTML). The content written here is the author's own markup plus AI text that
 * was inserted as escaped DOM text and links built from local permalinks, so
 * KSES is suspended for the write and restored afterwards.
 *
 * @since 1.0.0
 */
final class PostContentWriter {

    /**
     * Save new content for a post.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $content New raw content.
     *
     * @return bool True on success.
     */
    public function write( int $post_id, string $content ): bool {
        return $this->without_kses(
            static function () use ( $post_id, $content ) {
                return wp_update_post(
                    array(
                        'ID'           => $post_id,
                        'post_content' => wp_slash( $content ),
                    ),
                    true
                );
            }
        );
    }

    /**
     * Restore a post revision.
     *
     * @since 1.0.0
     *
     * @param int $revision_id Revision ID.
     *
     * @return bool True on success.
     */
    public function restore_revision( int $revision_id ): bool {
        return $this->without_kses(
            static function () use ( $revision_id ) {
                return wp_restore_post_revision( $revision_id );
            }
        );
    }

    /**
     * Run a post write with KSES content filters suspended.
     *
     * @since 1.0.0
     *
     * @param callable $write Performs the write; returns a post ID, WP_Error, false or null.
     *
     * @return bool True when the write returned a post ID.
     */
    private function without_kses( callable $write ): bool {
        $filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
        if ( $filtered ) {
            kses_remove_filters();
        }
        try {
            $result = $write();
        } finally {
            if ( $filtered ) {
                kses_init_filters();
            }
        }
        return is_int( $result ) && $result > 0;
    }
}
