<?php
/**
 * Bulk image alt text entry in the AI tools registry.
 *
 * @package StatuteSeo\ImageAlt
 * @since   1.0.0
 */

namespace StatuteSeo\ImageAlt;

use StatuteSeo\Cloud\AiToolRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the bulk image alt text tool on the AI page.
 *
 * The card opens the Media Library filtered to images without alt text; the
 * link is added by the tool's script, since the PHP registry keeps no URLs.
 *
 * @since 1.0.0
 */
class ImageAltTool {

    /**
     * Tool id, matching the tool's script.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'bulk-alt-text';

    /**
     * Register the tool.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( AiToolRegistry::FILTER, array( $this, 'add_tool' ) );
    }

    /**
     * Add the tool definition.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Registered tools.
     *
     * @return array<int, mixed> Tools with this one added.
     */
    public function add_tool( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Bulk image alt text', 'statute-seo' ),
            'description' => __( 'Writes alt text for Media Library images that have none, using the focus keyword of the post each image belongs to.', 'statute-seo' ),
            'action'      => 'image_alt',
            'icon'        => 'image',
            'capability'  => 'upload_files',
        );
        return $tools;
    }
}
