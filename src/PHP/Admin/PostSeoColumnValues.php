<?php
/**
 * Values of the SEO list columns of a post.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Frontend\LinkCounter;
use StatuteSeo\Frontend\PostSeoMeta;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Works out what the SEO Title, SEO Desc, SEO Details, SEO Score and Links
 * columns show for a post.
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
     * The SEO title the post's page outputs.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The title.
     */
    public function title( WP_Post $post ): string {
        return PostSeoMeta::title( $post );
    }

    /**
     * Whether the post has no SEO title of its own.
     *
     * Missing means the SEO title meta is absent or empty. The page still
     * prints a title, such as the post type title template.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return bool True when no SEO title is set.
     */
    public function title_missing( WP_Post $post ): bool {
        return '' === (string) get_post_meta( $post->ID, '_statute_seo_title', true );
    }

    /**
     * What the SEO Title column shows for a post with no SEO title of its own.
     *
     * Missing, then the title the page prints, when it prints one.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string[] The Missing line, and the fallback line when there is a fallback.
     */
    public function missing_title_lines( WP_Post $post ): array {
        return $this->missing_lines( $this->title( $post ) );
    }

    /**
     * The meta description the post's page outputs, cut to DESC_TRUNCATE characters.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string The description, ending in an ellipsis when it was cut.
     */
    public function description( WP_Post $post ): string {
        $formatted = PostSeoMeta::description( $post );

        return mb_strlen( $formatted ) > self::DESC_TRUNCATE
            ? mb_substr( $formatted, 0, self::DESC_TRUNCATE ) . '…'
            : $formatted;
    }

    /**
     * Whether the post has no meta description of its own.
     *
     * Missing means what the Missing meta description filter matches: the
     * description meta is absent or empty. The page may still print a
     * fallback, such as the post type description template or the excerpt.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return bool True when no meta description is set.
     */
    public function description_missing( WP_Post $post ): bool {
        return '' === (string) get_post_meta( $post->ID, '_statute_seo_meta_description', true );
    }

    /**
     * What the SEO Desc column shows for a post with no meta description of its own.
     *
     * Missing, then the fallback text the page prints, when it prints one.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string[] The Missing line, and the fallback line when there is a fallback.
     */
    public function missing_description_lines( WP_Post $post ): array {
        return $this->missing_lines( $this->description( $post ) );
    }

    /**
     * The Missing line, then the fallback line when the page prints a fallback.
     *
     * @since 1.0.0
     *
     * @param string $fallback The fallback value the page prints; empty when it prints none.
     *
     * @return string[] The Missing line, and the fallback line when there is a fallback.
     */
    private function missing_lines( string $fallback ): array {
        $lines = array( __( 'Missing', 'statute-seo' ) );

        if ( '' !== $fallback ) {
            /* translators: %s: the fallback SEO title or meta description the page prints. */
            $lines[] = sprintf( __( 'Fallback: %s', 'statute-seo' ), $fallback );
        }

        return $lines;
    }

    /**
     * The SEO score the score chip shows.
     *
     * Read by the chip and the SEO Details column alike, so the two never
     * disagree.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return int|null The 0-100 score, or null when the post has no stored audit yet.
     */
    public function score( int $post_id ): ?int {
        return ( new ScoreChipRenderer() )->resolve_score( $post_id, 'post' );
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
        $score    = $this->score( $post_id );
        $keywords = get_post_meta( $post_id, '_statute_seo_focus_keywords', true );
        $keyword  = is_array( $keywords ) && isset( $keywords[0] ) && is_string( $keywords[0] ) ? $keywords[0] : '';

        return array(
            null !== $score ? (string) $score : __( 'N/A', 'statute-seo' ),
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
