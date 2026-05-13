<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether paragraphs are short (average ≤50 words).
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class ShortParagraphs extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'short_paragraphs';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'content_readability';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 4;
    }

    /**
     * Evaluate whether paragraphs average ≤50 words.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        // Match each <p>...</p> block independently so we count one paragraph
        // per <p> tag regardless of what sits between them (Gutenberg comment
        // markers like <!-- wp:paragraph --> would otherwise prevent the
        // original split-on-</p><p> regex from finding paragraph boundaries).
        $paragraphs = array();
        if ( preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $ctx->content_html, $matches ) ) {
            foreach ( $matches[1] as $inner ) {
                $text = trim( wp_strip_all_tags( $inner ) );
                if ( '' !== $text ) {
                    $paragraphs[] = $text;
                }
            }
        }

        if ( empty( $paragraphs ) ) {
            return $this->warning( __( 'Content should use short paragraphs.', 'statute-seo' ) );
        }

        $total   = array_sum( array_map( 'str_word_count', $paragraphs ) );
        $avg_len = $total / count( $paragraphs );

        if ( $avg_len <= 50 && $avg_len > 0 ) {
            return $this->pass( __( 'You are using short paragraphs.', 'statute-seo' ) );
        }

        return $this->warning( __( 'Content should use short paragraphs.', 'statute-seo' ) );
    }
}
