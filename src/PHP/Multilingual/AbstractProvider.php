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
     * Convert any locale-like string to BCP-47 form.
     *
     * WordPress uses `en_US`, BCP-47 wants `en-US`. Two-letter codes
     * (`fr`, `de`) pass through unchanged. Empty input returns `en`.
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

        $locale = str_replace( '_', '-', $locale );

        $parts = explode( '-', $locale );
        if ( count( $parts ) === 1 ) {
            return strtolower( $parts[0] );
        }

        $parts[0] = strtolower( $parts[0] );
        $parts[1] = strtoupper( $parts[1] );

        return $parts[0] . '-' . $parts[1];
    }
}
