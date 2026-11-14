<?php
/**
 * Text of a post that can take an internal link.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

use StatuteSeo\Optimize\Blocks\ContentBlocks;
use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the text of the blocks an internal link may be added to.
 *
 * Only paragraphs and lists take a link ({@see InternalLinkInserter}), so
 * link suggestions are asked for this text alone, and a suggestion whose
 * anchor is not in it (for example one taken from a heading) is never shown.
 * The context shown with a suggestion is the sentence of the post that holds
 * the anchor, never text written by the AI.
 *
 * @since 1.0.0
 */
final class LinkableText {

    /**
     * Block types a link may be added to.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TYPES = array( 'paragraph', 'list' );

    /**
     * Longest context sentence shown.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_QUOTE = 300;

    /**
     * The text of each block that can take a link.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return string[] Text of each paragraph and list, in order.
     */
    public function texts( string $content ): array {
        $texts = array();
        foreach ( ( new ContentBlocks() )->describe( $content ) as $block ) {
            $text = trim( (string) ( $block['text'] ?? '' ) );
            if ( '' !== $text && in_array( $block['type'] ?? '', self::TYPES, true ) ) {
                $texts[] = $text;
            }
        }
        return $texts;
    }

    /**
     * The sentence of the post that holds an anchor.
     *
     * @since 1.0.0
     *
     * @param string[] $texts  Texts from {@see texts()}.
     * @param string   $anchor Anchor text.
     *
     * @return string|null The first sentence or list line holding the anchor (any casing), or null when no block that can take a link holds it.
     */
    public function quote( array $texts, string $anchor ): ?string {
        if ( '' === trim( $anchor ) ) {
            return null;
        }
        foreach ( $texts as $text ) {
            if ( false === mb_stripos( $text, $anchor ) ) {
                continue;
            }
            $parts = preg_split( '/(?<=[.!?])\s+|\n+/u', $text );
            foreach ( false === $parts ? array() : $parts as $sentence ) {
                if ( false !== mb_stripos( $sentence, $anchor ) ) {
                    return $this->around( trim( $sentence ), $anchor );
                }
            }
            // The anchor runs across two sentences.
            return $this->around( $text, $anchor );
        }
        return null;
    }

    /**
     * Text cut to the longest quote shown, keeping the anchor in it.
     *
     * @since 1.0.0
     *
     * @param string $text   Sentence or block text holding the anchor.
     * @param string $anchor Anchor text.
     *
     * @return string The text, or the part of it around the anchor with an ellipsis where it was cut.
     */
    private function around( string $text, string $anchor ): string {
        if ( mb_strlen( $text ) <= self::MAX_QUOTE ) {
            return $text;
        }
        $at    = (int) mb_stripos( $text, $anchor );
        $start = max( 0, min( $at - intdiv( self::MAX_QUOTE - mb_strlen( $anchor ), 2 ), mb_strlen( $text ) - self::MAX_QUOTE ) );
        $quote = Sanitizer::truncate( mb_substr( $text, $start ), self::MAX_QUOTE );

        return ( $start > 0 ? '…' : '' ) . $quote;
    }
}
