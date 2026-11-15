<?php
/**
 * The language a post is written in.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Multilingual\ProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the language of a post for Content AI.
 *
 * The post's own locale when a multilingual plugin sets one (WPML,
 * Polylang and the other providers that list a post's translations, and
 * Bogo, which stores it on every post), otherwise the site language. Used by
 * the inline commands so Translate starts in the post language.
 *
 * @since 1.0.0
 */
class PostLanguage {

    /**
     * Post meta where Bogo stores a post's locale.
     *
     * Bogo lists no translations for a post that has none, so the locale is
     * read from this meta instead; a post without it is in Bogo's default
     * language.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BOGO_LOCALE_META = '_locale';

    /**
     * The two-letter language code of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID; 0 when there is no post.
     *
     * @return string Lowercase language code, such as `fr`.
     */
    public function code( int $post_id ): string {
        $provider = $post_id > 0 ? ProviderRegistry::get_active() : null;
        if ( $provider && 'bogo' === $provider->get_slug() ) {
            $locale = (string) get_post_meta( $post_id, self::BOGO_LOCALE_META, true );

            return $this->language_of( '' !== $locale ? $locale : $provider->get_default_language() );
        }

        $own = array();
        if ( $provider ) {
            foreach ( $provider->get_translations( $post_id ) as $locale => $translation ) {
                // The translations include the post itself, under its own locale.
                if ( isset( $translation['id'] ) && (int) $translation['id'] === $post_id ) {
                    $own[] = (string) $locale;
                }
            }
        }

        // One post in every language (a plugin that keeps all languages in one post) says nothing about this post's language.
        return $this->language_of( 1 === count( $own ) ? $own[0] : (string) get_locale() );
    }

    /**
     * The language part of a locale.
     *
     * @since 1.0.0
     *
     * @param string $locale Locale, such as `pt_BR`, `pt-BR` or `pt`.
     *
     * @return string Lowercase language code.
     */
    private function language_of( string $locale ): string {
        $parts = preg_split( '/[-_]/', $locale );

        return strtolower( is_array( $parts ) ? $parts[0] : $locale );
    }
}
