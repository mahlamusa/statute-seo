<?php
/**
 * Weglot provider (compatibility-only).
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Detects Weglot and signals that it owns hreflang output.
 *
 * Weglot is a SaaS-backed frontend translator: it hooks late into
 * `wp_head` to inject hreflang tags pointing at language-prefixed
 * URLs, and translates the response body before it leaves PHP. There
 * is no translation graph in WordPress for us to walk — Weglot
 * owns the whole pipeline.
 *
 * We register the provider so detection priority is consistent, but
 * `owns_hreflang() === true` keeps Statute SEO silent on
 * Weglot-powered sites.
 *
 * @since 1.0.0
 */
class WeglotProvider extends AbstractProvider {

    /**
     * Weglot exposes `weglot_get_current_language()` once loaded.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return function_exists( 'weglot_get_current_language' )
            || class_exists( '\\WeglotWP\\Bootstrap' )
            || defined( 'WEGLOT_VERSION' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'weglot';
    }

    /**
     * Weglot emits its own hreflang — Statute SEO must not duplicate it.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function owns_hreflang(): bool {
        return true;
    }

    /**
     * Always empty: Weglot translates on the fly with no post graph.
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
