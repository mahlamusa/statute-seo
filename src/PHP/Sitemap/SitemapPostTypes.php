<?php
/**
 * Post types the XML sitemap lists.
 *
 * @package StatuteSeo\Sitemap
 * @since   1.0.0
 */

namespace StatuteSeo\Sitemap;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the post types the sitemap lists from the tracked post types.
 *
 * Elementor landing pages act exactly like pages, so they are listed
 * whenever pages are and Elementor has registered their post type.
 *
 * @since 1.0.0
 */
final class SitemapPostTypes {

    /**
     * Post type of Elementor landing pages.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANDING_PAGE = 'e-landing-page';

    /**
     * Post types the sitemap lists.
     *
     * @since 1.0.0
     *
     * @return array<int, string> Post type slugs.
     */
    public static function get(): array {
        $types = Settings::get( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $types ) || empty( $types ) ) {
            $types = array( 'post', 'page' );
        }
        if ( in_array( 'page', $types, true ) && ! in_array( self::LANDING_PAGE, $types, true ) && post_type_exists( self::LANDING_PAGE ) ) {
            $types[] = self::LANDING_PAGE;
        }

        return array_values( $types );
    }
}
