<?php
/**
 * Content brief AI tool registration.
 *
 * @package StatuteSeo\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Services\ContentBrief;

use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\Cloud\Jobs\ContentBriefHandler;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the content brief as an AI tool and records its failed jobs.
 *
 * @since 1.0.0
 */
final class ContentBriefTool {

    /**
     * Tool ID in the AI tools registry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ID = 'content-brief';

    /**
     * Hook the tool in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( AiToolRegistry::FILTER, array( $this, 'add_tool' ) );
        add_action( 'statute_seo_cloud_job_failed', array( ContentBriefHandler::class, 'failed' ), 10, 3 );
    }

    /**
     * Add the content brief tool definition.
     *
     * @since 1.0.0
     *
     * @param mixed $tools Tool definitions registered so far.
     *
     * @return array<int, mixed> Tool definitions including the content brief.
     */
    public function add_tool( $tools ): array {
        $tools   = is_array( $tools ) ? $tools : array();
        $tools[] = array(
            'id'          => self::ID,
            'label'       => __( 'Content brief', 'statute-seo' ),
            'description' => __( 'Outline, questions to answer, target length and related terms for a keyword, from the live search results. Turn it into a draft post in one click.', 'statute-seo' ),
            'action'      => 'content_brief',
            'icon'        => 'log',
            // A brief spends site credits without a post, so only Content
            // Optimizers see it; administrators hold that capability too.
            'capability'  => 'statute_seo_optimizer',
        );

        return $tools;
    }
}
