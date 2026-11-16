<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

defined( 'ABSPATH' ) || exit;

/**
 * Checks whether the focus keyword appears in the post slug (URL).
 *
 * @since 1.0.0
 */
final class FocusKeywordInUrl extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'focus_keyword_in_url';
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
        return 7;
    }

    /**
     * Evaluate whether the focus keyword appears in the post slug.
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

        if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
            return $this->pass( __( 'Focus Keyword check skipped for the front page.', 'statute-seo' ) );
        }

        // Normalize both sides: lowercase, collapse non-alphanumerics to spaces.
        // This lets focus keywords with spaces (e.g., "ultimate seo guide") match
        // slugs with hyphens (e.g., "ultimate-seo-guide"), matching the behavior
        // users expect from RankMath, Yoast, and SureRank.
        $slug_normalized  = $this->normalize_for_match( $ctx->slug );
        $focus_normalized = $this->normalize_for_match( $ctx->focus );

        if ( '' !== $focus_normalized && str_contains( $slug_normalized, $focus_normalized ) ) {
            return $this->pass( __( 'Focus Keyword used in the URL.', 'statute-seo' ) );
        }

        return $this->fail( __( 'Use Focus Keyword in the URL.', 'statute-seo' ) );
    }

    /**
     * Collapse a string to a lowercase, space-delimited form so URL slugs
     * (hyphens) and focus keywords (spaces) compare as equal.
     *
     * @since 1.0.0
     *
     * @param string $value Raw value (slug or focus keyword).
     *
     * @return string Normalized value.
     */
    private function normalize_for_match( string $value ): string {
        $lower    = mb_strtolower( $value );
        $replaced = preg_replace( '/[^a-z0-9]+/u', ' ', $lower );
        return trim( is_string( $replaced ) ? $replaced : '' );
    }
}
