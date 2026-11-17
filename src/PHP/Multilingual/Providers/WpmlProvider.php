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

        $languages = $this->get_active_languages();
        if ( empty( $languages ) ) {
            return array();
        }

        $result = array();
        foreach ( $languages as $code => $locale ) {
            $translated_id = apply_filters( 'wpml_object_id', $post_id, $post_type, false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
            if ( null === $translated_id || (int) $translated_id <= 0 ) {
                continue;
            }
            $url = get_permalink( (int) $translated_id );
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result[ $locale ] = array(
                'id'  => (int) $translated_id,
                'url' => $url,
            );
        }

        return $result;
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

        $languages = $this->get_active_languages();
        if ( empty( $languages ) ) {
            return array();
        }

        $result = array();
        foreach ( $languages as $code => $locale ) {
            $translated_id = apply_filters( 'wpml_object_id', $term_id, $taxonomy, false, $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public API filter, not a hook this plugin defines.
            if ( null === $translated_id || (int) $translated_id <= 0 ) {
                continue;
            }
            $link = get_term_link( (int) $translated_id, $taxonomy );
            if ( ! is_string( $link ) || '' === $link ) {
                continue;
            }
            $result[ $locale ] = array(
                'id'  => (int) $translated_id,
                'url' => $link,
            );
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
