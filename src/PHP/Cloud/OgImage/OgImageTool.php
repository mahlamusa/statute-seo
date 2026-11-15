<?php
/**
 * Social image AI tool definition.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the social image generator among the AI tools.
 *
 * Hooked to the `statute_seo_ai_tools` filter. The AI page card opens the
 * site-wide defaults (template, colours, logo); images are generated per post
 * from the Social tab of the SEO panel. Renders are free; the price shown
 * is read from the cloud `pricing.actions` map under `og_image` (0).
 *
 * @since 1.0.0
 */
final class OgImageTool {

    /**
     * Tool ID, shared with the JavaScript registration.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'og-image';

    /**
     * Add the tool to the AI tools list.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tools registered so far.
     *
     * @return array<int, mixed> Tools including this one.
     */
    public static function register( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Social image', 'statute-seo' ),
            'description' => __( 'Makes a branded image for sharing a post on Facebook and Twitter, free. Set the template, colours and logo here, then create it from the Social tab of the SEO panel. It updates when the title or featured image changes.', 'statute-seo' ),
            'action'      => 'og_image',
            'icon'        => 'image',
            'capability'  => 'edit_posts',
        );
        return $tools;
    }
}
