<?php
/**
 * Internal link suggestions AI tool definition.
 *
 * @package StatuteSeo\InternalLinks
 * @since   1.0.0
 */

namespace StatuteSeo\InternalLinks;

defined( 'ABSPATH' ) || exit;

/**
 * Lists internal link suggestions among the AI tools.
 *
 * Hooked to the `statute_seo_ai_tools` filter. The cost is read from the
 * cloud `pricing.actions` map under `internal_links`.
 *
 * @since 1.0.0
 */
final class InternalLinksTool {

    /**
     * Tool ID, shared with the JavaScript registration.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'internal-links';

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
            'label'       => __( 'Internal link suggestions', 'statute-seo' ),
            'description' => __( 'Suggests links to your own published posts. You approve each link before it is added.', 'statute-seo' ),
            'action'      => 'internal_links',
            'icon'        => 'link',
            'capability'  => 'edit_posts',
        );
        return $tools;
    }
}
