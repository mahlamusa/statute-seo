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
 * Opens Gutenberg content with `parse_blocks()` and classic content as stored —
 * the same way {@see ContentBlocks} read it when the request was built — so
 * edit indexes line up.
 *
 * @since 1.0.0
 */
final class ContentEditor {

    /**
     * Apply edits to post content.
     *
     * Block content that `serialize_blocks()` would not write back byte for
     * byte is left alone (every edit counted as skipped), so an optimize can
     * never rewrite parts of a post it did not mean to touch.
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
        if ( ( new ContentBlocks() )->is_block_content( $content ) ) {
            $parsed = parse_blocks( $content );
            if ( serialize_blocks( $parsed ) !== $content ) {
                return array(
                    'content' => $content,
                    'applied' => 0,
                    'skipped' => count( $edits ),
                );
            }
            $document = new GutenbergDocument( $parsed );
        } else {
            $document = new ClassicDocument( $content );
        }

        $result = ( new EditApplier() )->apply( $document, $edits, $link_resolver );

        return array(
            'content' => $result['applied'] > 0 ? $document->to_content() : $content,
            'applied' => $result['applied'],
            'skipped' => $result['skipped'],
        );
    }
}
