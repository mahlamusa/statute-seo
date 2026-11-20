<?php
/**
 * Social share image source for posts.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of the Open Graph and Twitter Card image URL of a post.
 *
 * Used by the Twitter Card output and by the `og_image_present` and
 * `twitter_card_present` audit criteria so the audit passes exactly when the
 * page outputs a post image. OpenGraphOutput follows the same order (and adds
 * dimensions, then the default image and a final site-icon fallback, which
 * are not post images). The `og_image_present` criterion also counts the
 * default image, because the Open Graph output uses it.
 *
 * Open Graph: Facebook image → featured image → Web Story poster → knowledge
 * base article content image and category image.
 * Twitter: Facebook chain when "use Facebook data" is on; otherwise Twitter
 * image → Open Graph chain.
 *
 * @since 1.0.0
 */
final class SocialImageSource {

    /**
     * Open Graph image URL of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Image URL, or an empty string.
     */
    public static function og_image_url( int $post_id ): string {
        $facebook = get_post_meta( $post_id, '_statute_seo_facebook_image', true );
        if ( is_string( $facebook ) && '' !== $facebook ) {
            return $facebook;
        }

        $thumbnail_id = (int) get_post_thumbnail_id( $post_id );
        if ( $thumbnail_id > 0 ) {
            $url = wp_get_attachment_url( $thumbnail_id );
            if ( is_string( $url ) && '' !== $url ) {
                return $url;
            }
        }

        if ( WebStories::is_web_story_post( $post_id ) ) {
            return WebStories::get_poster_url( $post_id );
        }

        return LicensioKbSocial::is_article( $post_id ) ? LicensioKbSocial::image_url( $post_id ) : '';
    }

    /**
     * Default Open Graph image from Settings > Social.
     *
     * Not a post image: the Open Graph output uses it after the post images,
     * and the `og_image_present` audit criterion counts it.
     *
     * @since 1.0.0
     *
     * @return string Image URL, or an empty string.
     */
    public static function default_og_image_url(): string {
        $url = Settings::get( 'social', 'default_og_image', '' );

        return is_string( $url ) ? $url : '';
    }

    /**
     * Twitter Card image URL of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Image URL, or an empty string.
     */
    public static function twitter_image_url( int $post_id ): string {
        if ( ! self::twitter_uses_facebook( $post_id ) ) {
            $twitter = get_post_meta( $post_id, '_statute_seo_twitter_image', true );
            if ( is_string( $twitter ) && '' !== $twitter ) {
                return $twitter;
            }
        }
        return self::og_image_url( $post_id );
    }

    /**
     * Whether a post's Twitter Card mirrors its Facebook data.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when the "use Facebook data" toggle is on.
     */
    public static function twitter_uses_facebook( int $post_id ): bool {
        $use_facebook = get_post_meta( $post_id, '_statute_seo_twitter_use_facebook', true );
        return ! empty( $use_facebook ) && 'off' !== $use_facebook;
    }
}
