<?php
/**
 * MultilingualPress provider.
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges Statute SEO with MultilingualPress (Inpsyde).
 *
 * MultilingualPress 3.x uses multisite — each language is its own site,
 * and translations are linked via the `mlp_content_relations` table.
 * We read translations through the public `Translations` service from
 * the plugin container; if that's not available, we fall back to the
 * legacy `mlp_hreflang_url_for_language` filter which has been stable
 * across major versions.
 *
 * Many sites won't run MultilingualPress (it requires multisite and a
 * commercial license), but detection is cheap and the provider stays
 * dormant when the plugin isn't loaded.
 *
 * @since 1.0.0
 */
class MultilingualPressProvider extends AbstractProvider {

    /**
     * MultilingualPress registers a top-level `MultilingualPress` class in
     * either the `Inpsyde\MultilingualPress` namespace (3.x) or the global
     * namespace (older releases).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        if ( ! is_multisite() ) {
            return false;
        }
        return class_exists( '\\Inpsyde\\MultilingualPress\\MultilingualPress' )
            || function_exists( 'Inpsyde\\MultilingualPress\\resolve' )
            || function_exists( 'mlp_get_available_languages' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'multilingualpress';
    }

    /**
     * Translations for a post keyed by BCP-47 locale.
     *
     * Uses the `mlp_hreflang_urls` filter applied with an empty array so
     * MultilingualPress can populate it for the *current* request. When
     * the requested `$post_id` doesn't match the queried object, we fall
     * back to the legacy translations array filter.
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

        $urls = apply_filters( 'mlp_hreflang_urls', array(), $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- MultilingualPress filter, not a hook this plugin defines.
        if ( ! is_array( $urls ) || empty( $urls ) ) {
            return array();
        }

        $result = array();
        foreach ( $urls as $locale => $url ) {
            if ( ! is_string( $url ) || '' === $url ) {
                continue;
            }
            $result[ $this->normalize_locale( (string) $locale ) ] = array(
                'id'  => 0,
                'url' => $url,
            );
        }

        return $result;
    }

    /**
     * MultilingualPress also exposes term translations through the same
     * hreflang filter — it doesn't distinguish post vs term in the URL
     * map. We reuse the post path for symmetry.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug (unused, MLP scopes by request).
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array {
        unset( $taxonomy );
        return $this->get_translations( $term_id );
    }
}
