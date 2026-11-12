<?php
/**
 * Builds the social image render request.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a saved post and the site defaults into a `POST /v1/og-image/generate` body.
 *
 * Built only from saved data, so sending the same request again (while the
 * cloud finishes a slow render) matches the cloud cache instead of paying for
 * a second render. The title is the raw post title, so the Private and
 * Protected prefixes WordPress adds for display never reach the image. The logo
 * is the theme custom logo, the custom logo URL or none, as the site defaults
 * pick. The featured
 * image goes only to the `overlay` template, the one that shows it; the other
 * templates would not use it.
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
     * Longest excerpt the cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_EXCERPT = 500;

    /**
     * Words taken from the content when the post has no excerpt.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const EXCERPT_WORDS = 30;

    /**
     * Build the request body.
     *
     * @since 1.0.0
     *
     * @param WP_Post                                                                                                        $post     The post.
     * @param array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} $defaults Site defaults from OgImageDefaults.
     *
     * @return array<string, mixed> Request body; `title` is empty when the post has no title.
     */
    public function build( WP_Post $post, array $defaults ): array {
        $body = array(
            'title'    => self::clip( self::plain( (string) $post->post_title ), self::MAX_TITLE ),
            'excerpt'  => self::clip( $this->excerpt( $post ), self::MAX_EXCERPT ),
            'template' => $defaults['template'],
        );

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

        if ( 'overlay' === $defaults['template'] ) {
            $featured = self::attachment_url( (int) get_post_thumbnail_id( $post ) );
            if ( '' !== $featured ) {
                $body['featured_image_url'] = $featured;
            }
        }

        return $body;
    }

    /**
     * The post excerpt, or the first words of its content.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post The post.
     *
     * @return string Plain text.
     */
    private function excerpt( WP_Post $post ): string {
        if ( '' !== trim( (string) $post->post_excerpt ) ) {
            return self::plain( $post->post_excerpt );
        }

        return self::plain( wp_trim_words( strip_shortcodes( (string) $post->post_content ), self::EXCERPT_WORDS, '…' ) );
    }

    /**
     * The logo URL the site defaults pick.
     *
     * @since 1.0.0
     *
     * @param array{logo_source: string, logo_url: string} $defaults Site defaults from OgImageDefaults.
     *
     * @return string The theme custom logo, the custom logo URL, or an empty string for no logo.
     */
    private static function logo_url( array $defaults ): string {
        switch ( $defaults['logo_source'] ) {
            case 'theme':
                return self::attachment_url( (int) get_theme_mod( 'custom_logo' ) );
            case 'custom':
                return $defaults['logo_url'];
            default:
                return '';
        }
    }

    /**
     * The URL of an attachment when it is an http(s) URL.
     *
     * Used for the featured image and the theme custom logo.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID, or 0.
     *
     * @return string URL, or an empty string.
     */
    private static function attachment_url( int $attachment_id ): string {
        $url = $attachment_id > 0 ? wp_get_attachment_url( $attachment_id ) : '';

        return is_string( $url ) && 1 === preg_match( '#^https?://#i', $url ) ? $url : '';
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
    private static function plain( string $text ): string {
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
