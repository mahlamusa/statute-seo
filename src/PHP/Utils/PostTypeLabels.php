<?php
/**
 * Post type label helper.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Names the items of a post type by the type's own labels.
 *
 * Notices, filter descriptions and the SEO drawer say Article or Articles on
 * the Licensio Knowledge Base screens, Page or Pages on the Pages list, and so
 * on, instead of always saying post.
 *
 * @since 1.0.0
 */
final class PostTypeLabels {

    /**
     * Singular label of a post type, such as Post or Article.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type name.
     *
     * @return string The label; Post when the type is not registered.
     */
    public static function singular( string $post_type ): string {
        $type = get_post_type_object( $post_type );

        return $type ? (string) $type->labels->singular_name : __( 'Post', 'statute-seo' );
    }

    /**
     * Plural label of a post type, such as Posts or Articles.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type name.
     *
     * @return string The label; Posts when the type is not registered.
     */
    public static function plural( string $post_type ): string {
        $type = get_post_type_object( $post_type );

        return $type ? (string) $type->labels->name : __( 'Posts', 'statute-seo' );
    }

    /**
     * The label for a number of items: singular for one, plural otherwise.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type name.
     * @param int    $count     Number of items.
     *
     * @return string The label.
     */
    public static function for_count( string $post_type, int $count ): string {
        return 1 === $count ? self::singular( $post_type ) : self::plural( $post_type );
    }
}
