<?php
/**
 * Optimize edit applier.
 *
 * @package StatuteSeo\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize;

use StatuteSeo\Optimize\Blocks\BlockDocument;
use StatuteSeo\Optimize\Blocks\HtmlEditor;

defined( 'ABSPATH' ) || exit;

/**
 * Applies Statute Cloud's edit operations to a block document.
 *
 * Edits run in descending index order against the original block list, so an
 * insert never shifts a block a later edit points at. Edits on the same index
 * change the block first (replace_text, then set_alt, then add_link, whatever
 * order they arrived in), then insert after it in the order received. Any edit
 * that is malformed or points at a missing or wrong-type block is skipped.
 * Link targets come from the resolver only, never from the edit.
 *
 * @since 1.0.0
 */
final class EditApplier {

    /**
     * Block types each in-place operation may target.
     *
     * @since 1.0.0
     *
     * @var array<string, string[]>
     */
    private const TARGET_TYPES = array(
        'replace_text' => array( 'paragraph', 'heading', 'list' ),
        'set_alt'      => array( 'image' ),
        'add_link'     => array( 'paragraph', 'list' ),
    );

    /**
     * Heading levels an inserted heading may use.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private const INSERT_HEADING_LEVELS = array( 2, 3, 4 );

    /**
     * Heading levels replace_text may move a heading to.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    private const RELEVEL_HEADING_LEVELS = array( 2, 3, 4, 5, 6 );

    /**
     * Order of in-place operations on one block: text first, then alt, then links,
     * so a link is never lost to a later text replacement.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private const IN_PLACE_ORDER = array(
        'replace_text' => 0,
        'set_alt'      => 1,
        'add_link'     => 2,
    );

    /**
     * Apply edits to a document.
     *
     * @since 1.0.0
     *
     * @param BlockDocument                $document      Document to edit.
     * @param array<int, mixed>            $edits         Edit operations from the webhook result.
     * @param callable(int): (string|null) $link_resolver Maps an add_link post_id to a local URL, or null to refuse it.
     *
     * @return array{applied: int, skipped: int} Counts.
     */
    public function apply( BlockDocument $document, array $edits, callable $link_resolver ): array {
        $applied = 0;
        $skipped = 0;

        foreach ( $this->group_by_index( $edits, $skipped ) as $index => $group ) {
            $inserts = array();
            foreach ( $this->in_place_order( $group ) as $edit ) {
                if ( 'insert_after' === $edit['op'] ) {
                    $block = $this->insert_block( $document, $index, $edit );
                    if ( null === $block ) {
                        ++$skipped;
                    } else {
                        $inserts[] = $block;
                    }
                    continue;
                }

                if ( $this->apply_in_place( $document, $index, $edit, $link_resolver ) ) {
                    ++$applied;
                } else {
                    ++$skipped;
                }
            }

            if ( ! empty( $inserts ) ) {
                $document->insert_after( $index, $inserts );
                $applied += count( $inserts );
            }
        }

        return array(
            'applied' => $applied,
            'skipped' => $skipped,
        );
    }

    /**
     * Sort one block's edits: replace_text, set_alt, add_link, then everything else, keeping received order otherwise.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $group Edits on one block.
     *
     * @return array<int, array<string, mixed>> Sorted edits.
     */
    private function in_place_order( array $group ): array {
        $rank = static function ( array $edit ): int {
            return self::IN_PLACE_ORDER[ $edit['op'] ] ?? count( self::IN_PLACE_ORDER );
        };
        usort(
            $group,
            static function ( array $a, array $b ) use ( $rank ): int {
                return $rank( $a ) <=> $rank( $b );
            }
        );
        return $group;
    }

    /**
     * Group well-formed edits by index, highest index first, keeping received order within an index.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $edits   Raw edits.
     * @param int               $skipped Incremented for every malformed edit.
     *
     * @return array<int, array<int, array<string, mixed>>> Edits keyed by index, descending.
     */
    private function group_by_index( array $edits, int &$skipped ): array {
        $groups = array();
        foreach ( $edits as $edit ) {
            if ( ! is_array( $edit ) || ! isset( $edit['op'], $edit['index'] ) || ! is_string( $edit['op'] ) || ! is_numeric( $edit['index'] ) ) {
                ++$skipped;
                continue;
            }
            $groups[ (int) $edit['index'] ][] = $edit;
        }
        krsort( $groups, SORT_NUMERIC );
        return $groups;
    }

    /**
     * Apply one in-place edit.
     *
     * @since 1.0.0
     *
     * @param BlockDocument                $document      Document.
     * @param int                          $index         Block index.
     * @param array<string, mixed>         $edit          Edit.
     * @param callable(int): (string|null) $link_resolver Link resolver.
     *
     * @return bool True when applied.
     */
    private function apply_in_place( BlockDocument $document, int $index, array $edit, callable $link_resolver ): bool {
        $op = $edit['op'];
        if ( ! isset( self::TARGET_TYPES[ $op ] ) || ! in_array( $document->type_at( $index ), self::TARGET_TYPES[ $op ], true ) ) {
            return false;
        }

        switch ( $op ) {
            case 'replace_text':
                return $this->replace_text( $document, $index, $edit );

            case 'set_alt':
                $alt = self::string_field( $edit, 'alt' );
                return '' !== $alt && $document->set_alt( $index, $alt );

            default:
                $phrase = self::string_field( $edit, 'phrase' );
                $url    = isset( $edit['post_id'] ) && is_numeric( $edit['post_id'] ) ? $link_resolver( (int) $edit['post_id'] ) : null;
                return '' !== $phrase && is_string( $url ) && '' !== $url && $document->add_link( $index, $phrase, $url );
        }
    }

    /**
     * Apply a replace_text edit: new text, and for headings an optional new level.
     *
     * A heading edit may carry only a level (to fix single_h1 or
     * heading_hierarchy); an invalid level skips the whole edit. New text is
     * refused for a block that holds a link, an image, inline formatting or a
     * line break, so they are never lost (a level change still applies).
     *
     * @since 1.0.0
     *
     * @param BlockDocument        $document Document.
     * @param int                  $index    Block index.
     * @param array<string, mixed> $edit     Edit.
     *
     * @return bool True when applied.
     */
    private function replace_text( BlockDocument $document, int $index, array $edit ): bool {
        $text  = self::string_field( $edit, 'text' );
        $level = null;
        if ( isset( $edit['level'] ) ) {
            $level = is_numeric( $edit['level'] ) ? (int) $edit['level'] : 0;
            if ( 'heading' !== $document->type_at( $index ) || ! in_array( $level, self::RELEVEL_HEADING_LEVELS, true ) ) {
                return false;
            }
        }
        if ( '' === $text && null === $level ) {
            return false;
        }

        // Never let new text drop the block's existing links, images, formatting or line breaks.
        if ( '' !== $text && ! HtmlEditor::is_rewritable( (string) $document->type_at( $index ), $document->html_at( $index ) ) ) {
            if ( null === $level ) {
                return false;
            }
            $text = '';
        }

        $changed = '' !== $text && $document->replace_text( $index, $text );
        if ( null !== $level ) {
            $changed = $document->set_heading_level( $index, $level ) || $changed;
        }
        return $changed;
    }

    /**
     * Validate an insert_after edit and return the block to insert.
     *
     * @since 1.0.0
     *
     * @param BlockDocument        $document Document.
     * @param int                  $index    Anchor block index.
     * @param array<string, mixed> $edit     Edit.
     *
     * @return array<string, mixed>|null Normalized block, or null when invalid.
     */
    private function insert_block( BlockDocument $document, int $index, array $edit ): ?array {
        $block = $edit['block'] ?? null;
        if ( null === $document->type_at( $index ) || ! is_array( $block ) ) {
            return null;
        }

        $text = self::string_field( $block, 'text' );
        if ( '' === $text ) {
            return null;
        }

        $type = $block['type'] ?? '';
        if ( 'paragraph' === $type ) {
            return array(
                'type' => 'paragraph',
                'text' => $text,
            );
        }

        $level = isset( $block['level'] ) && is_numeric( $block['level'] ) ? (int) $block['level'] : 0;
        if ( 'heading' === $type && in_array( $level, self::INSERT_HEADING_LEVELS, true ) ) {
            return array(
                'type'  => 'heading',
                'level' => $level,
                'text'  => $text,
            );
        }
        return null;
    }

    /**
     * Trimmed plain-text field of an edit, tags removed.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $data Edit or block.
     * @param string               $key  Field name.
     *
     * @return string Field value, or an empty string.
     */
    private static function string_field( array $data, string $key ): string {
        if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) ) {
            return '';
        }
        return trim( wp_strip_all_tags( $data[ $key ] ) );
    }
}
