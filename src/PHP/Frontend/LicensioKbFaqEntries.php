<?php
/**
 * Questions and answers of the Licensio KB FAQ blocks in an article.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use Licensio_KB_FAQ_Block;
use StatuteSeo\Integrations\LicensioKb\LicensioKbIntegration;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the questions and answers the `licensio-kb/faq` blocks of a post list.
 *
 * The blocks are found with `parse_blocks()`, including blocks nested in a
 * group or columns, and each block's questions come from Licensio KB's public
 * `Licensio_KB_FAQ_Block::entries()`, which the block renders its own markup
 * from, so the list matches the visible block in content and order.
 *
 * The values come back as plain text for structured data: tags stripped and
 * entities decoded. An entry is left out when its question or answer is empty
 * (an untitled article, or a block with excerpts off) or when its article has
 * a password, since the block then shows a protected-post notice instead of
 * an answer. An article listed by two blocks counts once. A post that has a
 * password itself has no entries, since its blocks are not shown.
 *
 * Without the extension API (the constant and `entries()`), nothing is read.
 *
 * @since 1.0.0
 */
final class LicensioKbFaqEntries {

    /**
     * The FAQ block name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BLOCK_NAME = 'licensio-kb/faq';

    /**
     * The FAQ questions and answers of a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<int, array{question: string, answer: string}> Plain text pairs in display order.
     */
    public function for_post( WP_Post $post ): array {
        if ( ! self::has_api() || '' !== (string) $post->post_password ) {
            return array();
        }

        $content = (string) $post->post_content;
        if ( ! has_block( self::BLOCK_NAME, $content ) ) {
            return array();
        }

        $pairs = array();
        foreach ( self::find_blocks( parse_blocks( $content ) ) as $attributes ) {
            foreach ( Licensio_KB_FAQ_Block::entries( $attributes ) as $entry ) {
                $post_id = (int) ( $entry['post_id'] ?? 0 );
                if ( isset( $pairs[ $post_id ] ) || self::has_password( $post_id ) ) {
                    continue;
                }

                $question = self::plain_text( $entry['question'] ?? '' );
                $answer   = self::plain_text( $entry['answer'] ?? '' );
                if ( '' === $question || '' === $answer ) {
                    continue;
                }

                $pairs[ $post_id ] = array(
                    'question' => $question,
                    'answer'   => $answer,
                );
            }
        }

        return array_values( $pairs );
    }

    /**
     * Whether Licensio KB ships the FAQ entries of its extension API.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private static function has_api(): bool {
        return defined( LicensioKbIntegration::API_CONSTANT )
            && method_exists( 'Licensio_KB_FAQ_Block', 'entries' );
    }

    /**
     * The attributes of every FAQ block in a block tree, in document order.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $blocks Blocks from `parse_blocks()`.
     *
     * @return array<int, array<string, mixed>> The attributes of each FAQ block.
     */
    private static function find_blocks( array $blocks ): array {
        $found = array();

        foreach ( $blocks as $block ) {
            if ( ! is_array( $block ) ) {
                continue;
            }

            if ( self::BLOCK_NAME === ( $block['blockName'] ?? null ) ) {
                $found[] = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
            }

            if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
                $found = array_merge( $found, self::find_blocks( $block['innerBlocks'] ) );
            }
        }

        return $found;
    }

    /**
     * Whether a listed article has a password.
     *
     * Reads the stored password, not the visitor's cookie, so the schema is
     * the same for every visitor.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article ID.
     *
     * @return bool
     */
    private static function has_password( int $post_id ): bool {
        $post = get_post( $post_id );

        return $post instanceof WP_Post && '' !== (string) $post->post_password;
    }

    /**
     * Turn a title or excerpt into plain text.
     *
     * SchemaOutput encodes the graph with JSON_HEX_TAG and JSON_HEX_AMP, so
     * the text needs no HTML escaping here.
     *
     * @since 1.0.0
     *
     * @param mixed $value Title or excerpt, possibly with tags and entities.
     *
     * @return string Plain text, trimmed.
     */
    private static function plain_text( $value ): string {
        $text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );

        // Decoding &nbsp; gives U+00A0, which trim() leaves in place.
        return trim( str_replace( "\u{00A0}", ' ', $text ) );
    }
}
