<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks the percentage of sentences that use passive voice constructions.
 *
 * Locale-dependent: returns na for unsupported locales.
 * pass: ≤10% | warning: 10–25% | fail: >25%
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class PassiveVoice extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'passive_voice';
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
     * Evaluate the percentage of passive-voice sentences.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( ! $this->is_supported_lang( $ctx->lang ) ) {
            return $this->na_locale( $ctx->locale );
        }

        $patterns  = $this->load_locale_words( 'PassiveVoicePatterns', $ctx->lang );
        $patterns  = apply_filters( 'statute_seo/audit/passive_voice_patterns/' . $ctx->lang, $patterns );
        $sentences = preg_split( '/(?<=[.!?])\s+/u', trim( $ctx->content_text ), -1, PREG_SPLIT_NO_EMPTY );
        $sentences = is_array( $sentences ) ? $sentences : array();
        $total     = count( $sentences );

        if ( 0 === $total || empty( $patterns ) ) {
            return $this->info( __( 'Not enough content to analyse passive voice.', 'statute-seo' ) );
        }

        $passive_count = 0;
        foreach ( $sentences as $sentence ) {
            foreach ( (array) $patterns as $pattern ) {
                if ( preg_match( '/' . $pattern . '/iu', $sentence ) ) {
                    ++$passive_count;
                    break;
                }
            }
        }

        $pct = ( $passive_count / $total ) * 100;

        if ( $pct <= 10 ) {
            return $this->pass(
                sprintf(
                    /* translators: %s is the percentage of passive-voice sentences */
                    __( '%.0f%% of sentences use passive voice — well done.', 'statute-seo' ),
                    $pct
                )
            );
        }

        if ( $pct <= 25 ) {
            return $this->warning(
                sprintf(
                    /* translators: %s is the percentage of passive-voice sentences */
                    __( '%.0f%% of sentences use passive voice. Keep it under 10%%.', 'statute-seo' ),
                    $pct
                )
            );
        }

        return $this->fail(
            sprintf(
                /* translators: %s is the percentage of passive-voice sentences */
                __( '%.0f%% of sentences use passive voice — too many. Aim for under 10%%.', 'statute-seo' ),
                $pct
            )
        );
    }
}
