<?php
/**
 * Internal link suggestion inserter.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Optimize\Blocks\ContentEditor;
use StatuteSeo\Optimize\InternalLinkResolver;
use StatuteSeo\Optimize\OptimizationSnapshot;
use StatuteSeo\Optimize\PostContentWriter;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Adds one approved internal link suggestion to a post.
 *
 * Runs only when the user inserts a suggestion. The link goes on the first
 * paragraph or list block that holds the anchor text as plain text, through
 * the optimizer's block-aware `add_link` edit, so it never lands inside an
 * existing link, code or markup. Blocks that hold a shortcode are skipped so
 * the link never lands inside one. The URL is the target's local permalink and
 * the target must still be a published post or page of this site. The post's
 * previous content is kept as a revision and as the AI snapshot, so the AI
 * tab's Revert can undo the link.
 *
 * @since 1.0.0
 */
final class InternalLinkInserter {

    /**
     * Block types a link may be added to.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const LINKABLE_TYPES = array( 'paragraph', 'list' );

    /**
     * Shortcode-shaped text, such as `[gallery ids="1,2"]` or `[/caption]`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SHORTCODE = '/\[\/?[a-zA-Z][\w-]*(?:\s[^\]]*)?\]/';

    /**
     * Insert the stored suggestion that points at a target post.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post to add the link to.
     * @param int $target_post_id Target of the approved suggestion.
     *
     * @return array{url: string, anchor_text: string}|WP_Error The inserted link, or why nothing was changed.
     */
    public function insert( int $post_id, int $target_post_id ) {
        $suggestion = $this->find( $post_id, $target_post_id );
        if ( null === $suggestion ) {
            return new WP_Error( 'suggestion_not_found', __( 'This suggestion is no longer available. Ask for new suggestions.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $url = LinkTarget::url( $post_id, $target_post_id );
        if ( null === $url ) {
            InternalLinksHandler::forget( $post_id, $target_post_id );
            return new WP_Error( 'target_unavailable', __( 'The suggested post is no longer published, so the link was not added.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        $content = (string) get_post_field( 'post_content', $post_id, 'raw' );
        $anchor  = (string) $suggestion['anchor_text'];
        $edited  = $this->link( $post_id, $content, $anchor, $target_post_id );
        if ( null === $edited ) {
            return new WP_Error( 'anchor_not_found', __( 'The suggested anchor text is no longer in the post as plain text, so the link was not added.', 'statute-seo' ), array( 'status' => 409 ) );
        }

        $snapshot = new OptimizationSnapshot();
        $snapshot->capture( $post_id );
        if ( ! ( new PostContentWriter() )->write( $post_id, $edited ) ) {
            return new WP_Error( 'save_failed', __( 'The post could not be saved, so the link was not added.', 'statute-seo' ), array( 'status' => 500 ) );
        }
        $snapshot->record_result( $post_id, (string) get_post_field( 'post_content', $post_id, 'raw' ) );

        InternalLinksHandler::forget( $post_id, $target_post_id );
        ( new RunAuditJob() )->handle( $post_id );

        return array(
            'url'         => $url,
            'anchor_text' => $anchor,
        );
    }

    /**
     * Stored suggestion for a target post.
     *
     * @since 1.0.0
     *
     * @param int $post_id        Post ID.
     * @param int $target_post_id Target post ID.
     *
     * @return array<string, mixed>|null Suggestion, or null when none points at the target.
     */
    private function find( int $post_id, int $target_post_id ): ?array {
        $latest = InternalLinksHandler::latest( $post_id );
        foreach ( null === $latest ? array() : $latest['suggestions'] as $suggestion ) {
            if ( is_array( $suggestion ) && (int) ( $suggestion['target_post_id'] ?? 0 ) === $target_post_id && ! empty( $suggestion['anchor_text'] ) ) {
                return $suggestion;
            }
        }
        return null;
    }

    /**
     * Content with the anchor linked in the first block that can take it.
     *
     * @since 1.0.0
     *
     * @param int    $post_id        Post ID.
     * @param string $content        Raw post content.
     * @param string $anchor         Anchor text.
     * @param int    $target_post_id Target post ID.
     *
     * @return string|null New content, or null when no block could take the link.
     */
    private function link( int $post_id, string $content, string $anchor, int $target_post_id ): ?string {
        $editor   = new ContentEditor();
        $resolver = new InternalLinkResolver( $post_id, array( $target_post_id ) );

        foreach ( ( new ContentBlocks() )->describe( $content ) as $block ) {
            $text = (string) ( $block['text'] ?? '' );
            if ( ! in_array( $block['type'] ?? '', self::LINKABLE_TYPES, true ) || false === mb_stripos( $text, $anchor ) ) {
                continue;
            }
            // The link edit only knows HTML, so it could land inside a shortcode; skip blocks that hold one.
            if ( preg_match( self::SHORTCODE, $text ) ) {
                continue;
            }

            $edit   = array(
                'op'      => 'add_link',
                'index'   => (int) $block['index'],
                'phrase'  => $anchor,
                'post_id' => $target_post_id,
            );
            $result = $editor->apply( $content, array( $edit ), $resolver );
            if ( $result['applied'] > 0 && $result['content'] !== $content ) {
                return $result['content'];
            }
        }
        return null;
    }
}
