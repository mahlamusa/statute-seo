<?php
/**
 * Post content edit entry point.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

use StatuteSeo\Optimize\EditApplier;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress-facing entry point for applying optimize edits to post content.
 *
 * Opens Gutenberg content with `parse_blocks()` and classic content with
 * `wpautop()` — the same way {@see ContentBlocks} read it when the request was
 * built — so edit indexes line up.
 *
 * @since 1.0.0
 */
final class ContentEditor {

    /**
     * Apply edits to post content.
     *
     * @since 1.0.0
     *
     * @param string                       $content       Raw post content.
     * @param array<int, mixed>            $edits         Edit operations.
     * @param callable(int): (string|null) $link_resolver Maps an add_link post_id to a local URL.
     *
     * @return array{content: string, applied: int, skipped: int} New content and counts.
     */
    public function apply( string $content, array $edits, callable $link_resolver ): array {
        $document = ( new ContentBlocks() )->is_block_content( $content )
            ? new GutenbergDocument( parse_blocks( $content ) )
            : new ClassicDocument( wpautop( $content ) );

        $result = ( new EditApplier() )->apply( $document, $edits, $link_resolver );

        return array(
            'content' => $result['applied'] > 0 ? $document->to_content() : $content,
            'applied' => $result['applied'],
            'skipped' => $result['skipped'],
        );
    }
}
