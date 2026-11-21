<?php
/**
 * FAQPage schema for Licensio KB articles with a FAQ block.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the questions of a knowledge base article's FAQ blocks to the JSON-LD graph.
 *
 * Runs after {@see FaqSchema} and the Rich Snippet builders, so the page keeps
 * one FAQPage: when the graph already holds one (a Statute SEO FAQ section in
 * the article, or the FAQ schema type chosen for it) the knowledge base
 * questions are appended to its `mainEntity`; otherwise a FAQPage with the
 * same shape and `@id` as FaqSchema's is added. Either way every question the
 * page shows is marked up, and a question the existing FAQPage already
 * holds is not repeated.
 *
 * Gated like the article schema ({@see LicensioKb::is_schema_article()}):
 * module on, Licensio KB active and the module's schema setting on. The
 * questions come from {@see LicensioKbFaqEntries}, which needs KB's extension
 * API.
 *
 * @since 1.0.0
 */
final class LicensioKbFaqSchema {

    /**
     * Graph filter priority, after FaqSchema (20) and the Rich Snippet builders (10).
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PRIORITY = 30;

    /**
     * Reader for the FAQ block questions.
     *
     * @since 1.0.0
     *
     * @var LicensioKbFaqEntries
     */
    private LicensioKbFaqEntries $entries;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param LicensioKbFaqEntries $entries Reader for the FAQ block questions.
     */
    public function __construct( LicensioKbFaqEntries $entries ) {
        $this->entries = $entries;
    }

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ), self::PRIORITY );
    }

    /**
     * Add the FAQ block questions of the current article to the graph.
     *
     * @since 1.0.0
     *
     * @param array $graph Schema graph items.
     *
     * @return array Graph, with the questions merged into its FAQPage or in a new one; unchanged on any other page.
     */
    public function add_schema_graph( array $graph ): array {
        if ( ! is_singular() ) {
            return $graph;
        }

        $post = get_queried_object();
        if ( ! $post instanceof WP_Post || ! LicensioKb::is_schema_article( $post->ID ) ) {
            return $graph;
        }

        $pairs = $this->entries->for_post( $post );
        if ( empty( $pairs ) ) {
            return $graph;
        }

        $key = FaqSchema::find_faq_page( $graph );
        if ( null === $key ) {
            $graph[] = FaqSchema::entity( $post, $pairs );
            return $graph;
        }

        // A single Question may sit in mainEntity without a list around it.
        $existing = $graph[ $key ]['mainEntity'] ?? array();
        if ( ! is_array( $existing ) || isset( $existing['@type'] ) ) {
            $existing = empty( $existing ) ? array() : array( $existing );
        }

        $pairs = self::without( $pairs, array_column( $existing, 'name' ) );
        if ( ! empty( $pairs ) ) {
            $graph[ $key ]['mainEntity'] = array_merge( $existing, FaqSchema::questions( $pairs ) );
        }

        return $graph;
    }

    /**
     * Drop the pairs whose question the existing FAQPage already holds.
     *
     * A question in both the Statute SEO FAQ section and a KB FAQ block is
     * marked up once, with the section's answer.
     *
     * @since 1.0.0
     *
     * @param array<int, array{question: string, answer: string}> $pairs Plain text pairs.
     * @param array<int, mixed>                                   $names Questions already in the FAQPage.
     *
     * @return array<int, array{question: string, answer: string}> The pairs with a question not in the FAQPage, in order.
     */
    private static function without( array $pairs, array $names ): array {
        $names = array_filter( $names, 'is_string' );

        return array_values(
            array_filter(
                $pairs,
                static function ( array $pair ) use ( $names ): bool {
                    return ! in_array( $pair['question'], $names, true );
                }
            )
        );
    }
}
