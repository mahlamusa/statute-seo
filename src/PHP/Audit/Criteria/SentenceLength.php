<?php
namespace StatuteSeo\Audit\Criteria;

use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use WP_Post;

/**
 * Checks the percentage of sentences with more than 20 words.
 *
 * Pass: <=25% of sentences over 20 words; warning: 25-35%; fail: >35%.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class SentenceLength extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'sentence_length';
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
     * Evaluate sentence length distribution.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $sentences = preg_split( '/(?<=[.!?])\s+/u', trim( $ctx->content_text ), -1, PREG_SPLIT_NO_EMPTY );
        $sentences = is_array( $sentences ) ? $sentences : array();

        if ( count( $sentences ) < 3 ) {
            return $this->pass( __( 'Too few sentences to assess length distribution.', 'statute-seo' ) );
        }

        $long_count = 0;
        foreach ( $sentences as $sentence ) {
            if ( str_word_count( $sentence ) > 20 ) {
                ++$long_count;
            }
        }

        $percent = ( $long_count / count( $sentences ) ) * 100;

        if ( $percent <= 25.0 ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the percentage of sentences longer than 20 words */
                    __( '%d%% of sentences exceed 20 words. Good.', 'statute-seo' ),
                    (int) round( $percent )
                )
            );
        }

        if ( $percent <= 35.0 ) {
            return $this->warning(
                sprintf(
                    /* translators: %d is the percentage of sentences longer than 20 words */
                    __( '%d%% of sentences exceed 20 words. Aim for 25%% or less.', 'statute-seo' ),
                    (int) round( $percent )
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %d is the percentage of sentences longer than 20 words */
                __( '%d%% of sentences exceed 20 words. Many sentences are too long.', 'statute-seo' ),
                (int) round( $percent )
            )
        );
    }
}
