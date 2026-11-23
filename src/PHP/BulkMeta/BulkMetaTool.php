<?php
/**
 * Registers the bulk titles and descriptions tool for the AI page.
 *
 * @package StatuteSeo\BulkMeta
 * @since   1.0.0
 */

namespace StatuteSeo\BulkMeta;

use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\RoleManager\AiActionsCapability;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the "Bulk titles and descriptions" tool to the AI tools registry.
 *
 * The script side (`assets/js/cloud/tools/bulk-meta.js`) adds the panel the
 * AI page opens. The tool is shown to users who may run the AI actions (the
 * statute_seo_ai_actions meta capability: the Statute SEO optimizer
 * capability or manage_options), the same audience the Posts list bulk
 * action and the bulk meta REST routes allow.
 *
 * @since 1.0.0
 */
class BulkMetaTool {

    /**
     * Tool ID, shared with the script registration.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'bulk-meta';

    /**
     * Register the filter.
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
     * @param mixed $tools Tool definitions so far.
     *
     * @return array<int, mixed> Tool definitions with this tool added.
     */
    public function add_tool( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Bulk titles and descriptions', 'statute-seo' ),
            'description' => __( 'Writes SEO titles and meta descriptions for posts that have none, or whose current ones fail the audit.', 'statute-seo' ),
            'action'      => 'generate_meta',
            'icon'        => 'wand',
            'capability'  => AiActionsCapability::NAME,
        );
        return $tools;
    }
}
