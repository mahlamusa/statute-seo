<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that there is exactly one H1 tag in the post content.
 *
 * The post title is typically rendered as an H1 by the theme outside the
 * content area. An H1 inside the content would make a second H1, which is
 * problematic for SEO.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class SingleH1 extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'single_h1';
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
        return 6;
    }

    /**
     * Evaluate whether the content contains zero or one H1 tag.
     *
     * Zero H1 in content is a pass (theme renders the title H1 outside content).
     * One H1 in content is a fail (duplicate H1 on the page).
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $count = (int) preg_match_all( '/<h1[^>]*>/i', $ctx->content_html );

        if ( 0 === $count ) {
            return $this->pass( __( 'No H1 in content — post title is the page H1.', 'statute-seo' ) );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the number of H1 tags found in content */
                __( '%d H1 tag(s) found in content. The post title is already an H1 — avoid adding more.', 'statute-seo' ),
                $count
            )
        );
    }
}
