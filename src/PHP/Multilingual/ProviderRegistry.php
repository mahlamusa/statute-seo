<?php
/**
 * Provider registry: detection and priority resolution.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

use StatuteSeo\Multilingual\Providers\BogoProvider;
use StatuteSeo\Multilingual\Providers\GTranslateProvider;
use StatuteSeo\Multilingual\Providers\LinguiseProvider;
use StatuteSeo\Multilingual\Providers\MultilingualPressProvider;
use StatuteSeo\Multilingual\Providers\PolylangProvider;
use StatuteSeo\Multilingual\Providers\QTranslateXtProvider;
use StatuteSeo\Multilingual\Providers\TranslatePressProvider;
use StatuteSeo\Multilingual\Providers\WeglotProvider;
use StatuteSeo\Multilingual\Providers\WpmlProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Detects which translation plugin is active and returns the right provider.
 *
 * When multiple translation plugins are active (rare but possible during a
 * migration), the priority order in {@see self::DEFAULT_PRIORITY} wins.
 * Sites can reorder via the `statute_seo_multilingual_provider_priority`
 * filter, or short-circuit detection entirely via
 * `statute_seo_multilingual_active_provider`.
 *
 * @since 1.0.0
 */
class ProviderRegistry {

    /**
     * Default provider priority. First-active wins.
     *
     * Tier-1 (own-translation-posts) come before Tier-2 (frontend-translator)
     * so that if a site somehow runs both, we still emit the real hreflang
     * map rather than silently deferring.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DEFAULT_PRIORITY = array(
        'wpml',
        'polylang',
        'multilingualpress',
        'qtranslate-xt',
        'bogo',
        'translatepress',
        'weglot',
        'gtranslate',
        'linguise',
    );

    /**
     * Memoised active provider (resolved once per request).
     *
     * `false` means "not yet resolved"; `null` means "resolved, none active".
     *
     * @since 1.0.0
     *
     * @var ProviderInterface|null|false
     */
    private static $active = false;

    /**
     * Get the single active provider for this request.
     *
     * @since 1.0.0
     *
     * @return ProviderInterface|null Active provider or null when none detected.
     */
    public static function get_active(): ?ProviderInterface {
        if ( false !== self::$active ) {
            return self::$active;
        }

        $short_circuit = apply_filters( 'statute_seo_multilingual_active_provider', null );
        if ( $short_circuit instanceof ProviderInterface ) {
            self::$active = $short_circuit;
            return self::$active;
        }

        $priority = self::get_priority();
        $map      = self::get_providers();

        foreach ( $priority as $slug ) {
            if ( ! isset( $map[ $slug ] ) ) {
                continue;
            }
            $provider = $map[ $slug ];
            if ( $provider->is_active() ) {
                self::$active = $provider;
                return self::$active;
            }
        }

        self::$active = null;
        return null;
    }

    /**
     * Reset the memoised active provider.
     *
     * Test-only helper. Production code never needs to call this.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function reset(): void {
        self::$active = false;
    }

    /**
     * All known providers keyed by slug.
     *
     * @since 1.0.0
     *
     * @return array<string, ProviderInterface>
     */
    private static function get_providers(): array {
        return array(
            'wpml'              => new WpmlProvider(),
            'polylang'          => new PolylangProvider(),
            'multilingualpress' => new MultilingualPressProvider(),
            'qtranslate-xt'     => new QTranslateXtProvider(),
            'bogo'              => new BogoProvider(),
            'translatepress'    => new TranslatePressProvider(),
            'weglot'            => new WeglotProvider(),
            'gtranslate'        => new GTranslateProvider(),
            'linguise'          => new LinguiseProvider(),
        );
    }

    /**
     * Filtered provider priority list.
     *
     * Slugs not in {@see self::DEFAULT_PRIORITY} are dropped to keep the
     * matcher deterministic.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function get_priority(): array {
        $priority = apply_filters( 'statute_seo_multilingual_provider_priority', self::DEFAULT_PRIORITY );
        if ( ! is_array( $priority ) ) {
            return self::DEFAULT_PRIORITY;
        }

        $filtered = array();
        foreach ( $priority as $slug ) {
            if ( is_string( $slug ) && in_array( $slug, self::DEFAULT_PRIORITY, true ) ) {
                $filtered[] = $slug;
            }
        }

        return empty( $filtered ) ? self::DEFAULT_PRIORITY : $filtered;
    }
}
