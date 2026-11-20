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
     * The source of the first image in the raw article content wins, then
     * the image of the primary category. The content image needs no media
     * library lookup, so it costs no queries.
     *
     * @since 1.0.0
     *
     * @param int $post_id Article post ID.
     *
     * @return string Image URL, or an empty string when neither exists.
     */
    public static function image_url( int $post_id ): string {
        $post = get_post( $post_id );
        if ( $post instanceof WP_Post && '' !== trim( (string) $post->post_content ) ) {
            $src = HtmlFragment::image( (string) $post->post_content )['src'];
            if ( '' !== $src ) {
                return $src;
            }
        }

        $category = LicensioKb::get_primary_category( $post_id );

        return null !== $category ? LicensioKb::get_category_image( $category ) : '';
    }
}
