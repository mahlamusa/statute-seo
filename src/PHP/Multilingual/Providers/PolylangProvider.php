<?php
/**
 * Polylang provider.
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges Statute SEO with Polylang.
 *
 * Polylang stores one post per translation and exposes translation maps via
 * the `pll_*` helper functions. This provider only reads — never writes.
 *
 * @since 1.0.0
 */
class PolylangProvider extends AbstractProvider {

    /**
     * Polylang exposes `pll_get_post_translations` once the plugin boots.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_languages_list' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'polylang';
    }

    /**
     * Current request language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_current_language(): string {
        if ( function_exists( 'pll_current_language' ) ) {
            $locale = (string) pll_current_language( 'locale' );
            if ( '' !== $locale ) {
                return $this->normalize_locale( $locale );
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
        if ( function_exists( 'pll_default_language' ) ) {
            $locale = (string) pll_default_language( 'locale' );
            if ( '' !== $locale ) {
                return $this->normalize_locale( $locale );
            }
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
        if ( $post_id <= 0 || ! function_exists( 'pll_get_post_translations' ) ) {
            return array();
        }

        $map = pll_get_post_translations( $post_id );
        if ( ! is_array( $map ) || empty( $map ) ) {
            return array();
        }

        return $this->translations_by_code( $map, 'get_permalink' );
    }

    /**
     * Translations for a term keyed by BCP-47 locale.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug (unused — Polylang resolves it).
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array {
        unset( $taxonomy );
        if ( $term_id <= 0 || ! function_exists( 'pll_get_term_translations' ) ) {
            return array();
        }

        $map = pll_get_term_translations( $term_id );
        if ( ! is_array( $map ) || empty( $map ) ) {
            return array();
        }

        return $this->translations_by_code( $map, 'get_term_link' );
    }

    /**
     * Turn a Polylang translation map into a map keyed by hreflang code.
     *
     * Languages are added in Polylang's language order and the default
     * language is flagged, so two languages that share an hreflang code
     * resolve the same way on every page.
     *
     * @since 1.0.0
     *
     * @param array<string, int> $map     Polylang map of language slug to object ID.
     * @param callable           $url_for Returns the URL for an object ID: `get_permalink` or `get_term_link`.
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function translations_by_code( array $map, callable $url_for ): array {
        $order   = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list() : array();
        $map     = array_replace( array_intersect_key( array_flip( $order ), $map ), $map );
        $default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';

        $result = array();
        foreach ( $map as $slug => $translated_id ) {
            $translated_id = (int) $translated_id;
            if ( $translated_id <= 0 ) {
                continue;
            }
            $code = $this->locale_for_slug( (string) $slug );
            $url  = $url_for( $translated_id );
            if ( '' === $code || ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $code, $translated_id, $url, (string) $slug === $default );
        }

        return $result;
    }

    /**
     * Resolve a Polylang language slug (e.g. `en`, `fr`) to a BCP-47 locale.
     *
     * Falls back to the raw slug normalised to lowercase when Polylang's
     * locale lookup is unavailable.
     *
     * @since 1.0.0
     *
     * @param string $slug Polylang language slug.
     *
     * @return string Normalised locale or empty string on miss.
     */
    private function locale_for_slug( string $slug ): string {
        if ( '' === $slug ) {
            return '';
        }

        static $cache = array();
        if ( isset( $cache[ $slug ] ) ) {
            return $cache[ $slug ];
        }

        $locale = '';
        if ( function_exists( 'pll_the_languages' ) ) {
            $languages = pll_the_languages( array( 'raw' => 1 ) );
            if ( is_array( $languages ) && isset( $languages[ $slug ]['locale'] ) ) {
                $locale = (string) $languages[ $slug ]['locale'];
            }
        }

        $cache[ $slug ] = '' === $locale ? $this->normalize_locale( $slug ) : $this->normalize_locale( $locale );
        return $cache[ $slug ];
    }
}
