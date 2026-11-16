<?php
/**
 * The site's house style for AI images.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use StatuteSeo\Cloud\OgImage\OgImageDefaults;
use StatuteSeo\Settings;
use StatuteSeo\Utils\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the AI page › Images settings.
 *
 * The default style the image tools start from, style notes such as "warm
 * natural light, earthy colours" and whether to use the brand colours of
 * the social image. Every image request sends the notes and colours as
 * `house_style`; Statute Cloud follows them unless the author's own words
 * contradict them. Values are checked on read, so a stored value Statute
 * Cloud would refuse never reaches it.
 *
 * @since 1.0.0
 */
class ImageHouseStyle {

    /**
     * Settings group of the Images settings.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GROUP = 'ai_images';

    /**
     * Style used until the site picks one.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_STYLE = 'photo';

    /**
     * Most characters of the style notes.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const NOTES_MAX = 200;

    /**
     * The style the image tools start from.
     *
     * @since 1.0.0
     *
     * @return string One of {@see ImageGenerateRequest::STYLES}.
     */
    public function style(): string {
        $style = Settings::get_raw( self::GROUP, 'default_style', self::DEFAULT_STYLE );

        return in_array( $style, ImageGenerateRequest::STYLES, true ) ? $style : self::DEFAULT_STYLE;
    }

    /**
     * The house style to send with an image request.
     *
     * @since 1.0.0
     *
     * @return array{notes?: string, brand_colors?: string[]} Notes and brand colours that are set.
     */
    public function payload(): array {
        $notes  = Settings::get_raw( self::GROUP, 'style_notes', '' );
        $notes  = is_string( $notes ) ? Sanitizer::truncate_words( trim( sanitize_text_field( $notes ) ), self::NOTES_MAX ) : '';
        $colors = array();
        if ( Settings::get_raw( self::GROUP, 'use_brand_colors', false ) ) {
            $brand  = ( new OgImageDefaults() )->get();
            $colors = array_values( array_unique( array_filter( array( $brand['primary_color'], $brand['secondary_color'] ) ) ) );
        }

        return array_filter(
            array(
                'notes'        => $notes,
                'brand_colors' => $colors,
            )
        );
    }
}
