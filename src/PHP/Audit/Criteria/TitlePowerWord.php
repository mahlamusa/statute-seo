<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks whether the SEO title contains at least one power word.
 *
 * Locale-dependent: returns na for unsupported locales.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class TitlePowerWord extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'title_power_word';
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
        return 2;
    }

    /**
     * Evaluate whether the title contains power words.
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

        $words = $this->load_locale_words( 'PowerWords', $ctx->lang );
        $words = apply_filters( 'statute_seo_audit_power_words_' . $ctx->lang, $words );

        $count = 0;
        foreach ( (array) $words as $word ) {
            $count += (int) preg_match_all( '/\b' . preg_quote( (string) $word, '/' ) . '\b/iu', $ctx->seo_title );
        }

        if ( $count >= 1 ) {
            return $this->pass(
                sprintf(
                    /* translators: %d is the number of power words found */
                    __( 'Your title contains %d power word(s). Booyah!', 'statute-seo' ),
                    $count
                )
            );
        }

        return $this->fail( __( 'Your title must contain 1 power word(s).', 'statute-seo' ) );
    }
}
