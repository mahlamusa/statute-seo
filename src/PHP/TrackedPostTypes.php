<?php
/**
 * Post types the plugin tracks for SEO.
 *
 * @package StatuteSeo
 * @since   1.0.0
 */

namespace StatuteSeo;

use StatuteSeo\Frontend\LicensioKb;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the tracked post types from the optimization post types setting.
 *
 * The tracked post types feed the optimization queue, scores, the site
 * audit, the sitemap, the link counter, the broken link scan and the post
 * list columns. Elementor landing pages are tracked by default like pages;
 * on sites without Elementor their post type is not registered, so it is
 * dropped wherever the list is read after post types are registered.
 * Licensio Knowledge Base articles join the defaults while that plugin is
 * active, so the audit, scores, Dashboard and list features cover them
 * until the owner saves their own list.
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
     * Post types tracked by default on every site.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DEFAULTS = array( 'post', 'page', self::LANDING_PAGE );

    /**
     * Constant Licensio Knowledge Base defines as soon as its main file loads.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const KB_CONSTANT = 'LICENSIO_KB_VERSION';

    /**
     * Post types tracked until the owner saves their own list.
     *
     * The base defaults plus Licensio Knowledge Base articles while that
     * plugin is active. KB defines its version constant when its main file
     * loads, so the check gives the same answer before init (when list table
     * hooks are named) as after it.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Post type slugs.
     */
    public static function defaults(): array {
        return defined( self::KB_CONSTANT ) ? array_merge( self::DEFAULTS, array( LicensioKb::POST_TYPE ) ) : self::DEFAULTS;
    }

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
        $types = self::registered( self::normalize( Settings::get( 'optimization', 'post_types', self::defaults() ) ) );

        return ! empty( $types ) ? $types : self::registered( self::defaults() );
    }

    /**
     * Whether the current user may edit posts of at least one tracked post type.
     *
     * Checks each type's own `edit_posts` capability, so a role that can
     * edit only KB articles passes through `edit_licensio_articles`.
     * Call it on or after init, once post types are registered.
     *
     * @since 1.0.0
     *
     * @return bool True when the user may edit posts of a tracked post type.
     */
    public static function current_user_can_edit_any(): bool {
        foreach ( self::get() as $type ) {
            if ( current_user_can( get_post_type_object( $type )->cap->edit_posts ) ) {
                return true;
            }
        }

        return false;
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
        return self::normalize( Settings::get_raw( 'optimization', 'post_types', self::defaults() ) );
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
     * Singular and plural labels of post types, for naming them in the admin.
     *
     * The Dashboard names each type in a card's title and per type fix links
     * with these: the singular label for one match, the plural otherwise.
     * WordPress registers only these two forms, so languages with more than
     * two plural forms get the general plural. Types that are not registered
     * are left out.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $types Post type slugs.
     *
     * @return array<string, array{singular: string, plural: string}> Labels by post type slug.
     */
    public static function labels( array $types ): array {
        $labels = array();
        foreach ( $types as $type ) {
            $object = get_post_type_object( $type );
            if ( null === $object ) {
                continue;
            }
            $labels[ $type ] = array(
                'singular' => (string) $object->labels->singular_name,
                'plural'   => (string) $object->labels->name,
            );
        }

        return $labels;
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

        return ! empty( $types ) ? $types : self::defaults();
    }
}
