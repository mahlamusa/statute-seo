<?php
/**
 * Values of the SEO list columns of a post.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Frontend\LinkCounter;
use StatuteSeo\Utils\TitleTemplate;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Works out what the SEO Title, SEO Desc, SEO Details and Links columns show
 * for a post.
 *
 * Shared by the Posts list table columns and the Licensio Knowledge Base
 * Articles app, so both lists show the same values. Every value is plain
 * text; the caller escapes it for where it prints.
 *
 * @since 1.0.0
 */
class PostSeoColumnValues {

    /**
     * Characters of the description shown before it is cut.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DESC_TRUNCATE = 60;

    /**
     * The SEO title: the custom title or the global template, with variables resolved.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The title.
     */
    public function title( WP_Post $post ): string {
        $title = get_post_meta( $post->ID, '_statute_seo_title', true );

        if ( is_string( $title ) && '' !== $title ) {
            return TitleTemplate::resolve_title_template( $title, $post );
        }

        return TitleTemplate::resolve_title( $post );
    }

    /**
     * The meta description: the custom one or the global template, resolved and cut to DESC_TRUNCATE characters.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The description, ending in an ellipsis when it was cut.
     */
    public function description( WP_Post $post ): string {
        $desc      = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
        $formatted = is_string( $desc ) && '' !== $desc
            ? TitleTemplate::resolve_description_template( $desc, $post )
            : TitleTemplate::resolve_description( $post );

        return mb_strlen( $formatted ) > self::DESC_TRUNCATE
            ? mb_substr( $formatted, 0, self::DESC_TRUNCATE ) . '…'
            : $formatted;
    }

    /**
     * The SEO Details lines: the score, the first focus keyword and the schema type.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string[] The three lines, in that order.
     */
    public function details( int $post_id ): array {
        $score    = get_post_meta( $post_id, '_statute_seo_score', true );
        $keywords = get_post_meta( $post_id, '_statute_seo_focus_keywords', true );
        $keyword  = is_array( $keywords ) && isset( $keywords[0] ) && is_string( $keywords[0] ) ? $keywords[0] : '';

        return array(
            ( '' !== $score && is_numeric( $score ) ) ? (string) (int) $score : __( 'N/A', 'statute-seo' ),
            __( 'Keyword:', 'statute-seo' ) . ' ' . ( '' !== $keyword ? $keyword : __( 'Not Set', 'statute-seo' ) ),
            __( 'Schema:', 'statute-seo' ) . ' ' . SchemaTypeLabel::for_post( $post_id ),
        );
    }

    /**
     * The Links count: the internal and external links recorded when the post was saved.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string|null The counts, or null when none are recorded.
     */
    public function links( int $post_id ): ?string {
        $internal = get_post_meta( $post_id, LinkCounter::META_INTERNAL_LINKS, true );
        $external = get_post_meta( $post_id, LinkCounter::META_EXTERNAL_LINKS, true );

        if ( ! is_numeric( $internal ) && ! is_numeric( $external ) ) {
            return null;
        }

        /* translators: 1: number of internal links, 2: number of external links. */
        return sprintf( __( '%1$d internal, %2$d external', 'statute-seo' ), (int) $internal, (int) $external );
    }
}
