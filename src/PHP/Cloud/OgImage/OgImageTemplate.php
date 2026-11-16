<?php
/**
 * Template of a post's social image.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves the template a post's social image is drawn with.
 *
 * - `gradient`: brand colour gradient and title.
 * - `minimal`: light background, brand edge and title.
 * - `overlay`: the background image, darkened, under the title. Only with a
 *   background image (the featured image or an AI background).
 *
 * Without a saved choice a post uses `overlay` over a background image, else
 * the site template from the AI page ({@see OgImageDefaults}). The default is
 * not stored, so the post follows a later change of the site template. A
 * saved `overlay` without a background image falls back to the site template.
 *
 * Used by the social image generator in the Social tab of the SEO panel and
 * by the automatic re-render when a post is updated.
 *
 * @since 1.0.0
 */
final class OgImageTemplate {

    /**
     * Post meta holding the chosen template.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META = '_statute_seo_social_image_template';

    /**
     * Template that draws the title over the background image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OVERLAY = 'overlay';

    /**
     * Every template a post can use.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const CHOICES = array( 'gradient', 'minimal', self::OVERLAY );

    /**
     * Site defaults.
     *
     * @since 1.0.0
     *
     * @var OgImageDefaults
     */
    private OgImageDefaults $defaults;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param OgImageDefaults $defaults Site defaults.
     */
    public function __construct( OgImageDefaults $defaults ) {
        $this->defaults = $defaults;
    }

    /**
     * The template a post's social image uses.
     *
     * @since 1.0.0
     *
     * @param int  $post_id   Post ID.
     * @param bool $has_image Whether the social image has a background image.
     *
     * @return string The saved template when it fits the background, else the default.
     */
    public function choice( int $post_id, bool $has_image ): string {
        return $this->resolve( (string) get_post_meta( $post_id, self::META, true ), $has_image );
    }

    /**
     * A requested template when it fits the background, else the default.
     *
     * @since 1.0.0
     *
     * @param string $template  Requested template.
     * @param bool   $has_image Whether the social image has a background image.
     *
     * @return string One of CHOICES.
     */
    public function resolve( string $template, bool $has_image ): string {
        if ( in_array( $template, self::CHOICES, true ) && ( self::OVERLAY !== $template || $has_image ) ) {
            return $template;
        }

        return $this->default_template( $has_image );
    }

    /**
     * Save the template chosen for a post.
     *
     * The default for the background is not stored.
     *
     * @since 1.0.0
     *
     * @param int    $post_id   Post ID.
     * @param string $template  Template; one that does not fit the background is resolved first.
     * @param bool   $has_image Whether the social image has a background image.
     *
     * @return void
     */
    public function choose( int $post_id, string $template, bool $has_image ): void {
        $template = $this->resolve( $template, $has_image );
        if ( $template === $this->default_template( $has_image ) ) {
            delete_post_meta( $post_id, self::META );
            return;
        }
        update_post_meta( $post_id, self::META, $template );
    }

    /**
     * The template of a post without a saved choice.
     *
     * @since 1.0.0
     *
     * @param bool $has_image Whether the social image has a background image.
     *
     * @return string `overlay` with a background image, else the site template.
     */
    public function default_template( bool $has_image ): string {
        return $has_image ? self::OVERLAY : $this->defaults->get()['template'];
    }
}
