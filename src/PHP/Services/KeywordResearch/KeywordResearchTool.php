<?php
/**
 * Keyword research AI tool registration.
 *
 * @package StatuteSeo\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Services\KeywordResearch;

use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Cloud\Jobs\KeywordResearchHandler;

defined( 'ABSPATH' ) || exit;

/**
 * Registers keyword research as an AI tool and records its failed runs.
 *
 * @since 1.0.0
 */
final class KeywordResearchTool {

    /**
     * Tool ID in the AI tools registry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'keyword-research';

    /**
     * Hook the tool in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( AiToolRegistry::FILTER, array( $this, 'add_tool' ) );
        add_action( 'statute_seo_cloud_job_failed', array( KeywordResearchHandler::class, 'failed' ), 10, 2 );
    }

    /**
     * Add the keyword research tool definition.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tool definitions registered so far.
     *
     * @return array<int, mixed> Tool definitions including keyword research.
     */
    public function add_tool( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Keyword research', 'statute-seo' ),
            'description' => __( 'Expand a seed keyword into ideas with search volume, difficulty and intent.', 'statute-seo' ),
            'action'      => 'keyword_research',
            'icon'        => 'search',
            // A run spends site credits without a post, so only Content
            // Optimizers see it; administrators hold that capability too.
            'capability'  => 'statute_seo_optimizer',
        );

        return $tools;
    }
}
