<?php
/**
 * Meta query clauses for the SEO list filters.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the meta query clause for each `seo_filter` key.
 *
 * Every list that filters posts by an SEO problem (the core posts list and
 * the Licensio Knowledge Base Articles app) uses these clauses, so both lists
 * show the same posts for the same filter.
 *
 * @since 1.0.0
 */
final class SeoFilterQuery {

    /**
     * Query arg that carries the filter key on a post list URL.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUERY_ARG = 'seo_filter';

    /**
     * Post status the Dashboard counts and its fix links list.
     *
     * The Dashboard counts published content only, so its fix links open the
     * list on the same status and show the number the Dashboard showed.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STATUS = 'publish';

    /**
     * Score under which a post counts as low scoring.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LOW_SCORE = 40;

    /**
     * The filter keys, in display order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const KEYS = array( 'missing_focus_keyword', 'missing_meta', 'low_score', 'not_optimised' );

    /**
     * Whether a key names a filter.
     *
     * @since 1.0.0
     *
     * @param string $key Filter key.
     *
     * @return bool True for a known filter key.
     */
    public static function is_valid( string $key ): bool {
        return in_array( $key, self::KEYS, true );
    }

    /**
     * The meta query clause for one filter key.
     *
     * @since 1.0.0
     *
     * @param string $key Filter key.
     *
     * @return array<int|string, mixed> Meta query clause to append to a `meta_query`, or an empty array for an unknown key.
     */
    public static function clause( string $key ): array {
        switch ( $key ) {
            case 'missing_focus_keyword':
                return array(
                    'relation' => 'OR',
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'value'   => '',
                        'compare' => '=',
                    ),
                    array(
                        'key'     => '_statute_seo_focus_keywords',
                        'value'   => 'a:0:{}',
                        'compare' => '=',
                    ),
                );

            case 'missing_meta':
                return self::missing( '_statute_seo_meta_description' );

            case 'low_score':
                return array(
                    'key'     => '_statute_seo_score',
                    'value'   => self::LOW_SCORE,
                    'type'    => 'NUMERIC',
                    'compare' => '<',
                );

            case 'not_optimised':
                return self::missing( '_statute_seo_title' );
        }

        return array();
    }

    /**
     * Clause matching posts where a meta key is absent or empty.
     *
     * @since 1.0.0
     *
     * @param string $meta_key Meta key.
     *
     * @return array<int|string, mixed> Meta query clause.
     */
    private static function missing( string $meta_key ): array {
        return array(
            'relation' => 'OR',
            array(
                'key'     => $meta_key,
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => $meta_key,
                'value'   => '',
                'compare' => '=',
            ),
        );
    }
}
