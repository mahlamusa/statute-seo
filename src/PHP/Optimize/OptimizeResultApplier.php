<?php
/**
 * Optimize webhook result applier.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Jobs\JobDispatcher;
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
 * Order: snapshot (revision, content, SEO fields, featured image) → block edits
 * → SEO fields → featured image (when the user asked for it and the content
 * edits were not skipped because the post changed) → record the
 * result for Revert → queue the re-audit, so the stored score reflects every
 * change once it runs and Revert can undo all of them. If the new content
 * cannot be saved, nothing else is changed.
 *
 * @since 1.0.0 Slashes saved values so backslashes survive.
 */
class OptimizeResultApplier {

    /**
     * Apply an optimize result to a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post              $post   Post that was optimized.
     * @param array<string, mixed> $result Webhook `result` object.
     * @param array<string, mixed> $job    Pending job (content_hash, site_post_ids).
     *
     * @return array{success: bool, edits_applied: int, edits_skipped: int, content_changed: bool, seo_title: string} Summary;
     *         success is false when the new content could not be saved (nothing else is changed then);
     *         content_changed is true when every edit was skipped because the post changed since the request.
     */
    public function apply( WP_Post $post, array $result, array $job ): array {
        $post_id  = (int) $post->ID;
        $snapshot = new OptimizationSnapshot();

        $snapshot->capture( $post_id );

        $edits = $this->apply_edits( $post, $result, $job );
        if ( null === $edits ) {
            return array(
                'success'         => false,
                'edits_applied'   => 0,
                'edits_skipped'   => isset( $result['edits'] ) && is_array( $result['edits'] ) ? count( $result['edits'] ) : 0,
                'content_changed' => false,
                'seo_title'       => '',
            );
        }

        $title = $this->write_seo_fields( $post_id, $result );
        // Kept content means the editor page is stale; it would undo a featured image set now on its next save.
        if ( ! empty( $job['set_featured_image'] ) && ! $edits['content_changed'] ) {
            $fresh = get_post( $post_id );
            if ( $fresh instanceof WP_Post ) {
                ( new FeaturedImageFallback() )->apply( $fresh );
            }
        }
        $snapshot->record_result( $post_id, (string) get_post_field( 'post_content', $post_id, 'raw' ) );

        update_post_meta( $post_id, '_statute_seo_last_optimization', current_time( 'mysql' ) );
        // Queued, not run here: the audit makes slow loopback and image requests while Connect waits on this webhook.
        JobDispatcher::async( new RunAuditJob( $post_id ) );

        return array(
            'success'         => true,
            'edits_applied'   => $edits['applied'],
            'edits_skipped'   => $edits['skipped'],
            'content_changed' => $edits['content_changed'],
            'seo_title'       => $title,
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
     * @param WP_Post              $post   Post.
     * @param array<string, mixed> $result Webhook result.
     * @param array<string, mixed> $job    Pending job (content_hash, site_post_ids).
     *
     * @return array{applied: int, skipped: int, content_changed: bool}|null Counts and whether the post changed
     *         since the request, or null when saving the new content failed.
     */
    private function apply_edits( WP_Post $post, array $result, array $job ): ?array {
        $edits = isset( $result['edits'] ) && is_array( $result['edits'] ) ? $result['edits'] : array();
        if ( empty( $edits ) ) {
            return array(
                'applied'         => 0,
                'skipped'         => 0,
                'content_changed' => false,
            );
        }

        $content = (string) $post->post_content;
        if ( ContentBlocks::hash( $content ) !== (string) ( $job['content_hash'] ?? '' ) ) {
            Logger::log(
                'optimize',
                'skipped',
                array(
                    'post_id' => (int) $post->ID,
                    'message' => 'Content changed since the optimize request; edits skipped.',
                )
            );
            return array(
                'applied'         => 0,
                'skipped'         => count( $edits ),
                'content_changed' => true,
            );
        }

        $edited = ( new ContentEditor() )->apply( $content, $edits, new InternalLinkResolver( (int) $post->ID, (array) ( $job['site_post_ids'] ?? array() ) ) );
        if ( $edited['applied'] > 0 && $edited['content'] !== $content
            && ! ( new PostContentWriter() )->write( (int) $post->ID, $edited['content'] )
        ) {
            Logger::log(
                'optimize',
                'error',
                array(
                    'post_id' => (int) $post->ID,
                    'message' => 'Saving the optimized content failed.',
                )
            );
            return null;
        }

        return array(
            'applied'         => $edited['applied'],
            'skipped'         => $edited['skipped'],
            'content_changed' => false,
        );
    }

    /**
     * Write the returned SEO fields through the plugin sanitizers.
     *
     * @since 1.0.0 Slashes saved values so backslashes survive.
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $result  Webhook result.
     *
     * @return string The SEO title written, or an empty string.
     */
    private function write_seo_fields( int $post_id, array $result ): string {
        $title = isset( $result['seo_title'] ) && is_string( $result['seo_title'] ) ? Sanitizer::title( $result['seo_title'] ) : '';
        if ( '' !== $title ) {
            update_post_meta( $post_id, '_statute_seo_title', wp_slash( $title ) );
        }

        $description = isset( $result['meta_description'] ) && is_string( $result['meta_description'] ) ? Sanitizer::meta_description( $result['meta_description'] ) : '';
        if ( '' !== $description ) {
            update_post_meta( $post_id, '_statute_seo_meta_description', wp_slash( $description ) );
        }

        $keywords = isset( $result['focus_keywords'] ) && is_array( $result['focus_keywords'] ) ? array_values( array_filter( Sanitizer::focus_keywords( $result['focus_keywords'] ) ) ) : array();
        if ( ! empty( $keywords ) ) {
            update_post_meta( $post_id, '_statute_seo_focus_keywords', wp_slash( $keywords ) );
        }

        return $title;
    }
}
