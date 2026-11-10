<?php
/**
 * Post content block access.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress-facing entry point for reading post content as indexed blocks.
 *
 * Picks the Gutenberg reader (via `parse_blocks()`) for block content and the
 * classic reader (via `wpautop()`) otherwise, so the indexes sent to Statute
 * Cloud match the ones the edits are later applied against.
 *
 * @since 1.0.0
 */
final class ContentBlocks {

    /**
     * Whether content is block-editor content.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return bool True for Gutenberg content.
     */
    public function is_block_content( string $content ): bool {
        return has_blocks( $content );
    }

    /**
     * Describe the top-level blocks of post content.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return array<int, array<string, mixed>> Block descriptors (contract shape).
     */
    public function describe( string $content ): array {
        if ( '' === trim( $content ) ) {
            return array();
        }

        if ( $this->is_block_content( $content ) ) {
            return ( new GutenbergBlockReader() )->read( parse_blocks( $content ) )['blocks'];
        }

        return ( new ClassicBlockReader() )->read( wpautop( $content ) );
    }

    /**
     * Fingerprint of post content, stored with an optimize job so a stale result can be detected.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return string Hash.
     */
    public static function hash( string $content ): string {
        return md5( $content );
    }
}
