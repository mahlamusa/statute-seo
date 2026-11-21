<?php
/**
 * Bogo provider.
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges Statute SEO with Bogo.
 *
 * Bogo (by Takayuki Miyoshi) is a lightweight i18n plugin: each post can
 * have one translation per WordPress locale, linked via the `_locale`
 * post meta and `_original_post` reference. It exposes the helpers
 * `bogo_get_post_translations()` and `bogo_available_locales()` for
 * reading the translation graph.
 *
 * @since 1.0.0
 */
class BogoProvider extends AbstractProvider {

    /**
     * Bogo registers the `Bogo` class and `bogo_*` helpers on load.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return class_exists( '\\Bogo' )
            || function_exists( 'bogo_get_post_translations' )
            || function_exists( 'bogo_available_locales' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'bogo';
    }

    /**
     * Site default language as BCP-47.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_default_language(): string {
        if ( function_exists( 'bogo_get_default_locale' ) ) {
            $locale = (string) bogo_get_default_locale();
            if ( '' !== $locale ) {
                return $this->normalize_locale( $locale );
            }
        }
        return parent::get_default_language();
    }

    /**
     * Translations for a post keyed by BCP-47 locale.
     *
     * Includes the queried post itself — `bogo_get_post_translations()`
     * intentionally omits it, but hreflang requires every language version
     * (including the canonical one) to list itself.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_translations( int $post_id ): array {
        if ( $post_id <= 0 || ! function_exists( 'bogo_get_post_translations' ) ) {
            return array();
        }

        $translations = bogo_get_post_translations( $post_id );
        if ( ! is_array( $translations ) ) {
            $translations = array();
        }

        $default = function_exists( 'bogo_get_default_locale' ) ? (string) bogo_get_default_locale() : '';
        $result  = array();
        foreach ( $translations as $locale => $post ) {
            $translated_id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;
            if ( $translated_id <= 0 ) {
                continue;
            }
            $url = get_permalink( $translated_id );
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result = $this->add_translation( $result, $this->normalize_locale( (string) $locale ), $translated_id, $url, (string) $locale === $default );
        }

        $self_locale = function_exists( 'bogo_get_post_locale' )
            ? (string) bogo_get_post_locale( $post_id )
            : '';
        if ( '' !== $self_locale ) {
            $self_url = get_permalink( $post_id );
            if ( is_string( $self_url ) && '' !== $self_url ) {
                $result = $this->add_translation( $result, $this->normalize_locale( $self_locale ), $post_id, $self_url, $self_locale === $default );
            }
        }

        if ( count( $result ) < 2 ) {
            return array();
        }

        return $result;
    }
}
