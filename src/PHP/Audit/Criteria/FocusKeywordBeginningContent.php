<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the focus keyword appears in the first 10% of content.
 *
 * Uses the first 50 characters of plain-text content as a proxy, matching
 * the original AuditService behaviour.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class FocusKeywordBeginningContent extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_beginning_content';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'basic_seo';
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
     * Evaluate whether the focus keyword appears in the first 50 characters of content.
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
            return $this->info( __( 'Set a Focus Keyword for this content.', 'statute-seo' ) );
        }

        $first_50 = mb_strtolower( mb_substr( $ctx->content_text, 0, 50 ) );
        if ( str_contains( $first_50, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword appears at the beginning of your content.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use Focus Keyword at the beginning of your content.', 'statute-seo' ) );
    }
}
