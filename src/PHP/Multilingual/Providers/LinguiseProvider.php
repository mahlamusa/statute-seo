<?php
/**
 * Linguise provider (compatibility-only).
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Detects Linguise and signals that it owns hreflang output.
 *
 * Linguise is a SaaS-backed AI translator that proxies pages through its
 * service and rewrites URLs to language-prefixed paths. Like Weglot and
 * GTranslate, it owns the entire frontend pipeline and emits its own
 * hreflang tags — Statute SEO must not duplicate them.
 *
 * @since 1.0.0
 */
class LinguiseProvider extends AbstractProvider {

    /**
     * Linguise registers its plugin bootstrap class on load and defines
     * `LINGUISE_VERSION`.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return defined( 'LINGUISE_VERSION' )
            || class_exists( '\\Linguise\\WordPress\\Plugin' )
            || class_exists( '\\Linguise\\WordPressEditor\\Plugin' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'linguise';
    }

    /**
     * Linguise emits its own hreflang — Statute SEO must not duplicate.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function owns_hreflang(): bool {
        return true;
    }

    /**
     * Always empty: Linguise proxies and translates with no post graph.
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
