<?php
/**
 * Open Graph and Twitter data for Licensio KB articles.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Optimize\Blocks\HtmlFragment;
use StatuteSeo\Settings;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Article data the Open Graph and Twitter Card output use for knowledge base articles.
 *
 * Everything here reads the raw article, never rendered content, so the
 * output is the same under classic and block themes.
 *
 * @since 1.0.0
 */
final class LicensioKbSocial {

    /**
     * Whether a post gets the knowledge base article social tags.
     *
     * True for a knowledge base article while the module is on, Licensio KB is
     * active and the article OG tags setting is on.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool
     */
    public static function is_article( int $post_id ): bool {
        return LicensioKb::is_kb_article( $post_id ) && (bool) Settings::get( 'licensio_kb', 'enable_og_article', true );
    }

    /**
     * Section of an article: the name of its primary category.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return string The category name, or an empty string when the article has none.
     */
    public static function section( int $post_id ): string {
        $category = LicensioKb::get_primary_category( $post_id );

        return $category instanceof WP_Term ? $category->name : '';
    }

    /**
     * Names of the knowledge base tags of an article.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return string[] Tag names, empty when the article has none.
     */
    public static function tags( int $post_id ): array {
        $terms = get_the_terms( $post_id, LicensioKb::TAXONOMY_TAG );
        if ( ! is_array( $terms ) ) {
            return array();
        }

        return array_values( wp_list_pluck( $terms, 'name' ) );
    }

    /**
     * Image of an article without a featured image.
     *
     * The source of the first image in the raw article content wins when it
     * makes an absolute http(s) URL, then the image of the primary category.
     * The content image needs no media library lookup, so it costs no queries.
     * A password protected article gives no content image.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return string Image URL, or an empty string when neither exists.
     */
    public static function image_url( int $post_id ): string {
        $post    = get_post( $post_id );
        $content = $post instanceof WP_Post ? ProtectedPost::content( $post ) : '';
        if ( '' !== trim( $content ) ) {
            $src = self::absolute_url( HtmlFragment::image( $content )['src'] );
            if ( '' !== $src ) {
                return $src;
            }
        }

        $category = LicensioKb::get_primary_category( $post_id );

        return null !== $category ? LicensioKb::get_category_image( $category ) : '';
    }

    /**
     * Absolute http(s) URL of an image source taken from content.
     *
     * A protocol-relative source takes the scheme of the site URL, and a
     * root-relative source its scheme and host. A path relative to the
     * article page, or a source with another scheme such as `data:`, can't
     * be a valid social image URL, so it gives an empty string.
     *
     * @since 1.0.0
     *
     * @param string $src Image source attribute.
     *
     * @return string Absolute URL, or an empty string when the source can't make one.
     */
    private static function absolute_url( string $src ): string {
        $src = trim( $src );
        if ( 0 === strpos( $src, '/' ) ) {
            $site = wp_parse_url( home_url() );
            $src  = 0 === strpos( $src, '//' )
                ? $site['scheme'] . ':' . $src
                : $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' ) . $src;
        }

        $parts = wp_parse_url( $src );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
            return '';
        }

        return $src;
    }
}
