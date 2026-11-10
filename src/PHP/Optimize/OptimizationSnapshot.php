<?php
/**
 * Pre-optimize snapshot store.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Captures a post's content and SEO fields before an AI optimize and restores them on revert.
 *
 * Content is kept as a post revision. When WordPress makes no new revision
 * (content unchanged since the newest one) the newest revision is used; when
 * the post type keeps no revisions at all, the content itself is stored.
 *
 * @since 1.0.0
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
     * Save a revision and snapshot the SEO fields.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post about to be optimized.
     *
     * @return void
     */
    public function capture( int $post_id ): void {
        $snapshot = array( 'revision_id' => $this->revision_id( $post_id ) );
        if ( 0 === $snapshot['revision_id'] ) {
            $snapshot['content'] = (string) get_post_field( 'post_content', $post_id, 'raw' );
        }
        foreach ( self::META_KEYS as $field => $key ) {
            $snapshot[ $field ] = get_post_meta( $post_id, $key, true );
        }

        set_transient( self::TRANSIENT_PREFIX . $post_id, $snapshot, WEEK_IN_SECONDS );
    }

    /**
     * Restore the snapshot taken before the last optimize.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post to revert.
     *
     * @return bool False when no snapshot exists.
     */
    public function restore( int $post_id ): bool {
        $snapshot = get_transient( self::TRANSIENT_PREFIX . $post_id );
        if ( ! is_array( $snapshot ) ) {
            return false;
        }

        $writer      = new PostContentWriter();
        $revision_id = (int) ( $snapshot['revision_id'] ?? 0 );
        if ( $revision_id > 0 ) {
            $writer->restore_revision( $revision_id );
        } elseif ( isset( $snapshot['content'] ) ) {
            $writer->write( $post_id, (string) $snapshot['content'] );
        }

        $this->restore_meta( $post_id, self::META_KEYS['title'], Sanitizer::title( (string) ( $snapshot['title'] ?? '' ) ) );
        $this->restore_meta( $post_id, self::META_KEYS['meta_description'], Sanitizer::meta_description( (string) ( $snapshot['meta_description'] ?? '' ) ) );
        $this->restore_meta( $post_id, self::META_KEYS['focus_keywords'], Sanitizer::focus_keywords( $snapshot['focus_keywords'] ?? array() ) );

        delete_transient( self::TRANSIENT_PREFIX . $post_id );
        return true;
    }

    /**
     * Save a revision of the current content and return its ID.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int Revision ID, or 0 when the post keeps no revisions.
     */
    private function revision_id( int $post_id ): int {
        $revision_id = wp_save_post_revision( $post_id );
        if ( is_int( $revision_id ) && $revision_id > 0 ) {
            return $revision_id;
        }

        $latest = wp_get_post_revisions(
            $post_id,
            array(
                'posts_per_page' => 1,
                'fields'         => 'ids',
            )
        );
        $first  = reset( $latest );
        return false === $first ? 0 : (int) $first;
    }

    /**
     * Write a restored meta value, deleting it when empty.
     *
     * @since 1.0.0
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
        update_post_meta( $post_id, $key, $value );
    }
}
