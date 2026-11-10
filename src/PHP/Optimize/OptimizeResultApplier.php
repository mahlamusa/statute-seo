<?php
/**
 * Optimize webhook result applier.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Optimize\Blocks\ContentEditor;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Utils\Sanitizer;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Applies one post's optimize result from Statute Cloud.
 *
 * Order: snapshot (revision + SEO fields) → block edits → SEO fields → re-audit,
 * so the stored score reflects every change and Revert can undo all of them.
 *
 * @since 1.0.0
 */
class OptimizeResultApplier {

    /**
     * Apply an optimize result to a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post              $post         Post that was optimized.
     * @param array<string, mixed> $result       Webhook `result` object.
     * @param string               $content_hash Hash of the content the request was built from.
     *
     * @return array{edits_applied: int, edits_skipped: int, seo_title: string} Summary.
     */
    public function apply( WP_Post $post, array $result, string $content_hash ): array {
        $post_id = (int) $post->ID;

        ( new OptimizationSnapshot() )->capture( $post_id );

        $edits = $this->apply_edits( $post, $result, $content_hash );
        $title = $this->write_seo_fields( $post_id, $result );

        update_post_meta( $post_id, '_statute_seo_last_optimization', current_time( 'mysql' ) );
        ( new RunAuditJob() )->handle( $post_id );

        return array(
            'edits_applied' => $edits['applied'],
            'edits_skipped' => $edits['skipped'],
            'seo_title'     => $title,
        );
    }

    /**
     * Apply the block edits and save the new content.
     *
     * Edits are skipped as a whole when the post changed since the request was
     * built, because their indexes no longer match its blocks.
     *
     * @since 1.0.0
     *
     * @param WP_Post              $post         Post.
     * @param array<string, mixed> $result       Webhook result.
     * @param string               $content_hash Hash of the content the request was built from.
     *
     * @return array{applied: int, skipped: int} Counts.
     */
    private function apply_edits( WP_Post $post, array $result, string $content_hash ): array {
        $edits = isset( $result['edits'] ) && is_array( $result['edits'] ) ? $result['edits'] : array();
        if ( empty( $edits ) ) {
            return array(
                'applied' => 0,
                'skipped' => 0,
            );
        }

        $content = (string) $post->post_content;
        if ( ContentBlocks::hash( $content ) !== $content_hash ) {
            Logger::log(
                'optimize',
                'skipped',
                array(
                    'post_id' => (int) $post->ID,
                    'message' => 'Content changed since the optimize request; edits skipped.',
                )
            );
            return array(
                'applied' => 0,
                'skipped' => count( $edits ),
            );
        }

        $edited = ( new ContentEditor() )->apply( $content, $edits, new InternalLinkResolver( (int) $post->ID ) );
        if ( $edited['applied'] > 0 && $edited['content'] !== $content ) {
            ( new PostContentWriter() )->write( (int) $post->ID, $edited['content'] );
        }

        return array(
            'applied' => $edited['applied'],
            'skipped' => $edited['skipped'],
        );
    }

    /**
     * Write the returned SEO fields through the plugin sanitizers.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $result  Webhook result.
     *
     * @return string The SEO title written, or an empty string.
     */
    private function write_seo_fields( int $post_id, array $result ): string {
        $title = isset( $result['seo_title'] ) && is_string( $result['seo_title'] ) ? Sanitizer::title( $result['seo_title'] ) : '';
        if ( '' !== $title ) {
            update_post_meta( $post_id, '_statute_seo_title', $title );
        }

        $description = isset( $result['meta_description'] ) && is_string( $result['meta_description'] ) ? Sanitizer::meta_description( $result['meta_description'] ) : '';
        if ( '' !== $description ) {
            update_post_meta( $post_id, '_statute_seo_meta_description', $description );
        }

        $keywords = isset( $result['focus_keywords'] ) && is_array( $result['focus_keywords'] ) ? array_values( array_filter( Sanitizer::focus_keywords( $result['focus_keywords'] ) ) ) : array();
        if ( ! empty( $keywords ) ) {
            update_post_meta( $post_id, '_statute_seo_focus_keywords', $keywords );
        }

        return $title;
    }
}
