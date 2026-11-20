<?php
/**
 * FAQPage schema for Licensio KB articles.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a FAQPage entity to the JSON-LD graph of a knowledge base article with a FAQ block.
 *
 * Runs after the Rich Snippet builders and before {@see FaqSchema}, and adds
 * nothing when the graph already holds a FAQPage, so a page carries one.
 *
 * @since 1.0.0
 */
final class LicensioKbFaqSchema {

    /**
     * Reader for the FAQ block pairs.
     *
     * @since 1.0.0
     *
     * @var LicensioKbFaqReader
     */
    private LicensioKbFaqReader $reader;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param LicensioKbFaqReader $reader Reader for the FAQ block pairs.
     */
    public function __construct( LicensioKbFaqReader $reader ) {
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
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ), 15 );
    }

    /**
     * Add the FAQPage entity of the current knowledge base article to the graph.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return array Graph, with a FAQPage appended when the article's FAQ blocks list answered questions.
     */
    public function add_schema_graph( array $graph ): array {
        if ( ! is_singular( LicensioKb::POST_TYPE ) || FaqSchema::has_faq_page( $graph ) ) {
            return $graph;
        }

        $post = get_queried_object();
        if ( ! $post instanceof WP_Post || LicensioKb::POST_TYPE !== $post->post_type || ! LicensioKb::is_schema_enabled() ) {
            return $graph;
        }

        $pairs = $this->reader->read( $post );
        if ( empty( $pairs ) ) {
            return $graph;
        }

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

        $graph[] = array(
            '@type'      => 'FAQPage',
            '@id'        => get_permalink( $post ) . '#faq',
            'mainEntity' => $questions,
        );

        return $graph;
    }
}
