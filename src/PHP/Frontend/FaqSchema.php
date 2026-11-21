<?php
/**
 * FAQPage schema for FAQ sections in post content.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a FAQPage entity to the JSON-LD graph when the post has a FAQ section.
 *
 * Runs after the rich snippet builders and adds nothing when the graph
 * already holds a FAQPage (for example the post's schema type is set to FAQ),
 * since a page should carry one FAQPage. All FAQ sections of the post are
 * merged into that one entity. On a page built with Elementor the sections
 * are read from its Text Editor widgets too ({@see ElementorTextHtml}).
 *
 * @since 1.0.0
 */
final class FaqSchema {

    /**
     * Reader for the FAQ sections.
     *
     * @since 1.0.0
     *
     * @var FaqContentReader
     */
    private FaqContentReader $reader;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param FaqContentReader $reader Reader for the FAQ sections.
     */
    public function __construct( FaqContentReader $reader ) {
        $this->reader = $reader;
    }

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ), 20 );
    }

    /**
     * Add the FAQPage entity of the current post to the graph.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return array Graph, with a FAQPage appended when the post has FAQ pairs and none is there yet.
     */
    public function add_schema_graph( array $graph ): array {
        if ( ! is_singular() ) {
            return $graph;
        }

        $post = get_queried_object();
        if ( ! $post instanceof WP_Post ) {
            return $graph;
        }

        $entity = $this->build( $post, $graph );
        if ( null !== $entity ) {
            $graph[] = $entity;
        }

        return $graph;
    }

    /**
     * Build the FAQPage entity for a post.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post  Post.
     * @param array   $graph Graph built so far.
     *
     * @return array<string, mixed>|null Entity, or null when the post has no pairs or the graph has a FAQPage.
     */
    public function build( WP_Post $post, array $graph ): ?array {
        if ( self::has_faq_page( $graph ) || ProtectedPost::is_protected( $post ) ) {
            return null;
        }

        // A page built with Elementor keeps its FAQ section in a Text Editor widget.
        $pairs = $this->reader->read( (string) $post->post_content . ElementorTextHtml::for_post( (int) $post->ID, FaqContentReader::SECTION_CLASS ) );
        if ( empty( $pairs ) ) {
            return null;
        }

        return self::entity( $post, $pairs );
    }

    /**
     * Build a FAQPage entity for a post from question and answer pairs.
     *
     * @since 1.0.0
     *
     * @param WP_Post                                             $post  Post.
     * @param array<int, array{question: string, answer: string}> $pairs Plain text pairs.
     *
     * @return array<string, mixed> FAQPage entity, identified by the post permalink and `#faq`.
     */
    public static function entity( WP_Post $post, array $pairs ): array {
        return array(
            '@type'      => 'FAQPage',
            '@id'        => get_permalink( $post ) . '#faq',
            'mainEntity' => self::questions( $pairs ),
        );
    }

    /**
     * Turn question and answer pairs into Question entities.
     *
     * The pairs are decoded plain text; SchemaOutput encodes them with
     * JSON_HEX_TAG and JSON_HEX_AMP, so they need no HTML sanitizing here
     * (which would turn a literal "<" in a question into "&lt;").
     *
     * @since 1.0.0
     *
     * @param array<int, array{question: string, answer: string}> $pairs Plain text pairs.
     *
     * @return array<int, array<string, mixed>> Question entities with their accepted answer.
     */
    public static function questions( array $pairs ): array {
        $questions = array();
        foreach ( $pairs as $pair ) {
            $questions[] = array(
                '@type'          => 'Question',
                'name'           => $pair['question'],
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text'  => $pair['answer'],
                ),
            );
        }

        return $questions;
    }

    /**
     * Whether the graph already holds a FAQPage.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return bool True when an item's `@type` is or includes FAQPage.
     */
    private static function has_faq_page( array $graph ): bool {
        return null !== self::find_faq_page( $graph );
    }

    /**
     * Find the FAQPage of a graph.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return int|string|null Key of the first item whose `@type` is or includes FAQPage, or null when there is none.
     */
    public static function find_faq_page( array $graph ) {
        foreach ( $graph as $key => $item ) {
            $type = is_array( $item ) ? ( $item['@type'] ?? '' ) : '';
            if ( 'FAQPage' === $type || ( is_array( $type ) && in_array( 'FAQPage', $type, true ) ) ) {
                return $key;
            }
        }
        return null;
    }
}
