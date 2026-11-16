<?php
namespace StatuteSeo\Sitemap;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of additional sitemap providers contributed by add-on plugins.
 *
 * Add-ons (e.g. Statute SEO Pro) register providers via the
 * `statute_seo_sitemap_providers` filter. Each provider is an array:
 *
 *   array{
 *     generate: callable(): string,  // Returns a complete urlset XML document.
 *     lastmod?: callable(): string,  // Optional ISO 8601 date for the index entry.
 *     is_enabled?: callable(): bool, // Optional; index entry skipped when false.
 *   }
 *
 * Registered providers are served at `/{slug}-sitemap.xml` and listed in the
 * sitemap index. Slugs must match `sanitize_key()` output (lowercase letters,
 * digits, dashes, underscores) so the rewrite rule can route them safely.
 *
 * @since 1.0.0
 */
class SitemapProviders {

    /**
     * Get all registered providers, keyed by slug.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>> Valid provider descriptors.
     */
    public static function get_all(): array {
        /**
         * Filter the registered sitemap providers.
         *
         * @since 1.0.0
         *
         * @param array<string, array<string, mixed>> $providers Provider descriptors keyed by slug.
         */
        $providers = apply_filters( 'statute_seo_sitemap_providers', array() );

        if ( ! is_array( $providers ) ) {
            return array();
        }

        $valid = array();
        foreach ( $providers as $slug => $provider ) {
            if ( ! is_string( $slug ) || sanitize_key( $slug ) !== $slug ) {
                continue;
            }
            if ( ! is_array( $provider ) || ! isset( $provider['generate'] ) || ! is_callable( $provider['generate'] ) ) {
                continue;
            }
            $valid[ $slug ] = $provider;
        }

        return $valid;
    }

    /**
     * Get a single provider descriptor by slug.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     * @return array<string, mixed>|null Provider descriptor or null when unknown.
     */
    public static function get( string $slug ): ?array {
        $all = self::get_all();
        return $all[ $slug ] ?? null;
    }

    /**
     * Whether a provider is registered and enabled.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     * @return bool True when the provider can be served.
     */
    public static function is_available( string $slug ): bool {
        $provider = self::get( $slug );

        return null !== $provider && self::is_enabled( $provider );
    }

    /**
     * Index entries contributed by registered providers.
     *
     * Disabled providers are omitted; providers without a `lastmod` callback,
     * or whose callback returns an empty value, fall back to the current time.
     *
     * @since 1.0.0
     *
     * @return array<int, array{loc: string, lastmod: string}>
     */
    public static function get_index_entries(): array {
        $entries = array();

        foreach ( self::get_all() as $slug => $provider ) {
            if ( ! self::is_enabled( $provider ) ) {
                continue;
            }

            $lastmod = '';
            if ( isset( $provider['lastmod'] ) && is_callable( $provider['lastmod'] ) ) {
                $lastmod = (string) call_user_func( $provider['lastmod'] );
            }
            if ( '' === $lastmod ) {
                $lastmod = gmdate( 'c' );
            }

            $entries[] = array(
                'loc'     => home_url( '/' . $slug . '-sitemap.xml' ),
                'lastmod' => $lastmod,
            );
        }

        return $entries;
    }

    /**
     * Generate the XML for a provider sitemap request.
     *
     * @since 1.0.0
     *
     * @param string $slug Provider slug.
     * @return string|false Complete XML document, or false when the provider is
     *                      unknown or disabled.
     */
    public static function generate( string $slug ) {
        $provider = self::get( $slug );

        if ( null === $provider || ! self::is_enabled( $provider ) ) {
            return false;
        }

        $xml = call_user_func( $provider['generate'] );

        return is_string( $xml ) ? $xml : false;
    }

    /**
     * Whether a provider descriptor is enabled.
     *
     * Providers without an `is_enabled` callback are treated as enabled.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $provider Provider descriptor.
     * @return bool
     */
    private static function is_enabled( array $provider ): bool {
        if ( ! isset( $provider['is_enabled'] ) || ! is_callable( $provider['is_enabled'] ) ) {
            return true;
        }

        return (bool) call_user_func( $provider['is_enabled'] );
    }
}
