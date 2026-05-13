<?php
namespace StatuteSeo\Audit\Criteria;

use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use WP_Post;

/**
 * Checks that content has a subheading roughly every 300 words.
 *
 * Pass: no run of 300+ words without a subheading.
 * Warning: one run of 300-500 words without a subheading.
 * Fail: any run of 500+ words, or multiple runs of 300+.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class SubheadingDistribution extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'subheading_distribution';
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
        return 3;
    }

    /**
     * Evaluate subheading distribution.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( $ctx->word_count < 300 ) {
            return $this->pass( __( 'Content is short enough that subheadings are not required.', 'statute-seo' ) );
        }

        // Split content on h2..h6 subheading boundaries; count words between them.
        $parts = preg_split( '/<h[2-6][^>]*>.*?<\/h[2-6]>/is', $ctx->content_html );
        if ( ! is_array( $parts ) || count( $parts ) <= 1 ) {
            // No subheadings at all.
            return $this->fail(
                sprintf(
                    /* translators: %d is the total word count */
                    __( 'Content has %d words but no subheadings. Break it up with H2 or H3 tags.', 'statute-seo' ),
                    $ctx->word_count
                )
            );
        }

        $runs_300 = 0;
        $any_500  = false;
        foreach ( $parts as $segment ) {
            $segment_words = str_word_count( wp_strip_all_tags( $segment ) );
            if ( $segment_words >= 500 ) {
                $any_500 = true;
            } elseif ( $segment_words >= 300 ) {
                ++$runs_300;
            }
        }

        if ( $any_500 || $runs_300 > 1 ) {
            return $this->fail( __( 'Some sections exceed 500 words without a subheading. Add subheadings.', 'statute-seo' ) );
        }

        if ( 1 === $runs_300 ) {
            return $this->warning( __( 'One section is between 300 and 500 words without a subheading.', 'statute-seo' ) );
        }

        return $this->pass( __( 'Subheadings are well distributed throughout the content.', 'statute-seo' ) );
    }
}
