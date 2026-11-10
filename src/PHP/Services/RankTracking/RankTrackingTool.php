<?php
/**
 * Rank tracking AI tool registration.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

use StatuteSeo\Cloud\AiToolRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Registers rank tracking as an AI tool.
 *
 * Statute Cloud does not charge credits for rank tracking; the plan limits
 * how many keywords are tracked. So the tool has no cost key.
 *
 * @since 1.0.0
 */
final class RankTrackingTool {

    /**
     * Tool ID in the AI tools registry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'rank-tracking';

    /**
     * Hook the tool in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( AiToolRegistry::FILTER, array( $this, 'add_tool' ) );
    }

    /**
     * Add the rank tracking tool definition.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tool definitions registered so far.
     *
     * @return array<int, mixed> Tool definitions including rank tracking.
     */
    public function add_tool( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Rank tracking', 'statute-seo' ),
            'description' => __( 'Track where your keywords rank on Google, with the daily change and history.', 'statute-seo' ),
            'action'      => '',
            'icon'        => 'arrow-up',
            // Tracked keywords count against the site's plan limit, so only
            // Content Optimizers manage them; administrators hold that capability too.
            'capability'  => 'statute_seo_optimizer',
        );

        return $tools;
    }
}
