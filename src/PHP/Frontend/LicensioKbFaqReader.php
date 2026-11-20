<?php
/**
 * Question and answer reader for the Licensio KB FAQ block.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use Licensio_KB_Article_Order;
use Licensio_KB_FAQ_Block;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the question and answer pairs the `licensio-kb/faq` blocks of a post show.
 *
 * The block stores no questions of its own: its attributes pick a category,
 * an order and a count, and it lists those knowledge base articles with the
 * title as the question and the excerpt as the answer. The reader takes the
 * attributes from the parsed blocks and runs the query the block runs, so the
 * pairs match what the page shows under any theme, without reading the
 * rendered HTML.
 *
 * @since 1.0.0
 */
class LicensioKbFaqReader {

    /**
     * The FAQ block name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BLOCK_NAME = 'licensio-kb/faq';

    /**
     * Question and answer pairs of every FAQ block in a post.
     *
     * Articles listed without an answer (the block hides excerpts, or an
     * article has none) are left out, since a question needs an answer.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post.
     *
     * @return array<int, array{question: string, answer: string}> Plain-text pairs in block order, each question once.
     */
    public function read( WP_Post $post ): array {
        if ( ! class_exists( Licensio_KB_FAQ_Block::class ) || false === strpos( (string) $post->post_content, '<!-- wp:' . self::BLOCK_NAME ) ) {
            return array();
        }

        $block = new Licensio_KB_FAQ_Block();
        $pairs = array();
        foreach ( $this->find_attributes( parse_blocks( (string) $post->post_content ) ) as $raw ) {
            $attributes = Licensio_KB_FAQ_Block::normalize( $raw );
            if ( ! $attributes['showExcerpt'] ) {
                continue;
            }

            foreach ( $block->items( $this->query_articles( $attributes ), true ) as $item ) {
                $question = SchemaOutput::plain_text( wp_strip_all_tags( $item['question'] ) );
                $answer   = trim( SchemaOutput::plain_text( wp_strip_all_tags( $item['answer'] ) ) );
                if ( '' !== $question && '' !== $answer && ! isset( $pairs[ $question ] ) ) {
                    $pairs[ $question ] = array(
                        'question' => $question,
                        'answer'   => $answer,
                    );
                }
            }
        }

        return array_values( $pairs );
    }

    /**
     * Attributes of every FAQ block, inner blocks included.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $blocks Parsed blocks.
     *
     * @return array<int, array<string, mixed>> Raw attributes of each FAQ block, in document order.
     */
    private function find_attributes( array $blocks ): array {
        $found = array();
        foreach ( $blocks as $block ) {
            if ( self::BLOCK_NAME === ( $block['blockName'] ?? null ) ) {
                $found[] = (array) ( $block['attrs'] ?? array() );
            }
            if ( ! empty( $block['innerBlocks'] ) ) {
                $found = array_merge( $found, $this->find_attributes( $block['innerBlocks'] ) );
            }
        }

        return $found;
    }

    /**
     * The articles a FAQ block lists.
     *
     * Mirrors the block's own query: a category limited block with the default
     * order follows the category's saved article order, and the query passes
     * through the block query filter, so the pairs match the rendered list.
     *
     * @since 1.0.0
     *
     * @param array<string, bool|int|string> $attributes Normalised block attributes.
     *
     * @return WP_Post[] The articles.
     */
    private function query_articles( array $attributes ): array {
        $category = (string) $attributes['category'];
        $orderby  = (string) $attributes['orderBy'];

        if ( '' !== $category && 'menu_order' === $orderby && class_exists( Licensio_KB_Article_Order::class ) ) {
            $term = get_term_by( 'slug', $category, LicensioKb::TAXONOMY_CATEGORY );
            if ( $term instanceof WP_Term && Licensio_KB_Article_Order::has_positions( (int) $term->term_id ) ) {
                $orderby = Licensio_KB_Article_Order::ORDERBY;
            }
        }

        $args = array(
            'post_type'              => LicensioKb::POST_TYPE,
            'post_status'            => 'publish',
            'posts_per_page'         => (int) $attributes['count'],
            'orderby'                => $orderby,
            'order'                  => 'asc' === $attributes['order'] ? 'ASC' : 'DESC',
            'ignore_sticky_posts'    => true,
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        );

        if ( '' !== $category ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The same category filter the block queries with.
            $args['tax_query'] = array(
                array(
                    'taxonomy' => LicensioKb::TAXONOMY_CATEGORY,
                    'field'    => 'slug',
                    'terms'    => $category,
                ),
            );
        }

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Licensio KB's own block query filter, applied so the pairs match the list the block renders.
        $args = (array) apply_filters( 'licensio_block_article_query_args', $args, Licensio_KB_FAQ_Block::block_name() );

        $posts = get_posts( $args );

        return is_array( $posts ) ? $posts : array();
    }
}
