<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that heading levels in the content are not skipped.
 *
 * A skip occurs when a heading level increases by more than 1 (e.g., H2 → H4).
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class HeadingHierarchy extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'heading_hierarchy';
    }

    /**
     * Section this criterion belongs to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_section(): string {
        return 'technical';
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
     * Evaluate whether heading levels follow a logical hierarchy.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! preg_match_all( '/<h([2-6])[^>]*>/i', $ctx->content_html, $matches ) ) {
            return $this->pass( __( 'No heading structure issues found.', 'statute-seo' ) );
        }

        $levels = array_map( 'intval', $matches[1] );
        $skips  = 0;
        $prev   = null;

        foreach ( $levels as $level ) {
            if ( null !== $prev && $level > $prev + 1 ) {
                ++$skips;
            }
            $prev = $level;
        }

        if ( 0 === $skips ) {
            return $this->pass( __( 'Heading hierarchy is correct — no levels are skipped.', 'statute-seo' ) );
        }

        if ( 1 === $skips ) {
            return $this->warning( __( 'One heading level is skipped in the content hierarchy.', 'statute-seo' ) );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the number of skipped heading levels */
                __( '%d heading levels are skipped in the content hierarchy.', 'statute-seo' ),
                $skips
            )
        );
    }
}
