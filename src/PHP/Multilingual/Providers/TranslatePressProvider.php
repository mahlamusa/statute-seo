<?php
/**
 * TranslatePress provider (compatibility-only).
 *
 * @package StatuteSeo\Multilingual\Providers
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual\Providers;

use StatuteSeo\Multilingual\AbstractProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Detects TranslatePress and signals that it owns hreflang output.
 *
 * TranslatePress translates the rendered HTML rather than creating
 * per-language posts, so there is no translation graph to query —
 * the same post is served in every language with TP rewriting strings
 * on the fly. TP also injects its own hreflang tags via the
 * `trp_add_hreflang_tags` action.
 *
 * Our job is simply to step out of the way: return `owns_hreflang()`
 * true so {@see \StatuteSeo\Multilingual\MultilingualService} skips
 * emitting hreflang and skips registering `xmlns:xhtml` in the sitemap.
 *
 * @since 1.0.0
 */
class TranslatePressProvider extends AbstractProvider {

    /**
     * TranslatePress registers the `TRP_Translate_Press` class on load.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_active(): bool {
        return class_exists( '\\TRP_Translate_Press' );
    }

    /**
     * Slug used in filters and priority arrays.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_slug(): string {
        return 'translatepress';
    }

    /**
     * TP emits its own hreflang — Statute SEO must not duplicate it.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function owns_hreflang(): bool {
        return true;
    }

    /**
     * Always empty: TP is a frontend translator with no post-graph.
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
