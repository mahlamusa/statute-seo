<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Multilingual\HreflangCode;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that hreflang tags, if present, use codes Google supports.
 *
 * The rules come from Google's hreflang guide:
 * https://developers.google.com/search/docs/specialty/international/localized-versions
 *
 * If no hreflang tags are emitted, this criterion passes (single-language
 * sites do not need them). Only fails on explicitly invalid codes.
 *
 * @since 1.0.0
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
            $message = $this->problem_message( HreflangCode::check( $lang_code ), esc_html( $lang_code ) );
            if ( '' !== $message ) {
                return $this->fail( $message );
            }
        }

        return $this->pass( __( 'Hreflang tags are present and use valid language codes.', 'statute-seo' ) );
    }

    /**
     * Explain why Google rejects a hreflang code.
     *
     * The reasons follow Google's hreflang guide, which supports only
     * two-letter ISO 639-1 languages and ISO 3166-1 alpha-2 regions.
     *
     * @since 1.0.0
     *
     * @param string $result HreflangCode::check() result.
     * @param string $code   Escaped hreflang code.
     *
     * @return string The failure message, or an empty string when the code is valid.
     */
    private function problem_message( string $result, string $code ): string {
        switch ( $result ) {
            case HreflangCode::THREE_LETTER_LANGUAGE:
                return sprintf(
                    /* translators: %s is a hreflang code such as fil-PH */
                    __( 'Hreflang code %s uses a three-letter language code. Google supports only two-letter ISO 639-1 language codes and ignores this one.', 'statute-seo' ),
                    $code
                );
            case HreflangCode::NUMERIC_REGION:
                return sprintf(
                    /* translators: %s is a hreflang code such as es-419 */
                    __( 'Hreflang code %s uses a numeric region. Google supports only two-letter ISO 3166-1 alpha-2 region codes and ignores numeric regions such as 419.', 'statute-seo' ),
                    $code
                );
            case HreflangCode::MALFORMED:
                return sprintf(
                    /* translators: %s is an invalid hreflang language code */
                    __( 'Invalid hreflang language code: %s', 'statute-seo' ),
                    $code
                );
        }

        return '';
    }
}
