<?php
/**
 * QTranslate-XT provider.
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges Statute SEO with QTranslate-XT.
 *
 * Unlike Polylang / WPML, qTX stores all translations in a single post
 * using language-tagged content blocks. There is no "translated post ID"
 * to look up — instead we convert the post's permalink to each enabled
 * language via `qtranxf_convertURL()`.
 *
 * Terms are language-agnostic in qTX (one term, translated label), so
 * term hreflang generally points at the same URL with different language
 * parameters — covered by the same convertURL path.
 *
 * @since 1.0.0
 */
class QTranslateXtProvider extends AbstractProvider {

    /**
     * Active when QTranslate-XT defines `QTX_VERSION` or its helpers exist.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return defined( 'QTX_VERSION' )
            || function_exists( 'qtranxf_getLanguage' )
            || function_exists( 'qtranxf_convertURL' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'qtranslate-xt';
    }

    /**
     * Current request language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_current_language(): string {
        if ( function_exists( 'qtranxf_getLanguage' ) ) {
            $code = (string) qtranxf_getLanguage();
            if ( '' !== $code ) {
                return $this->normalize_locale( $this->locale_for_code( $code ) );
            }
        }
        return parent::get_current_language();
    }

    /**
     * Site default language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_default_language(): string {
        global $q_config;
        if ( is_array( $q_config ) && ! empty( $q_config['default_language'] ) ) {
            return $this->normalize_locale( $this->locale_for_code( (string) $q_config['default_language'] ) );
        }
        return parent::get_default_language();
    }

    /**
     * Translations for a post keyed by BCP-47 locale.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_translations( int $post_id ): array {
        if ( $post_id <= 0 || ! $this->is_active() || ! function_exists( 'qtranxf_convertURL' ) ) {
            return array();
        }

        $permalink = get_permalink( $post_id );
        if ( ! is_string( $permalink ) || '' === $permalink ) {
            return array();
        }

        return $this->build_url_map( $permalink, $post_id );
    }

    /**
     * Translations for a term keyed by BCP-47 locale.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array {
        if ( $term_id <= 0 || '' === $taxonomy || ! $this->is_active() || ! function_exists( 'qtranxf_convertURL' ) ) {
            return array();
        }

        $link = get_term_link( $term_id, $taxonomy );
        if ( ! is_string( $link ) || '' === $link ) {
            return array();
        }

        return $this->build_url_map( $link, $term_id );
    }

    /**
     * Convert a single URL to every enabled qTX language.
     *
     * The qTX plugin keeps every language in the same object, so each entry
     * carries the same object ID.
     *
     * @since 1.0.0
     *
     * @param string $url       Source URL (in current language).
     * @param int    $object_id Post or term ID the URL belongs to.
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function build_url_map( string $url, int $object_id ): array {
        $codes = $this->get_enabled_languages();
        if ( empty( $codes ) ) {
            return array();
        }

        global $q_config;
        $default = is_array( $q_config ) && isset( $q_config['default_language'] ) ? (string) $q_config['default_language'] : '';
        $result  = array();
        foreach ( $codes as $code ) {
            $converted = qtranxf_convertURL( $url, $code );
            if ( ! is_string( $converted ) || '' === $converted ) {
                continue;
            }
            $locale = $this->normalize_locale( $this->locale_for_code( $code ) );
            if ( '' === $locale ) {
                continue;
            }
            $result = $this->add_translation( $result, $locale, $object_id, $converted, $code === $default );
        }

        return $result;
    }

    /**
     * Enabled qTX language codes (e.g. `en`, `fr`, `de`).
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_enabled_languages(): array {
        global $q_config;
        if ( is_array( $q_config ) && ! empty( $q_config['enabled_languages'] ) && is_array( $q_config['enabled_languages'] ) ) {
            return array_values( array_map( 'strval', $q_config['enabled_languages'] ) );
        }
        if ( function_exists( 'qtranxf_getAvailableLanguages' ) ) {
            $codes = qtranxf_getAvailableLanguages();
            if ( is_array( $codes ) ) {
                return array_values( array_map( 'strval', $codes ) );
            }
        }
        return array();
    }

    /**
     * Resolve a qTX language code to a WordPress locale string.
     *
     * Reads from `$q_config['locale']` map; falls back to the raw code.
     *
     * @since 1.0.0
     *
     * @param string $code qTX language code.
     *
     * @return string
     */
    private function locale_for_code( string $code ): string {
        global $q_config;
        if ( is_array( $q_config ) && ! empty( $q_config['locale'][ $code ] ) ) {
            return (string) $q_config['locale'][ $code ];
        }
        return $code;
    }
}
