<?php
/**
 * GTranslate provider (compatibility-only).
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Detects GTranslate and signals that it owns hreflang output.
 *
 * GTranslate (free + paid) wraps machine-translated content on subdomains,
 * sub-directories, or query parameters depending on the chosen translation
 * mode. In every mode it injects its own hreflang tags via `wp_head`. The
 * plugin offers no WordPress-side translation graph; the canonical post
 * is unchanged and only the URL or rendered HTML differs.
 *
 * Provider is registered so detection priority is deterministic, but
 * `owns_hreflang() === true` keeps Statute SEO out of the way.
 *
 * @since 1.0.0
 */
class GTranslateProvider extends AbstractProvider {

    /**
     * GTranslate registers a global `gtranslate` widget function on load
     * and may define `GTRANSLATE_VERSION` in newer releases.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return function_exists( 'gtranslate' )
            || class_exists( '\\GTranslate' )
            || defined( 'GTRANSLATE_VERSION' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'gtranslate';
    }

    /**
     * GTranslate emits its own hreflang — Statute SEO must not duplicate.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function owns_hreflang(): bool {
        return true;
    }

    /**
     * Always empty: GTranslate has no WordPress-side post graph.
     *
     * @since 1.0.0
     *
     * @param int $post_id Unused.
     *
     * @return array<string, array{id: int, url: string}>
     */
    public function get_translations( int $post_id ): array {
        unset( $post_id );
        return array();
    }
}
