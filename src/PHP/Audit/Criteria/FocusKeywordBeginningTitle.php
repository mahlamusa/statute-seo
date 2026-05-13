<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the focus keyword appears in the first 20 characters of the title.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordBeginningTitle extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_beginning_title';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'title_readability';
    }

    /**
     * Default weight.
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function get_default_weight(): int {
        return 6;
    }

    /**
     * Evaluate whether the focus keyword appears near the beginning of the title.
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

        $first_20 = mb_strtolower( mb_substr( $ctx->seo_title, 0, 20 ) );
        if ( str_contains( $first_20, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword near the beginning of SEO title.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use the Focus Keyword near the beginning of SEO title.', 'statute-seo' ) );
    }
}
