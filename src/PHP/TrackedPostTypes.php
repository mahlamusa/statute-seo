<?php
/**
 * Post types the plugin tracks for SEO.
 *
 * @package StatuteSeo
 * @since   1.0.0
 */

namespace StatuteSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the tracked post types from the optimization post types setting.
 *
 * The tracked post types feed the optimization queue, scores, the site
 * audit, the sitemap, the link counter, the broken link scan and the post
 * list columns. Elementor landing pages are tracked by default like pages;
 * on sites without Elementor their post type is not registered, so it is
 * dropped wherever the list is read after post types are registered.
 *
 * @since 1.0.0
 */
final class TrackedPostTypes {

    /**
     * Post type of Elementor landing pages.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANDING_PAGE = 'e-landing-page';

    /**
     * Post types tracked until the owner saves their own list.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DEFAULTS = array( 'post', 'page', self::LANDING_PAGE );

    /**
     * Tracked post types that are registered on this site.
     *
     * Call it after post types are registered (on or after init).
     *
     * @since 1.0.0
     *
     * @return array<int, string> Post type slugs.
     */
    public static function get(): array {
        $types = self::registered( self::normalize( Settings::get( 'optimization', 'post_types', self::DEFAULTS ) ) );

        return ! empty( $types ) ? $types : self::registered( self::DEFAULTS );
    }

    /**
     * Tracked post types read straight from the stored option.
     *
     * Safe before init: it neither loads the settings schema nor checks
     * which post types are registered, so the list can name a post type
     * this site does not have. Use it only where such a slug is harmless,
     * for example when naming list table hooks.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Post type slugs.
     */
    public static function get_raw(): array {
        return self::normalize( Settings::get_raw( 'optimization', 'post_types', self::DEFAULTS ) );
    }

    /**
     * Keep only the post types registered on this site.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $types Post type slugs.
     *
     * @return array<int, string> Registered post type slugs.
     */
    public static function registered( array $types ): array {
        return array_values( array_filter( $types, 'post_type_exists' ) );
    }

    /**
     * Sanitize a stored post type list, falling back to the defaults when it is empty or malformed.
     *
     * @since 1.0.0
     *
     * @param mixed $types Stored setting value.
     *
     * @return array<int, string> Post type slugs.
     */
    private static function normalize( $types ): array {
        $types = is_array( $types ) ? array_values( array_filter( array_map( 'sanitize_key', $types ) ) ) : array();

        return ! empty( $types ) ? $types : self::DEFAULTS;
    }
}
