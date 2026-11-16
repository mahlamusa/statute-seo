<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the X (Twitter) card type for a page.
 *
 * The site default comes from the Titles settings; a post can override it
 * from the SEO drawer's Social tab. An empty or unknown per-post value means
 * the post uses the site default.
 *
 * @since 1.0.0
 */
class TwitterCardType {

    /**
     * Post meta key holding the per-post card type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const META_KEY = '_statute_seo_twitter_card_type';

    /**
     * Card type used when the site setting is empty.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const FALLBACK = 'summary_large_image';

    /**
     * Card types a post can choose.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    const POST_TYPES = array( 'summary', 'summary_large_image' );

    /**
     * Clean a per-post card type before it is saved.
     *
     * @since 1.0.0
     *
     * @param mixed $value Raw value from the request.
     *
     * @return string A card type from {@see self::POST_TYPES}, or an empty string to use the site default.
     */
    public static function sanitize( $value ): string {
        return is_string( $value ) && in_array( $value, self::POST_TYPES, true ) ? $value : '';
    }

    /**
     * Card type set in the Titles settings.
     *
     * @since 1.0.0
     *
     * @return string The site card type, or {@see self::FALLBACK} when it is empty.
     */
    public static function site_default(): string {
        $card_type = Settings::get( 'titles', 'twitter_card_type', self::FALLBACK );

        return is_string( $card_type ) && '' !== $card_type ? $card_type : self::FALLBACK;
    }

    /**
     * Card type for a post: its own choice, or the site default.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string The card type to output.
     */
    public static function for_post( int $post_id ): string {
        $card_type = self::sanitize( get_post_meta( $post_id, self::META_KEY, true ) );

        return '' !== $card_type ? $card_type : self::site_default();
    }
}
