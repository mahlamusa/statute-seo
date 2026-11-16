<?php
/**
 * Builds the social image render request.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use StatuteSeo\Utils\TitleTemplate;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a saved post, the site defaults and a background image into a `POST /v1/og-image/generate` body.
 *
 * Built only from saved data, so sending the same request again (while the
 * cloud finishes a render) matches the cloud cache, and its hash tells
 * whether anything drawn changed since the last render. The title is the raw
 * post title, so the Private and Protected prefixes WordPress adds for
 * display never reach the image. The excerpt is not drawn, so it is not sent.
 *
 * The template is the post's ({@see OgImageTemplate}). Only the `overlay`
 * template draws the background image, so the image is sent only with it, at
 * the WordPress `large` size (about 1024 px wide), never the original upload,
 * because Statute Cloud refuses backgrounds over 2560 px and scaling dominates
 * its render time. An `overlay` whose image has no usable URL falls back to
 * the site template. The logo is the theme
 * custom logo at the `medium` size (Statute Cloud skips logos over 640 px),
 * the custom logo URL or none, as the site defaults pick.
 *
 * @since 1.0.0
 */
final class OgImageRequestBuilder {

    /**
     * Longest title the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_TITLE = 255;

    /**
     * Longest site name the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_SITE_NAME = 80;

    /**
     * Longest side of a background image Statute Cloud accepts, in pixels.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_BACKGROUND_SIDE = 2560;

    /**
     * Image sizes tried for the background, in order.
     *
     * WordPress answers with the original upload when a size was not made,
     * so a smaller size is tried when that original is too large.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const BACKGROUND_SIZES = array( 'large', 'medium_large', 'medium' );

    /**
     * Build the request body.
     *
     * @since 1.0.0
     *
     * @param WP_Post                                                                                                        $post          The post.
     * @param array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} $defaults      Site defaults from OgImageDefaults.
     * @param int                                                                                                            $background_id Attachment ID of the background image, or 0 for a plain background.
     * @param string                                                                                                         $template      Template, one of OgImageTemplate::CHOICES.
     *
     * @return array<string, mixed> Request body; `title` is empty when the post has no title.
     */
    public function build( WP_Post $post, array $defaults, int $background_id, string $template ): array {
        $background = OgImageTemplate::OVERLAY === $template ? self::background_url( $background_id ) : '';

        $body = array(
            'title'    => self::clip( self::plain( (string) $post->post_title ), self::MAX_TITLE ),
            'template' => OgImageTemplate::OVERLAY === $template && '' === $background ? $defaults['template'] : $template,
            'post_id'  => (int) $post->ID,
        );

        $site_name = self::clip( self::plain( TitleTemplate::site_name() ), self::MAX_SITE_NAME );
        if ( '' !== $site_name ) {
            $body['site_name'] = $site_name;
        }

        $brand = array_filter(
            array(
                'primary_color'   => $defaults['primary_color'],
                'secondary_color' => $defaults['secondary_color'],
                'logo_url'        => self::logo_url( $defaults ),
            )
        );
        if ( ! empty( $brand ) ) {
            $body['brand'] = $brand;
        }

        if ( '' !== $background ) {
            $body['featured_image_url'] = $background;
        }

        return $body;
    }

    /**
     * The URL of a background image at the largest size Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID, or 0.
     *
     * @return string URL of the `large` size, or a smaller one when that is the too large original, or an empty string.
     */
    private static function background_url( int $attachment_id ): string {
        if ( $attachment_id < 1 ) {
            return '';
        }
        foreach ( self::BACKGROUND_SIZES as $size ) {
            $image = wp_get_attachment_image_src( $attachment_id, $size );
            if ( is_array( $image ) && max( (int) $image[1], (int) $image[2] ) <= self::MAX_BACKGROUND_SIDE ) {
                return self::http_url( (string) $image[0] );
            }
        }

        return '';
    }

    /**
     * The logo URL the site defaults pick.
     *
     * @since 1.0.0
     *
     * @param array{logo_source: string, logo_url: string} $defaults Site defaults from OgImageDefaults.
     *
     * @return string The theme custom logo at the medium size, the custom logo URL, or an empty string for no logo.
     */
    private static function logo_url( array $defaults ): string {
        switch ( $defaults['logo_source'] ) {
            case 'theme':
                $logo_id = (int) get_theme_mod( 'custom_logo' );
                $image   = $logo_id > 0 ? wp_get_attachment_image_src( $logo_id, 'medium' ) : false;
                return is_array( $image ) ? self::http_url( (string) $image[0] ) : '';
            case 'custom':
                return $defaults['logo_url'];
            default:
                return '';
        }
    }

    /**
     * The URL when it is an http(s) URL.
     *
     * @since 1.0.0
     *
     * @param string $url Candidate URL.
     *
     * @return string URL, or an empty string.
     */
    private static function http_url( string $url ): string {
        return 1 === preg_match( '#^https?://#i', $url ) ? $url : '';
    }

    /**
     * Strip tags and entities and collapse whitespace.
     *
     * @since 1.0.0
     *
     * @param string $text Raw text.
     *
     * @return string Plain text.
     */
    public static function plain( string $text ): string {
        $text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );

        return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
    }

    /**
     * Cut text to a maximum number of characters.
     *
     * @since 1.0.0
     *
     * @param string $text Text.
     * @param int    $max  Maximum length.
     *
     * @return string Text of at most `$max` characters.
     */
    private static function clip( string $text, int $max ): string {
        return mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max ) ) : $text;
    }
}
