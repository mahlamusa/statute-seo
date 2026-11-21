<?php
/**
 * Abstract base provider with shared helpers.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for multilingual providers.
 *
 * Centralises locale normalisation (WP-style `en_US` → BCP-47 `en-US`) and
 * default values for the methods most providers won't need to customise
 * (the Tier-2 stubs in particular).
 *
 * @since 1.0.0
 */
abstract class AbstractProvider implements ProviderInterface {

    /**
     * Frontend-translator providers override this to true.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function owns_hreflang(): bool {
        return false;
    }

    /**
     * Default get_term_translations returns empty.
     *
     * Providers that support term translations override this.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy slug.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_term_translations( int $term_id, string $taxonomy ): array {
        unset( $term_id, $taxonomy );
        return array();
    }

    /**
     * Default get_post_type_archive_translations returns empty.
     *
     * Providers that can map a post type archive to each language override
     * this. Without it, post type archives get no hreflang from Statute SEO
     * and the translation plugin's own links stay.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param int    $min_posts Posts a language's archive needs for the current page to exist.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_post_type_archive_translations( string $post_type, int $min_posts ): array {
        unset( $post_type, $min_posts );
        return array();
    }

    /**
     * Default in_language runs the check as is.
     *
     * Providers that filter queries by the current language override this.
     *
     * @since 1.0.0
     *
     * @param string   $locale BCP-47 locale of the translation.
     * @param callable $check  Check to run; returns whether it holds.
     *
     * @return bool What the check returns.
     */
    public function in_language( string $locale, callable $check ): bool {
        unset( $locale );
        return (bool) $check();
    }

    /**
     * Default language falls back to the WordPress site locale.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_default_language(): string {
        return $this->normalize_locale( get_locale() );
    }

    /**
     * Default current language falls back to the WordPress site locale.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_current_language(): string {
        return $this->normalize_locale( get_locale() );
    }

    /**
     * Add one translation to a provider map keyed by hreflang code.
     *
     * Two languages can share an hreflang code, such as Catalan and
     * Valencian (both `ca`) or German and formal German (both `de-DE`).
     * The site default language always takes the shared code, so x-default
     * and the shared code point at its URL. Otherwise the first language
     * added keeps the code, so callers add languages in the provider's own
     * language order.
     *
     * @since 1.0.0
     *
     * @param array<string, array{id: int, url: string}> $translations Map built so far.
     * @param string                                     $code         Normalised hreflang code of the translation.
     * @param int                                        $id           Local object ID, or 0 for another site.
     * @param string                                     $url          Translation URL.
     * @param bool                                       $is_default   Whether this is the site default language.
     *
     * @return array<string, array{id: int, url: string}> The map with the translation added.
     */
    protected function add_translation( array $translations, string $code, int $id, string $url, bool $is_default ): array {
        if ( $is_default || ! isset( $translations[ $code ] ) ) {
            $translations[ $code ] = array(
                'id'  => $id,
                'url' => $url,
            );
        }

        return $translations;
    }

    /**
     * Convert any locale-like string to BCP-47 form.
     *
     * WordPress uses `en_US`, BCP-47 wants `en-US`. Two-letter codes
     * (`fr`, `de`) pass through unchanged. Empty input returns `en`.
     * A three-letter language with an ISO 639-1 equivalent prints the
     * two-letter code (`bel` gives `be`), because Google supports only
     * ISO 639-1 languages. The second subtag is kept only when it is a
     * region or a script; a variant such as `valencia` in `ca_valencia`
     * is dropped, as is anything after the second subtag.
     *
     * @since 1.0.0
     *
     * @param string $locale Raw locale (WP-style, language tag, or empty).
     *
     * @return string BCP-47 normalised locale.
     */
    protected function normalize_locale( string $locale ): string {
        $locale = trim( $locale );
        if ( '' === $locale ) {
            return 'en';
        }

        $parts    = explode( '-', str_replace( '_', '-', $locale ) );
        $language = strtolower( $parts[0] );
        $two      = TwoLetterLanguage::for_code( $language );
        if ( '' !== $two ) {
            $language = $two;
        }

        if ( ! isset( $parts[1] ) || 1 !== preg_match( '/^([a-z]{2}|[0-9]{3}|[a-z]{4})$/iD', $parts[1] ) ) {
            return $language;
        }

        return $language . '-' . strtoupper( $parts[1] );
    }
}
