<?php
namespace StatuteSeo\Audit\Criteria;

use WP_Post;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\CriterionResult;
use StatuteSeo\Multilingual\HreflangCode;
use StatuteSeo\Multilingual\TwoLetterLanguage;

defined( 'ABSPATH' ) || exit;

/**
 * Checks that hreflang tags, if present, use codes Google supports.
 *
 * The rules come from Google's hreflang guide:
 * https://developers.google.com/search/docs/specialty/international/localized-versions
 *
 * If no hreflang tags are emitted, this criterion passes (single-language
 * sites do not need them). Fails on codes Google rejects, and warns on a
 * three-letter language with no two-letter code, which is the right code
 * to print but which Google ignores.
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

        $warning = '';
        foreach ( $m[1] as $lang_code ) {
            $result = HreflangCode::check( $lang_code );
            if ( HreflangCode::THREE_LETTER_LANGUAGE === $result ) {
                $warning = '' === $warning ? $this->three_letter_message( esc_html( $lang_code ) ) : $warning;
                continue;
            }

            $message = $this->problem_message( $result, $lang_code );
            if ( '' !== $message ) {
                return $this->fail( $message );
            }
        }

        if ( '' !== $warning ) {
            return $this->warning( $warning );
        }

        return $this->pass( __( 'Hreflang tags are present and use valid language codes.', 'statute-seo' ) );
    }

    /**
     * Explain that Google ignores a three-letter language code.
     *
     * Some languages have no ISO 639-1 code, so their three-letter code is
     * the right one to print. Google ignores it, but other search engines
     * may use it, so this is a warning and not a failure. Only the WordPress
     * core languages are known to have a two-letter code, so the message
     * also tells the user to switch when their language has one.
     *
     * @since 1.0.0
     *
     * @param string $code Escaped hreflang code.
     *
     * @return string The warning message.
     */
    private function three_letter_message( string $code ): string {
        return sprintf(
            /* translators: %s is a hreflang code such as fil-PH */
            __( 'Hreflang code %s uses a three-letter language code. Google ignores it. If the language has a two-letter ISO 639-1 code, use that instead; if it has none, the three-letter code is expected and other search engines may use it.', 'statute-seo' ),
            $code
        );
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
     * @param string $code   Raw hreflang code.
     *
     * @return string The failure message, or an empty string when the code is valid.
     */
    private function problem_message( string $result, string $code ): string {
        switch ( $result ) {
            case HreflangCode::REPLACEABLE_LANGUAGE:
                return sprintf(
                    /* translators: 1: a hreflang code such as bel-BY, 2: a two-letter language code such as be */
                    __( 'Hreflang code %1$s uses a three-letter language code. Google supports only two-letter ISO 639-1 language codes and ignores this one. Use the two-letter code %2$s instead.', 'statute-seo' ),
                    esc_html( $code ),
                    esc_html( TwoLetterLanguage::for_code( (string) strtok( $code, '-' ) ) )
                );
            case HreflangCode::NUMERIC_REGION:
                return sprintf(
                    /* translators: %s is a hreflang code such as es-419 */
                    __( 'Hreflang code %s uses a numeric region. Google supports only two-letter ISO 3166-1 alpha-2 region codes and ignores numeric regions such as 419.', 'statute-seo' ),
                    esc_html( $code )
                );
            case HreflangCode::MALFORMED:
                return sprintf(
                    /* translators: %s is an invalid hreflang language code */
                    __( 'Invalid hreflang language code: %s', 'statute-seo' ),
                    esc_html( $code )
                );
        }

        return '';
    }
}
