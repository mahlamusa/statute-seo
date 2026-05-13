<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;

/**
 * Checks that hreflang tags, if present, use valid BCP 47 language codes.
 *
 * If no hreflang tags are emitted, this criterion passes (single-language
 * sites do not need them). Only fails on explicitly invalid codes.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class HreflangValidOrAbsent extends AbstractCriterion {

    /**
     * Criterion identifier.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_id(): string {
        return 'hreflang_valid_or_absent';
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
     * Evaluate hreflang tag validity.
     *
     * @since 1.0.0
     *
     * @param WP_Post      $post Post to evaluate.
     * @param AuditContext $ctx  Audit context.
     *
     * @return CriterionResult
     */
    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        $permalink = get_permalink( $post->ID );
        if ( ! $permalink ) {
            return $this->info( __( 'Could not determine post URL.', 'statute-seo' ) );
        }

        $url    = add_query_arg( 'statute_seo_audit', '1', $permalink );
        $result = $ctx->get( $url );

        if ( -1 === $result['code'] ) {
            /* translators: %s is the URL */
            return $this->info( sprintf( __( 'Could not reach %s to check', 'statute-seo' ), $permalink ) );
        }

        $body = $result['body'];

        if ( ! preg_match_all( '/<link[^>]+hreflang=["\']([^"\']+)["\'][^>]*>/i', $body, $m ) ) {
            return $this->pass( __( 'No hreflang tags found — none needed for single-language sites.', 'statute-seo' ) );
        }

        foreach ( $m[1] as $lang_code ) {
            if ( ! preg_match( '/^[a-z]{2,3}(-[A-Z][a-z]{3})?(-[A-Z]{2}|[0-9]{3})?$/', $lang_code ) && 'x-default' !== $lang_code ) {
                return $this->fail(
                    sprintf(
                        /* translators: %s is an invalid hreflang language code */
                        __( 'Invalid hreflang language code: %s', 'statute-seo' ),
                        esc_html( $lang_code )
                    )
                );
            }
        }

        return $this->pass( __( 'Hreflang tags are present and use valid language codes.', 'statute-seo' ) );
    }
}
