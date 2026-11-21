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
     * Archive URLs of a post type in every language that has posts of it.
     *
     * Each URL is the one Polylang itself links to from the archive being
     * viewed, so its rules and filters apply: the post type must be
     * translated, an empty archive is hidden, and add-ons that translate
     * the archive slug change the URL. Polylang builds that URL from the
     * requested URL, so query arguments of the request are removed. A
     * language whose archive has fewer than `$min_posts` published posts
     * is left out.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param int    $min_posts Posts a language's archive needs for the current page to exist.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_post_type_archive_translations( string $post_type, int $min_posts ): array {
        if ( '' === $post_type || ! is_post_type_archive( $post_type ) || ! function_exists( 'pll_is_translated_post_type' ) || ! pll_is_translated_post_type( $post_type ) || ! function_exists( 'pll_count_posts' ) || ! function_exists( 'PLL' ) ) {
            return array();
        }

        $polylang = PLL();
        $link     = get_post_type_archive_link( $post_type );
        if ( ! isset( $polylang->links, $polylang->links_model, $polylang->model ) || ! method_exists( $polylang->links, 'get_translation_url' ) || ! is_string( $link ) || '' === $link ) {
            return array();
        }

        $default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';
        $result  = array();
        foreach ( $this->locales() as $slug => $code ) {
            $language = $polylang->model->get_language( $slug );
            if ( ! $language || pll_count_posts( $slug, array( 'post_type' => $post_type ) ) < max( 1, $min_posts ) ) {
                continue;
            }
            $url = $polylang->links->get_translation_url( $language );
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $code, 0, $this->without_request_args( $url, (string) $polylang->links_model->switch_language_in_link( $link, $language ) ), $slug === $default );
        }

        return $result;
    }

    /**
     * Remove the query arguments the archive link itself does not carry.
     *
     * Keeps arguments such as `post_type` and `lang` that plain permalinks
     * put in the link, and drops the ones the visitor added, such as
     * tracking or sort arguments.
     *
     * @since 1.0.0
     *
     * @param string $url  Translation URL built from the requested URL.
     * @param string $link Archive link of the post type in the translation's language.
     *
     * @return string The URL without the request's own query arguments.
     */
    private function without_request_args( string $url, string $link ): string {
        $query = wp_parse_url( $url, PHP_URL_QUERY );
        if ( ! is_string( $query ) || '' === $query ) {
            return $url;
        }

        $keep = wp_parse_args( (string) wp_parse_url( $link, PHP_URL_QUERY ) );

        return remove_query_arg( array_keys( array_diff_key( wp_parse_args( $query ), $keep ) ), $url );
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
        $default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';

        $result = array();
        foreach ( $this->locales() as $slug => $code ) {
            $translated_id = isset( $map[ $slug ] ) ? (int) $map[ $slug ] : 0;
            if ( $translated_id <= 0 ) {
                continue;
            }
            $url = $url_for( $translated_id );
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $code, $translated_id, $url, $slug === $default );
        }

        return $result;
    }

    /**
     * Hreflang codes of every Polylang language, keyed by language slug.
     *
     * Read from the language list itself rather than the language switcher,
     * which hides languages that have no content yet. Languages come in
     * Polylang's language order.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Map of language slug to normalised hreflang code.
     */
    private function locales(): array {
        if ( ! function_exists( 'pll_languages_list' ) ) {
            return array();
        }

        $slugs   = (array) pll_languages_list();
        $locales = (array) pll_languages_list( array( 'fields' => 'locale' ) );
        if ( count( $slugs ) !== count( $locales ) ) {
            return array();
        }

        $codes = array();
        foreach ( array_combine( $slugs, $locales ) as $slug => $locale ) {
            $locale = (string) $locale;
            if ( '' !== $locale ) {
                $codes[ (string) $slug ] = $this->normalize_locale( $locale );
            }
        }

        return $codes;
    }
}
