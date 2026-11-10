<?php
/**
 * Editable block document contract.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Post content as indexed top-level blocks that optimize edits can change.
 *
 * Indexes always refer to the original block list sent to Statute Cloud.
 * Callers apply edits in descending index order so earlier indexes stay valid
 * after inserts.
 *
 * @since 1.0.0
 */
interface BlockDocument {

    /**
     * Contract type of the block at an index.
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     *
     * @return string|null paragraph, heading, image, list or other; null when no such block exists.
     */
    public function type_at( int $index ): ?string;

    /**
     * Current HTML of a block.
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     *
     * @return string Block HTML, or an empty string when no such block exists.
     */
    public function html_at( int $index ): string;

    /**
     * Replace the text of a paragraph, heading or list block.
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $text  New plain text (newline-separated items for lists).
     *
     * @return bool True when the block changed.
     */
    public function replace_text( int $index, string $text ): bool;

    /**
     * Change the level of a heading block.
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     * @param int $level New heading level (2-6).
     *
     * @return bool True when the block changed.
     */
    public function set_heading_level( int $index, int $level ): bool;

    /**
     * Set the alt text of an image block.
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $alt   Alt text.
     *
     * @return bool True when the block changed.
     */
    public function set_alt( int $index, string $alt ): bool;

    /**
     * Link the first occurrence of a phrase in a block.
     *
     * @since 1.0.0
     *
     * @param int    $index  Original block index.
     * @param string $phrase Phrase to link.
     * @param string $url    Link target (built locally, never from the AI).
     *
     * @return bool True when a link was added.
     */
    public function add_link( int $index, string $phrase, string $url ): bool;

    /**
     * Insert new blocks after a block, in the given order.
     *
     * @since 1.0.0
     *
     * @param int                              $index  Original block index.
     * @param array<int, array<string, mixed>> $blocks Validated new blocks: {type: paragraph, text} or {type: heading, level, text}.
     *
     * @return void
     */
    public function insert_after( int $index, array $blocks ): void;

    /**
     * Serialize the document back to post content.
     *
     * @since 1.0.0
     *
     * @return string Post content.
     */
    public function to_content(): string;
}
