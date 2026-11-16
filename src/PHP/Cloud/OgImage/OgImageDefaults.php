<?php
/**
 * Site-wide defaults of the social image generator.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves the template, colours and logo every generated social image uses.
 *
 * Stored in its own option. Values are checked the same way Statute Cloud
 * checks them, so a saved default never makes a render request invalid: the
 * template is one of the plain background templates, colours are `#rrggbb` and the logo
 * is an http(s) URL. An empty colour leaves the cloud default. The logo source
 * picks the theme custom logo, the custom logo URL or no logo at all.
 *
 * @since 1.0.0
 */
final class OgImageDefaults {

    /**
     * Option name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_og_image_defaults';

    /**
     * Templates of a plain background.
     *
     * The site template is the default of a post whose social image has no
     * background image; with one the default is `overlay`, which draws the
     * title over the picture. Each post can pick its own ({@see OgImageTemplate}).
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TEMPLATES = array( 'gradient', 'minimal' );

    /**
     * Template used until the site picks one.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_TEMPLATE = 'gradient';

    /**
     * Logo sources: the theme custom logo, the custom logo URL, or no logo.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const LOGO_SOURCES = array( 'theme', 'custom', 'none' );

    /**
     * Logo source used until the site picks one.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_LOGO_SOURCE = 'theme';

    /**
     * The saved defaults, with every key present.
     *
     * @since 1.0.0
     *
     * @return array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} Defaults.
     */
    public function get(): array {
        $saved = get_option( self::OPTION, array() );

        return $this->sanitize( is_array( $saved ) ? $saved : array() );
    }

    /**
     * Check and save new defaults.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Submitted values; unknown keys are ignored.
     *
     * @return array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} The saved defaults.
     */
    public function save( array $values ): array {
        $defaults = $this->sanitize( $values );
        update_option( self::OPTION, $defaults, false );

        return $defaults;
    }

    /**
     * Keep only valid values, filling the gaps with the defaults.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $values Raw values.
     *
     * @return array{template: string, primary_color: string, secondary_color: string, logo_source: string, logo_url: string} Clean defaults.
     */
    public function sanitize( array $values ): array {
        $template    = isset( $values['template'] ) ? (string) $values['template'] : '';
        $logo_source = isset( $values['logo_source'] ) ? (string) $values['logo_source'] : '';

        return array(
            'template'        => in_array( $template, self::TEMPLATES, true ) ? $template : self::DEFAULT_TEMPLATE,
            'primary_color'   => self::color( $values['primary_color'] ?? '' ),
            'secondary_color' => self::color( $values['secondary_color'] ?? '' ),
            'logo_source'     => in_array( $logo_source, self::LOGO_SOURCES, true ) ? $logo_source : self::DEFAULT_LOGO_SOURCE,
            'logo_url'        => self::http_url( $values['logo_url'] ?? '' ),
        );
    }

    /**
     * A `#rrggbb` colour, or empty.
     *
     * @since 1.0.0
     *
     * @param mixed $value Candidate colour.
     *
     * @return string Lowercase colour, or an empty string.
     */
    private static function color( $value ): string {
        return is_string( $value ) && 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? strtolower( $value ) : '';
    }

    /**
     * An http(s) URL of at most 2048 characters, or empty.
     *
     * @since 1.0.0
     *
     * @param mixed $value Candidate URL.
     *
     * @return string URL, or an empty string.
     */
    private static function http_url( $value ): string {
        if ( ! is_string( $value ) || strlen( $value ) > 2048 || 1 !== preg_match( '#^https?://#i', $value ) ) {
            return '';
        }

        return esc_url_raw( $value, array( 'http', 'https' ) );
    }
}
