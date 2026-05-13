<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that no more than 2 consecutive sentences begin with the same word.
 *
 * Pass: no group of 3+ | warning: exactly one group of 3 | fail: any group of 4+ or multiple groups of 3.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class SentenceStartVariety extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'sentence_start_variety';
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
        return 2;
    }

    /**
     * Evaluate sentence start word variety.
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
            return $this->pass( __( 'Too few sentences to assess start variety.', 'statute-seo' ) );
        }

        $first_words = array();
        foreach ( $sentences as $sentence ) {
            $words = preg_split( '/\s+/u', trim( $sentence ), 2 );
            if ( is_array( $words ) && isset( $words[0] ) ) {
                $first_words[] = mb_strtolower( $words[0] );
            }
        }

        $groups_of_3       = 0;
        $has_group_of_4    = false;
        $run               = 1;
        $first_words_count = count( $first_words );

        for ( $i = 1; $i < $first_words_count; $i++ ) {
            if ( $first_words[ $i ] === $first_words[ $i - 1 ] ) {
                ++$run;
                if ( $run >= 4 ) {
                    $has_group_of_4 = true;
                }
            } else {
                if ( $run >= 3 ) {
                    ++$groups_of_3;
                }
                $run = 1;
            }
        }
        if ( $run >= 3 ) {
            ++$groups_of_3;
        }

        if ( $has_group_of_4 || $groups_of_3 > 1 ) {
            return $this->fail( __( 'Multiple sentences begin with the same word in a row. Vary your sentence openings.', 'statute-seo' ) );
        }

        if ( 1 === $groups_of_3 ) {
            return $this->warning( __( 'Three consecutive sentences start with the same word. Vary your sentence openings.', 'statute-seo' ) );
        }

        return $this->pass( __( 'Good variety in sentence starting words.', 'statute-seo' ) );
    }
}
