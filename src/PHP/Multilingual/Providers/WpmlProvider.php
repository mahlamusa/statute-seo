<?php
/**
 * WPML provider.
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges Statute SEO with WPML.
 *
 * Reads translations through WPML's documented filter API
 * (`wpml_active_languages`, `wpml_object_id`, `wpml_default_language`,
 * `wpml_current_language`). Never touches WPML internals or its database
 * tables directly so future WPML refactors don't break the integration.
 *
 * @since 1.0.0
 */
class WpmlProvider extends AbstractProvider {

    /**
     * WPML defines `ICL_SITEPRESS_VERSION` once it has booted.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return defined( 'ICL_SITEPRESS_VERSION' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'wpml';
    }

    /**
     * Current request language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string BCP-47 locale of the current request.
     */
    public function get_current_language(): string {
        $code = (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
        if ( '' !== $code ) {
            $locale = $this->locale_for_code( $code );
            if ( '' !== $locale ) {
                return $locale;
            }
        }
        return parent::get_current_language();
    }

    /**
     * Site default language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string BCP-47 locale of the site default language.
     */
    public function get_default_language(): string {
        $code = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
        if ( '' !== $code ) {
            $locale = $this->locale_for_code( $code );
            if ( '' !== $locale ) {
                return $locale;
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
     * @return array<string, array{id: int, url: string}> Translations keyed by locale.
     */
    public function get_translations( int $post_id ): array {
        if ( $post_id <= 0 || ! $this->is_active() ) {
            return array();
        }

        $post_type = get_post_type( $post_id );
        if ( ! is_string( $post_type ) || '' === $post_type ) {
            return array();
        }

        return $this->translations_by_code(
            $post_id,
            $post_type,
            static function ( int $translated_id ) {
                return get_permalink( $translated_id );
            }
        );
    }

    /**
     * Translations for a term keyed by BCP-47 locale.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug — WPML needs this for object IDs.
     *
     * @return array<string, array{id: int, url: string}> Translations keyed by locale.
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array {
        if ( $term_id <= 0 || '' === $taxonomy || ! $this->is_active() ) {
            return array();
        }

        return $this->translations_by_code(
            $term_id,
            $taxonomy,
            static function ( int $translated_id ) use ( $taxonomy ) {
                return get_term_link( $translated_id, $taxonomy );
            }
        );
    }

    /**
     * Archive URLs of a post type in every active language.
     *
     * Only a post type WPML translates gets alternates. WPML converts the
     * archive link to each language, including a translated archive slug.
     * WPML offers no count of a language's posts, so page 2 and later of
     * the archive get no alternates.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param int    $min_posts Posts a language's archive needs for the current page to exist.
     *
     * @return array<string, array{id: int, url: string}> Archive URLs keyed by locale.
     */
    public function get_post_type_archive_translations( string $post_type, int $min_posts ): array {
        if ( '' === $post_type || $min_posts > 1 || ! $this->is_active() || ! apply_filters( 'wpml_is_translated_post_type', false, $post_type ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
            return array();
        }

        $link = get_post_type_archive_link( $post_type );
        if ( ! is_string( $link ) || '' === $link ) {
            return array();
        }

        $default = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.

        $result = array();
        foreach ( $this->get_active_languages() as $code => $locale ) {
            $url = apply_filters( 'wpml_permalink', $link, $code, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $locale, 0, $url, (string) $code === $default );
        }

        return $result;
    }

    /**
     * Run a check in the WPML language of one translation.
     *
     * WPML limits queries to the current language and adjusts term IDs to
     * it, so the check runs with WPML switched to the translation's
     * language and switched back afterwards, even when the check throws.
     * When two languages share the locale, the site default language wins,
     * otherwise the first in WPML's order, as in the translations map. A
     * locale of no active language fails the check.
     *
     * @since 1.0.0
     *
     * @param string   $locale BCP-47 locale of the translation.
     * @param callable $check  Check to run; returns whether it holds.
     *
     * @return bool What the check returns, or false for an unknown locale.
     */
    public function in_language( string $locale, callable $check ): bool {
        $codes = array_map( 'strval', array_keys( $this->get_active_languages(), $locale, true ) );
        if ( empty( $codes ) ) {
            return false;
        }

        $default = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
        $code    = in_array( $default, $codes, true ) ? $default : $codes[0];

        do_action( 'wpml_switch_language', $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API action, not a hook this plugin defines.
        try {
            return (bool) $check();
        } finally {
            do_action( 'wpml_switch_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API action, not a hook this plugin defines.
        }
    }

    /**
     * Look up an object in every active language, keyed by hreflang code.
     *
     * Languages are added in WPML's language order and the default language
     * is flagged, so two languages that share an hreflang code resolve the
     * same way on every page.
     *
     * @since 1.0.0
     *
     * @param int      $object_id Post or term ID.
     * @param string   $type      Post type or taxonomy slug.
     * @param callable $url_for   Returns the URL for a translated object ID.
     *
     * @return array<string, array{id: int, url: string}>
     */
    private function translations_by_code( int $object_id, string $type, callable $url_for ): array {
        $default = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.

        $result = array();
        foreach ( $this->get_active_languages() as $code => $locale ) {
            $translated_id = apply_filters( 'wpml_object_id', $object_id, $type, false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
            if ( null === $translated_id || (int) $translated_id <= 0 ) {
                continue;
            }
            $url = $url_for( (int) $translated_id );
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $locale, (int) $translated_id, $url, (string) $code === $default );
        }

        return $result;
    }

    /**
     * Map of WPML language codes to BCP-47 locales for all active languages.
     *
     * Result is memoised per request to avoid re-running the filter chain
     * for every URL in a sitemap loop.
     *
     * @since 1.0.0
     *
     * @return array<string, string> `wpml_code => bcp_47`.
     */
    private function get_active_languages(): array {
        static $cache = null;
        if ( null !== $cache ) {
            return $cache;
        }

        $languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
        if ( ! is_array( $languages ) ) {
            $cache = array();
            return $cache;
        }

        $cache = array();
        foreach ( $languages as $code => $info ) {
            if ( ! is_array( $info ) ) {
                continue;
            }
            $default_locale = isset( $info['default_locale'] ) ? (string) $info['default_locale'] : '';
            $cache[ $code ] = '' !== $default_locale ? $this->normalize_locale( $default_locale ) : $this->normalize_locale( (string) $code );
        }

        return $cache;
    }

    /**
     * Resolve a single WPML language code to a BCP-47 locale.
     *
     * @since 1.0.0
     *
     * @param string $code WPML language code (`en`, `fr`, `pt-br`, …).
     *
     * @return string BCP-47 locale or empty string when WPML returns no info.
     */
    private function locale_for_code( string $code ): string {
        $map = $this->get_active_languages();
        return $map[ $code ] ?? '';
    }
}
