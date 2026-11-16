<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether the focus keyword appears in the first 10% of content.
 *
 * Uses the first 10% of plain-text content (with a minimum 300 char fallback).
 *
 * @since 1.0.0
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

        $length    = max( 300, (int) round( mb_strlen( $ctx->content_text ) * 0.1 ) );
        $beginning = mb_strtolower( mb_substr( $ctx->content_text, 0, $length ) );
        if ( str_contains( $beginning, $ctx->focus_lower ) ) {
            return $this->pass( __( 'Focus Keyword appears at the beginning of your content.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use Focus Keyword at the beginning of your content.', 'statute-seo' ) );
    }
}
