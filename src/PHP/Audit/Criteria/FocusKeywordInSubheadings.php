<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the focus keyword appears in any H2–H4 subheading.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordInSubheadings extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_in_subheadings';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'additional';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 5;
    }

    /**
     * Evaluate whether the focus keyword appears in H2–H4 subheadings.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( '' === $ctx->focus ) {
            return $this->info( __( 'Set a Focus Keyword.', 'statute-seo' ) );
        }

        $subheadings = '';
        if ( preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', $ctx->content_html, $matches ) ) {
            $subheadings = mb_strtolower( wp_strip_all_tags( implode( ' ', $matches[1] ) ) );
        }

        if ( str_contains( $subheadings, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword in subheading(s) like H2, H3, H4.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use Focus Keyword in subheading(s) like H2, H3, H4.', 'statute-seo' ) );
    }
}
